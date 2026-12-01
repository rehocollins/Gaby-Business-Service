<?php

namespace App\Console\Commands;

use App\Domain\Orders\NewOrderAlert;
use App\Domain\Pages\Pages;
use App\Domain\Settings\PaymentMethods;
use App\Domain\Settings\ShopWhatsapp;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * « Peut-on ouvrir la boutique ? » Contrôle ce qui se vérifie par la machine, avant de mettre
 * SHOP_ONLINE=true. Ne modifie rien et n'affiche aucun secret. Échoue tant qu'un point bloque.
 */
class CheckLaunch extends Command
{
    protected $signature = 'shop:pret';

    protected $description = 'Vérifie ce qui empêche encore d’ouvrir la boutique au public';

    public function handle(): int
    {
        $examples = fn (string $table, string $column) => DB::table($table)->where($column, true)->where('name', 'like', '%(exemple)%')->count();

        // [libellé, réussi ?]
        $checks = [
            ['Le serveur est en mode production (APP_ENV=production)', app()->isProduction()],
            ['Le détail des erreurs est coupé (APP_DEBUG=false)', config('app.debug') !== true],
            ['L’adresse du site est en https (APP_URL)', str_starts_with((string) config('app.url'), 'https://')],
            ['Le cookie de session est réservé à https (SESSION_SECURE_COOKIE=true)', config('session.secure') === true],
            ['Aucune variable d’émulateur Firebase', ! getenv('FIREBASE_AUTH_EMULATOR_HOST')],
            ['Un numéro WhatsApp de la boutique est enregistré', ShopWhatsapp::current() !== null],
            ['L’envoi d’e-mails est configuré', NewOrderAlert::canSend()],
            ['Les moyens de paiement sont confirmés', PaymentMethods::confirmed() !== null],
            ['Les conditions de vente sont publiées', Pages::published(Pages::TERMS) !== null],
            ['La page de confidentialité est publiée', Pages::published(Pages::PRIVACY) !== null],
            ['Un compte propriétaire existe', DB::table('users')->where('role', 'owner')->whereNull('disabled_at')->exists()],
            ['Au moins une zone de livraison est proposée', DB::table('delivery_zones')->where('active', true)->exists()],
            ['Aucune zone d’exemple n’est proposée', $examples('delivery_zones', 'active') === 0],
            ['Aucun point de retrait d’exemple n’est proposé', $examples('pickup_locations', 'active') === 0],
            ['Au moins un produit est publié', DB::table('products')->where('published', true)->whereNull('deleted_at')->exists()],
            ['Aucun produit d’exemple n’est publié', DB::table('products')->where('published', true)->whereNull('deleted_at')->where('name', 'like', '%(exemple)%')->count() === 0],
        ];

        $blocking = 0;
        foreach ($checks as [$label, $ok]) {
            $this->line(($ok ? '[OK]       ' : '[À FAIRE]  ').$label);
            $blocking += $ok ? 0 : 1;
        }

        $this->newLine();
        $this->line('À vérifier à la main (docs/mise-en-ligne.md) : relecture juridique des textes, stock réel, tâche cron,');
        $this->line('sauvegardes restaurées pour essai, connexion Firebase de production, proxys de confiance.');

        if ($blocking > 0) {
            $this->error("$blocking point(s) à régler avant d’ouvrir.");

            return self::FAILURE;
        }
        $this->info('Les contrôles automatiques passent. Faites encore les vérifications à la main.');

        return self::SUCCESS;
    }
}
