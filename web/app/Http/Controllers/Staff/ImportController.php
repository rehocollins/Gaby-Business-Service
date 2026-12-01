<?php

namespace App\Http\Controllers\Staff;

use App\Domain\Catalog\ImportProducts;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;

/** Import de produits (propriétaire et gérant) : envoyer, lire l'aperçu, confirmer. */
class ImportController extends StaffController
{
    public function __construct(private ImportProducts $imports) {}

    public function show(): Response
    {
        return $this->page('equipe.import', ['import' => null, 'result' => null, 'applied' => false]);
    }

    public function template(): Response
    {
        return $this->download(ImportProducts::template(), 'modele-produits-gaby.csv');
    }

    public function send(Request $request): RedirectResponse
    {
        $request->validate(['fichier' => ['required', 'file', 'max:'.intdiv(ImportProducts::MAX_BYTES, 1024)]], [
            'fichier.required' => __('Choisissez un fichier.'), 'fichier.max' => __('Fichier trop gros : 1 Mo au plus.'),
        ]);
        $file = $request->file('fichier');

        return $this->attempt(
            fn () => $this->imports->prepare($request->user()->id, $file->getClientOriginalName(), (string) $file->get()),
            'Fichier lu. Vérifiez l’aperçu, puis confirmez.',
            fn (int $id) => redirect()->route('staff.import.preview', $id),
        );
    }

    public function preview(Request $request, int $import): Response
    {
        $found = DB::table('imports')->find($import);
        abort_if($found === null, 404);
        $applied = $found->applied_at !== null;

        return $this->page('equipe.import', [
            'import' => $found,
            'applied' => $applied,
            'result' => $applied ? json_decode($found->result, true) : $this->imports->preview($request->user()->id, $import),
        ]);
    }

    public function confirm(Request $request, int $import): RedirectResponse
    {
        return $this->attempt(
            fn () => $this->imports->confirm($request->user()->id, $import),
            'Import terminé. Les nouveaux produits ne sont pas publiés : relisez-les.',
            fn () => redirect()->route('staff.import.preview', $import),
        );
    }

    public function errorsFile(Request $request, int $import): Response
    {
        $found = DB::table('imports')->find($import);
        abort_if($found === null, 404);
        $result = $found->applied_at !== null ? json_decode($found->result, true) : $this->imports->preview($request->user()->id, $import);

        return $this->download($this->imports->errorsFile($import, $result['errors']), "lignes-a-corriger-$import.csv");
    }

    private function download(string $content, string $name): Response
    {
        return response($content, 200, [
            'Content-Type' => 'text/csv; charset=UTF-8', 'Content-Disposition' => "attachment; filename=\"$name\"", 'Cache-Control' => 'no-store, private',
        ]);
    }
}
