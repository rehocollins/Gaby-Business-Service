<?php

namespace App\Domain\Orders;

use Dompdf\Dompdf;
use Dompdf\Options;
use Illuminate\Support\Facades\File;

/** Met le relevé des commandes en page, en PDF. */
final class OrderPdf
{
    /** @param  array<string, mixed>  $report  OrderExport::report() et « period », le nom de la période */
    public static function render(array $report): string
    {
        // Lu par la boutique : toujours en français, quelle que soit la langue de l’écran.
        $html = OrderMessage::inFrench(fn () => self::html($report));

        $cache = storage_path('framework/cache/pdf'); // le dossier de la bibliothèque peut être en lecture seule
        File::ensureDirectoryExists($cache);

        $options = new Options;
        // Les clients écrivent librement leur nom et leur note : rien ne doit être chargé ni exécuté.
        $options->setIsRemoteEnabled(false);
        $options->setIsPhpEnabled(false);
        $options->setIsJavascriptEnabled(false);
        $options->setDefaultFont('DejaVu Sans'); // contient les accents et l’espace fine des montants
        $options->setFontCache($cache);

        self::allowWork();
        $pdf = new Dompdf($options);
        $pdf->loadHtml($html, 'UTF-8');
        $pdf->setPaper('A4');
        $pdf->render();

        $font = $pdf->getFontMetrics()->getFont('DejaVu Sans');
        $pdf->getCanvas()->page_text(500, 812, 'Page {PAGE_NUM} / {PAGE_COUNT}', $font, 7.5, [0.35, 0.35, 0.35]);

        return $pdf->output();
    }

    /** 200 commandes dépassent les 128 Mo accordés d’ordinaire à une page : on relève les limites, sans jamais les baisser. */
    private static function allowWork(): void
    {
        $memory = ini_parse_quantity((string) ini_get('memory_limit'));
        if ($memory > 0 && $memory < 384 * 1024 * 1024) {
            ini_set('memory_limit', '384M');
        }
        // 0 : aucune limite de durée (ligne de commande). En poser une arrêterait tout le programme.
        $seconds = (int) ini_get('max_execution_time');
        if ($seconds > 0 && $seconds < 120) {
            set_time_limit(120);
        }
    }

    /** @param  array<string, mixed>  $report */
    public static function html(array $report): string
    {
        return view('export.commandes', $report + [
            'logo' => 'data:image/jpeg;base64,'.base64_encode(File::get(public_path('images/marque/logo-horizontal.jpg'))),
        ])->render();
    }
}
