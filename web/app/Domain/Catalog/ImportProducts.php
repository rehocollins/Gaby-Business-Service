<?php

namespace App\Domain\Catalog;

use App\Domain\Orders\PreviewResult;
use App\Domain\Staff\Ability;
use App\Domain\Staff\AuditLog;
use App\Domain\Staff\StaffGuard;
use App\Domain\Stock\AdjustStock;
use Illuminate\Support\Facades\DB;

/**
 * Import de produits depuis un fichier CSV : une ligne par variante (docs/administration.md).
 * Chaque ligne est enregistrée en entier ou pas du tout ; les lignes valides passent, les autres
 * sont listées. Un nouveau produit reste NON publié. Pour une référence déjà connue, le stock est
 * ignoré, pour ne pas le compter deux fois. Rien dans le fichier n'est exécuté : tout est du texte.
 */
final class ImportProducts
{
    public const COLUMNS = [
        'reference_produit', 'sku', 'nom', 'description', 'mots_cles', 'categories',
        'option1_nom', 'option1_valeur', 'option2_nom', 'option2_valeur', 'option3_nom', 'option3_valeur',
        'prix_detail', 'prix_gros', 'quantite_gros', 'stock_initial',
    ];

    public const MAX_BYTES = 1024 * 1024;

    public const MAX_ROWS = 500;

    public function __construct(private readonly ManageProduct $products, private readonly AdjustStock $stock) {}

    /** Garde le fichier pour l'aperçu puis la confirmation. @return int numéro de l'import */
    public function prepare(int $actorId, string $filename, string $content): int
    {
        if (strlen($content) > self::MAX_BYTES || str_contains($content, "\0")) {
            throw new CatalogRefused('Fichier trop gros, ou ce n’est pas un CSV : dans Excel, choisissez « Enregistrer sous » puis CSV.', 'fichier');
        }
        // Excel enregistre souvent en Windows-1252 : les accents sont convertis.
        if (! mb_check_encoding($content, 'UTF-8')) {
            $content = mb_convert_encoding($content, 'UTF-8', 'Windows-1252');
        }
        $content = preg_replace('/^\xEF\xBB\xBF/', '', $content);
        $this->parse($content);

        return DB::transaction(function () use ($actorId, $filename, $content) {
            StaffGuard::authorize($actorId, Ability::ManageCatalog);

            return DB::table('imports')->insertGetId([
                'user_id' => $actorId, 'filename' => mb_substr($filename, 0, 191), 'content' => $content, 'created_at' => now(), 'updated_at' => now(),
            ]);
        });
    }

    /** Ce que l'import ferait, sans rien écrire. @return array<string, mixed> */
    public function preview(int $actorId, int $importId): array
    {
        try {
            return DB::transaction(function () use ($actorId, $importId) {
                throw new PreviewResult($this->run($actorId, DB::table('imports')->find($importId) ?? abort(404)));
            });
        } catch (PreviewResult $e) {
            return $e->result;
        }
    }

    /** Applique une seule fois : un second appui renvoie le même résultat. @return array<string, mixed> */
    public function confirm(int $actorId, int $importId): array
    {
        return DB::transaction(function () use ($actorId, $importId) {
            StaffGuard::authorize($actorId, Ability::ManageCatalog);
            $import = DB::table('imports')->where('id', $importId)->lockForUpdate()->first() ?? abort(404);
            if ($import->applied_at !== null) {
                return json_decode($import->result, true);
            }
            $result = $this->run($actorId, $import);
            DB::table('imports')->where('id', $importId)->update(['result' => json_encode($result, JSON_UNESCAPED_UNICODE), 'applied_at' => now(), 'updated_at' => now()]);
            AuditLog::record($actorId, 'products_imported', 'import', $importId, null, [
                'file' => $import->filename, 'products' => $result['products'], 'variants' => $result['variants'], 'updated' => $result['updated'], 'errors' => count($result['errors']),
            ]);

            return $result;
        });
    }

