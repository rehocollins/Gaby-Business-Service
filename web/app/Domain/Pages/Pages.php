<?php

namespace App\Domain\Pages;

use App\Domain\Catalog\CatalogRefused;
use App\Domain\Staff\Ability;
use App\Domain\Staff\AuditLog;
use App\Domain\Staff\StaffGuard;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;

/**
 * Les pages de la boutique. La liste est fixe. Une version publiée n'est jamais modifiée :
 * publier de nouveau en crée une autre, et chaque commande garde celle des conditions acceptées.
 */
final class Pages
{
    public const TERMS = 'conditions-de-vente';

    public const PRIVACY = 'confidentialite';

    public const TITLES = [
        self::TERMS => 'Conditions de vente',
        self::PRIVACY => 'Confidentialité',
        'retours' => 'Retours et remboursements',
        'livraison' => 'Livraison',
        'questions' => 'Questions fréquentes',
        'a-propos' => 'À propos',
        'contact' => 'Contact',
    ];

    private const MAX_LENGTH = 50_000;

    /** @return object{version_id: int, body: string, published_at: string}|null */
    public static function published(string $slug): ?object
    {
        return DB::table('pages')->join('page_versions', 'page_versions.id', '=', 'pages.published_version_id')
            ->where('pages.slug', $slug)->first(['page_versions.id as version_id', 'page_versions.body', 'page_versions.published_at']);
    }

    /** @return array<string, string> les pages visibles des clients : adresse => titre */
    public static function visible(): array
    {
        $slugs = DB::table('pages')->whereNotNull('published_version_id')->pluck('slug')->all();

        return array_intersect_key(self::TITLES, array_flip($slugs));
    }

    /** La version des conditions de vente en vigueur, lue en verrou partagé pendant une commande. */
    public static function currentTermsForOrder(): ?int
    {
        $id = DB::table('pages')->where('slug', self::TERMS)->sharedLock()->value('published_version_id');

        return $id === null ? null : (int) $id;
    }

    public static function draft(string $slug): ?string
    {
        return DB::table('pages')->where('slug', $slug)->value('draft');
    }

    /** Un modèle à compléter, pour les pages qui en ont un. */
    public static function template(string $slug): ?string
    {
        $file = resource_path("pages/$slug.txt");

        return array_key_exists($slug, self::TITLES) && File::exists($file) ? File::get($file) : null;
    }

    public function saveDraft(int $actorId, string $slug, string $body): void
    {
        $this->change($actorId, $slug, function () use ($actorId, $slug, $body) {
            $this->write($slug, $this->clean($body));
            AuditLog::record($actorId, 'page_draft_saved', 'page', 0, null, ['slug' => $slug]);
        });
    }

    /** @return int numéro de la version publiée */
    public function publish(int $actorId, string $slug, string $body): int
    {
        return $this->change($actorId, $slug, function () use ($actorId, $slug, $body) {
            $body = $this->clean($body);
            if ($body === '') {
                throw new CatalogRefused('Une page vide ne peut pas être publiée.', 'body');
            }
            // Un texte à trous ne doit jamais être montré aux clients comme une règle de la boutique.
            if (preg_match('/\[\s*À\s+(DÉCIDER|COMPLÉTER)/ui', $body) === 1) {
                throw new CatalogRefused('Remplacez d’abord tous les passages « [À DÉCIDER] » et « [À COMPLÉTER] ».', 'body');
            }
            $this->write($slug, $body);
            $version = DB::table('page_versions')->insertGetId(['slug' => $slug, 'body' => $body, 'published_by' => $actorId, 'published_at' => now()]);
            DB::table('pages')->where('slug', $slug)->update(['published_version_id' => $version]);
            AuditLog::record($actorId, 'page_published', 'page', $version, null, ['slug' => $slug]);

            return $version;
        });
    }

    /** Retire la page de la boutique. Le brouillon et les versions sont gardés. */
    public function unpublish(int $actorId, string $slug): void
    {
        $this->change($actorId, $slug, function () use ($actorId, $slug) {
            DB::table('pages')->where('slug', $slug)->update(['published_version_id' => null, 'updated_at' => now()]);
            AuditLog::record($actorId, 'page_unpublished', 'page', 0, null, ['slug' => $slug]);
        });
    }

    private function change(int $actorId, string $slug, callable $action): mixed
    {
        abort_unless(array_key_exists($slug, self::TITLES), 404);

        return DB::transaction(function () use ($actorId, $action) {
            StaffGuard::authorize($actorId, Ability::ManagePages);

            return $action();
        });
    }

    private function write(string $slug, string $body): void
    {
        DB::table('pages')->upsert(
            [['slug' => $slug, 'draft' => $body, 'created_at' => now(), 'updated_at' => now()]],
            ['slug'], ['draft', 'updated_at'],
        );
    }

    private function clean(string $body): string
    {
        $body = trim(str_replace(["\r\n", "\r"], "\n", $body));
        if (mb_strlen($body) > self::MAX_LENGTH) {
            throw new CatalogRefused('Texte trop long.', 'body');
        }

        return $body;
    }
}
