<?php

namespace App\Http\Controllers;

use Illuminate\Support\Facades\File;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/** « Comment acheter » : la vidéo, le PDF et les mêmes étapes en texte. */
class GuideController extends Controller
{
    public function show(): View
    {
        return view('shop.guide', [
            'etapes' => File::json(resource_path('guide/etapes.json')),
            // Le client voit le poids avant de télécharger sur sa connexion mobile.
            'poids' => collect(['mp4', 'pdf'])->mapWithKeys(fn (string $type) => [
                $type => str_replace('.', ',', (string) round(File::size(public_path("guide/guide-achat.$type")) / 1_000_000, 1)).' Mo',
            ])->all(),
        ]);
    }

    /**
     * La vidéo passe par l'application, qui sait l'envoyer par morceaux : sans cela, le serveur
     * de développement ne permet ni d'avancer ni de reculer (et un iPhone peut refuser de la lire).
     */
    public function video(): BinaryFileResponse
    {
        return response()->file(public_path('guide/guide-achat.mp4'), ['Content-Type' => 'video/mp4']);
    }
}