    /** Le modèle à remplir, avec deux lignes d'exemple. */
    public static function template(): string
    {
        return self::csv([
            self::COLUMNS,
            ['EX-001', 'EX-001-100', 'Produit d’exemple à supprimer', 'Description', 'épice, exemple', 'Nom d’une catégorie existante', 'Poids', '100 g', '', '', '', '', '2500', '2000', '12', '10'],
            ['EX-001', 'EX-001-250', 'Produit d’exemple à supprimer', '', '', 'Nom d’une catégorie existante', 'Poids', '250 g', '', '', '', '', '5000', '', '', '0'],
        ]);
    }

    /** Les lignes refusées, avec leur motif, à corriger puis réimporter. @param  array<int, string>  $errors */
    public function errorsFile(int $importId, array $errors): string
    {
        $rows = $this->parse(DB::table('imports')->where('id', $importId)->value('content') ?? abort(404));
        $out = [[...self::COLUMNS, 'motif']];
        foreach ($errors as $line => $message) {
            $out[] = [...array_values($rows[$line] ?? []), $message];
        }

        return self::csv($out);
    }

    /** @return array<int, array<string, string>> les lignes par numéro de ligne du fichier */
    private function parse(string $content): array
    {
        $stream = fopen('php://temp', 'r+');
        fwrite($stream, $content);
        rewind($stream);
        $first = (string) strtok($content, "\r\n");
        $delimiter = substr_count($first, ';') >= substr_count($first, ',') ? ';' : ',';

        $header = array_map(fn ($c) => mb_strtolower(trim((string) $c)), fgetcsv($stream, null, $delimiter, '"', '') ?: []);
        $missing = array_diff(['reference_produit', 'sku', 'nom', 'categories', 'prix_detail'], $header);
        if ($missing !== []) {
            throw new CatalogRefused(__('Colonnes manquantes : :liste. Partez du modèle.', ['liste' => implode(', ', $missing)]), 'fichier');
        }
        $rows = [];
        for ($line = 2; ($cells = fgetcsv($stream, null, $delimiter, '"', '')) !== false; $line++) {
            if ($cells === [null] || trim(implode('', $cells)) === '') {
                continue;
            }
            $row = array_fill_keys(self::COLUMNS, '');
            foreach ($header as $i => $column) {
                if (array_key_exists($column, $row)) {
                    // Le fichier d'erreurs protège les cellules par une apostrophe : elle est retirée au retour.
                    $row[$column] = preg_replace("/^'(?=[=+\\-@])/", '', trim((string) ($cells[$i] ?? '')));
                }
            }
            $rows[$line] = $row;
            if (count($rows) > self::MAX_ROWS) {
                throw new CatalogRefused(__('Trop de lignes : au plus :n par fichier.', ['n' => self::MAX_ROWS]), 'fichier');
            }
        }
        fclose($stream);
        if ($rows === []) {
            throw new CatalogRefused('Le fichier ne contient aucune ligne de produit.', 'fichier');
        }

        return $rows;
    }

    /** @return array{products: int, variants: int, updated: int, lines: int, errors: array<int, string>, incomplete: list<string>} */
    private function run(int $actorId, object $import): array
    {
        $rows = $this->parse($import->content);
        $result = ['products' => 0, 'variants' => 0, 'updated' => 0, 'lines' => count($rows), 'errors' => [], 'incomplete' => []];
        $seen = [];
        $created = [];
        $failed = [];

        foreach ($rows as $line => $row) {
            try {
                if (isset($seen[mb_strtolower($row['sku'])])) {
                    throw new CatalogRefused('Cette référence SKU est deux fois dans le fichier.');
                }
                $seen[mb_strtolower($row['sku'])] = true;
                // Un point de reprise par ligne : une erreur n'annule que sa ligne.
                $done = DB::transaction(fn () => $this->row($actorId, $import->id, $line, $row));
                $result[$done]++;
                if ($done === 'products') {
                    $result['variants']++;
                    $created[$row['reference_produit']] = true;
                }
            } catch (CatalogRefused $e) {
                $result['errors'][$line] = __($e->getMessage());
                $failed[$row['reference_produit']] = true;
            }
        }
        $result['incomplete'] = array_keys(array_intersect_key($created, $failed));

        return $result;
    }

