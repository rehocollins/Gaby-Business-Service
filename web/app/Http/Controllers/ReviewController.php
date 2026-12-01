<?php

namespace App\Http\Controllers;

use App\Domain\Catalog\CatalogRefused;
use App\Domain\Reviews\Reviews;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** L'avis d'un client connecté avec Google. Le compte vient de la session. */
class ReviewController extends Controller
{
    public function store(Request $request, int $product, Reviews $reviews): RedirectResponse
    {
        $rating = $request->input('note');
        $comment = $request->input('commentaire');
        try {
            $reviews->submit(
                $request->user()->id, (string) $request->user()->name, $product,
                is_string($rating) && ctype_digit($rating) ? (int) $rating : 0, is_string($comment) ? $comment : '',
            );
        } catch (CatalogRefused $e) {
            abort_if($e->forbidden, 403);

            return back()->withInput()->withErrors(['review' => __($e->getMessage())]);
        }

        return back()->with('succes', __('Merci ! Votre avis sera visible après relecture par la boutique.'));
    }
}
