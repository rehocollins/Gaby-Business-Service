<?php

namespace App\Http\Controllers\Staff;

use App\Domain\Pages\Pages;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;

/** Rédaction des pages de la boutique (propriétaire et gérant). */
class PageController extends StaffController
{
    public function __construct(private Pages $pages) {}

    public function index(): Response
    {
        return $this->page('equipe.pages', [
            'titles' => Pages::TITLES,
            'states' => DB::table('pages')->get(['slug', 'published_version_id'])->keyBy('slug'),
        ]);
    }

    public function edit(Request $request, string $slug): Response
    {
        abort_unless(array_key_exists($slug, Pages::TITLES), 404);
        $published = Pages::published($slug);
        $draft = Pages::draft($slug);
        $template = Pages::template($slug);

        return $this->page('equipe.page-edition', [
            'slug' => $slug,
            'titre' => Pages::TITLES[$slug],
            'published' => $published,
            // « Partir du modèle » remplit le champ sans rien enregistrer.
            'body' => $request->query('modele') === '1' && $template !== null ? $template : (string) ($draft ?? $published?->body),
            'hasTemplate' => $template !== null,
            'unpublished' => $published !== null && $draft !== null && $draft !== $published->body,
        ]);
    }

    /** Aperçu du brouillon enregistré, comme les clients le verraient. */
    public function preview(string $slug): Response
    {
        abort_unless(array_key_exists($slug, Pages::TITLES), 404);

        return $this->page('shop.page', ['slug' => $slug, 'titre' => Pages::TITLES[$slug], 'body' => (string) Pages::draft($slug), 'date' => null, 'apercu' => true]);
    }

    public function save(Request $request, string $slug): RedirectResponse
    {
        $publish = $request->input('action') === 'publier';
        if ($publish) {
            $request->validate(['confirm' => ['accepted']], ['confirm.accepted' => 'Cochez la confirmation : les clients verront ce texte.']);
        }
        $body = $this->string($request->input('body'));

        return $this->attempt(
            fn () => $publish ? $this->pages->publish($request->user()->id, $slug, $body) : $this->pages->saveDraft($request->user()->id, $slug, $body),
            $publish ? 'Page publiée.' : 'Brouillon enregistré. Les clients ne le voient pas encore.',
            fn () => redirect()->route('staff.page', $slug),
        );
    }

    public function unpublish(Request $request, string $slug): RedirectResponse
    {
        return $this->attempt(fn () => $this->pages->unpublish($request->user()->id, $slug), 'Page retirée de la boutique. Le texte est gardé.');
    }
}
