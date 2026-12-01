<?php

namespace App\Http\Controllers\Staff;

use App\Domain\Content\Banners;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;

/** Bannières de l'accueil (propriétaire et gérant). */
class BannerController extends StaffController
{
    public function __construct(private Banners $banners) {}

    public function index(): Response
    {
        return $this->page('equipe.bannieres', [
            'banners' => DB::table('banners')->orderBy('position')->orderBy('id')->get()->each(fn (object $b) => $b->url = $this->banners->url($b->image_path)),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $image = $request->file('image');
        if (! $image instanceof UploadedFile) {
            return back()->withInput()->withErrors(['image' => __('Choisissez une image.')]);
        }
        $input = [
            'alt' => $this->string($request->input('alt')), 'title' => $this->string($request->input('title')), 'link' => $this->string($request->input('link')),
            'position' => $this->integer($request->input('position')),
            'starts_on' => $this->string($request->input('starts_on')), 'ends_on' => $this->string($request->input('ends_on')),
        ];

        return $this->attempt(fn () => $this->banners->create($request->user()->id, $image, $input), 'Bannière ajoutée.');
    }

    public function update(Request $request, int $banner): RedirectResponse
    {
        $active = $request->input('active') === '1';

        return $this->attempt(fn () => $this->banners->setActive($request->user()->id, $banner, $active), $active ? 'Bannière affichée.' : 'Bannière masquée.');
    }

    public function destroy(Request $request, int $banner): RedirectResponse
    {
        $request->validate(['confirm' => ['accepted']], ['confirm.accepted' => __('Cochez la case pour supprimer.')]);

        return $this->attempt(fn () => $this->banners->delete($request->user()->id, $banner), 'Bannière supprimée.');
    }
}