    /** @return 'products'|'variants'|'updated' */
    private function row(int $actorId, int $importId, int $line, array $row): string
    {
        $reference = $this->text($row['reference_produit'], 64, 'Référence produit obligatoire (64 caractères au plus).');
        $sku = $this->text($row['sku'], 64, 'Référence SKU obligatoire (64 caractères au plus).');
        $prices = [
            'price' => $this->number($row['prix_detail']) ?? 0,
            'wholesale_price' => $this->number($row['prix_gros']),
            'min_wholesale_qty' => $this->number($row['quantite_gros']),
        ];
        $this->products->checkPrices($prices);
        $initial = $this->number($row['stock_initial']) ?? 0;
        if ($initial < 0 || $initial > AdjustStock::MAX_QUANTITY) {
            throw new CatalogRefused('Stock initial invalide.');
        }
        $options = [];
        foreach ([1, 2, 3] as $i) {
            [$name, $value] = [$row["option{$i}_nom"], $row["option{$i}_valeur"]];
            if ($name === '' && $value === '') {
                continue;
            }
            if ($name === '' || $value === '' || mb_strlen($name) > 60 || mb_strlen($value) > 36) {
                throw new CatalogRefused('Chaque choix demande un nom (60 caractères) et une valeur (36 au plus).');
            }
            $options[$name] = $value;
        }
        $categories = $this->categories($row['categories']);

        $variant = DB::table('product_variants')->where('sku', $sku)->lockForUpdate()->first();
        $product = DB::table('products')->where('reference', $reference)->whereNull('deleted_at')->lockForUpdate()->first();

        if ($variant !== null) {
            if ($product === null || (int) $variant->product_id !== (int) $product->id) {
                throw new CatalogRefused('Cette référence SKU appartient à un autre produit.');
            }
            $info = $this->products->info([
                'name' => $row['nom'], 'description' => $row['description'] !== '' ? $row['description'] : (string) $product->description,
                'keywords' => $row['mots_cles'] !== '' ? $row['mots_cles'] : (string) $product->keywords,
                'featured' => (bool) $product->featured, 'categories' => $categories, 'primary' => $categories[0],
            ]);
            DB::table('products')->where('id', $product->id)->update($info['columns'] + ['updated_at' => now()]);
            $this->products->syncCategories($product->id, $info['categories']);
            DB::table('product_variants')->where('id', $variant->id)->update($prices + ['updated_at' => now()]);

            return 'updated'; // le stock est ignoré
        }

        $isNew = $product === null;
        if ($isNew) {
            $info = $this->products->info([
                'name' => $row['nom'], 'description' => $row['description'], 'keywords' => $row['mots_cles'],
                'featured' => false, 'categories' => $categories, 'primary' => $categories[0],
            ]);
            $productId = DB::table('products')->insertGetId($info['columns'] + [
                'slug' => $this->products->slug($info['columns']['name']), 'reference' => $reference,
                'published' => false, 'created_at' => now(), 'updated_at' => now(),
            ]);
            $this->products->syncCategories($productId, $info['categories']);
            $position = 0;
            foreach (array_keys($options) as $name) {
                DB::table('product_options')->insert(['product_id' => $productId, 'name' => $name, 'position' => ++$position]);
            }
        } else {
            $productId = (int) $product->id;
        }

        $variantId = $this->addVariant($productId, $sku, $options, $prices, $isNew);
        if ($initial > 0) {
            $this->stock->handle($actorId, $variantId, AdjustStock::ADD, $initial, sprintf('import-%08d-%05d', $importId, $line));
        }

        return $isNew ? 'products' : 'variants';
    }

