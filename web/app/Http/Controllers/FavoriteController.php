<?php

namespace App\Http\Controllers;

use App\Domain\Catalog\CatalogReader;
use App\Domain\Favorites\ManageFavorites;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class FavoriteController extends Controller
{
    public function __construct(private ManageFavorites $favorites) {}

    public function index(Request $request): Response
    {
        return response()->view('shop.favorites', $this->favorites->list($request->user()->id))
            ->header('Cache-Control', 'no-store, private');
    }

    public function store(Request $request, int $product): RedirectResponse
    {
        abort_unless($this->favorites->add($request->user()->id, $product), 404);

        return back()->with('favori', __('Ajouté à vos favoris.'));
    }

    public function destroy(Request $request, int $product): RedirectResponse
    {
        $this->favorites->remove($request->user()->id, $product);

        return back()->with('favori', __('Retiré de vos favoris.'));
    }

    /** Un visiteur touche le cœur : il se connecte, puis revient sur la fiche. */
    public function signIn(Request $request, CatalogReader $catalog, string $slug): RedirectResponse
    {
        abort_if($catalog->find($slug) === null, 404);
        if (! $request->user()) {
            $request->session()->put('url.intended', route('product', $slug));

            return redirect()->route('login');
        }

        return redirect()->route('product', $slug);
    }
}