    /** @param  array<string, string>  $options  nom du choix => valeur */
    private function addVariant(int $productId, string $sku, array $options, array $prices, bool $isNew): int
    {
        $known = DB::table('product_options')->where('product_id', $productId)->orderBy('position')->get();
        $given = array_change_key_case($options, CASE_LOWER);
        if ($known->count() !== count($options) || $known->contains(fn ($o) => ! isset($given[mb_strtolower($o->name)]))) {
            throw new CatalogRefused('Les choix de cette ligne ne sont pas ceux du produit (mêmes noms pour toutes ses variantes).');
        }
        $count = DB::table('product_variants')->where('product_id', $productId)->count();
        if (! $isNew && $known->isEmpty()) {
            throw new CatalogRefused('Un produit sans choix n’a qu’une seule variante.');
        }
        if ($count >= ManageProduct::MAX_VARIANTS) {
            throw new CatalogRefused('Trop de variantes pour ce produit.');
        }

        $values = [];
        $labels = [];
        foreach ($known as $option) {
            $label = $given[mb_strtolower($option->name)];
            $value = DB::table('product_option_values')->where('option_id', $option->id)->where('label', $label)->first();
            $position = DB::table('product_option_values')->where('option_id', $option->id)->count();
            if ($value === null && $position >= ManageProduct::MAX_VALUES) {
                throw new CatalogRefused('Trop de valeurs pour un même choix.');
            }
            $values[] = $value->id ?? DB::table('product_option_values')->insertGetId(['option_id' => $option->id, 'label' => $label, 'position' => $position + 1]);
            $labels[] = $value->label ?? $label;
        }
        $name = implode(' / ', $labels) ?: 'Standard';
        if (DB::table('product_variants')->where('product_id', $productId)->where('label', $name)->exists()) {
            throw new CatalogRefused('Cette combinaison existe déjà dans le produit sous une autre référence.');
        }

        $variantId = DB::table('product_variants')->insertGetId($prices + [
            'product_id' => $productId, 'label' => $name, 'sku' => $sku, 'stock' => 0, 'created_at' => now(), 'updated_at' => now(),
        ]);
        foreach ($values as $valueId) {
            DB::table('variant_option_values')->insert(['variant_id' => $variantId, 'option_value_id' => $valueId]);
        }

        return $variantId;
    }

    /**
     * « Épices | Cuisine > Sauces » : la première est la principale. L'import ne crée aucune catégorie.
     *
     * @return non-empty-list<int>
     */
    private function categories(string $cell): array
    {
        $all = DB::table('categories')->get(['id', 'name', 'slug', 'parent_id'])->keyBy('id');
        $path = function (object $c) use ($all, &$path): string {
            return ($c->parent_id ? $path($all[$c->parent_id]).' > ' : '').$c->name;
        };
        $ids = [];
        foreach (array_filter(array_map('trim', explode('|', $cell))) as $wanted) {
            $key = mb_strtolower(preg_replace('/\s*>\s*/', ' > ', $wanted));
            $found = $all->filter(fn ($c) => mb_strtolower($path($c)) === $key || $c->slug === $key);
            if ($found->isEmpty()) {
                $found = $all->filter(fn ($c) => mb_strtolower($c->name) === $key);
            }
            if ($found->count() !== 1) {
                throw new CatalogRefused(__($found->isEmpty() ? 'Catégorie inconnue : :nom.' : 'Plusieurs catégories s’appellent « :nom » : écrivez « Parente > Enfant ».', ['nom' => $wanted]));
            }
            $ids[] = (int) $found->first()->id;
        }
        if ($ids === []) {
            throw new CatalogRefused('Indiquez au moins une catégorie.');
        }

        return array_values(array_unique($ids));
    }

    private function text(string $value, int $max, string $message): string
    {
        return $value !== '' && mb_strlen($value) <= $max ? $value : throw new CatalogRefused($message);
    }

    private function number(string $value): ?int
    {
        $digits = preg_replace('/[\s\x{00A0}\x{202F}]+/u', '', $value);
        if ($digits === '') {
            return null;
        }

        return preg_match('/\A\d{1,10}\z/', $digits) === 1 ? (int) $digits : throw new CatalogRefused('Un nombre est illisible (chiffres entiers seulement).');
    }

    /** CSV pour Excel. Un texte commençant par = + - ou @ serait exécuté comme une formule : il est protégé. */
    private static function csv(array $rows): string
    {
        $stream = fopen('php://temp', 'r+');
        fwrite($stream, "\xEF\xBB\xBF");
        foreach ($rows as $row) {
            fputcsv($stream, array_map(fn ($v) => preg_match('/\A\s*[=+\-@]|\A[\t\r\n]/', (string) $v) === 1 ? "'$v" : $v, $row), ';', '"', '');
        }
        rewind($stream);

        return stream_get_contents($stream);
    }
}
