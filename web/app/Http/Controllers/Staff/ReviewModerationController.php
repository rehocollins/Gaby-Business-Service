<?php

namespace App\Http\Controllers\Staff;

use App\Domain\Reviews\Reviews;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;

/** Modération des avis (propriétaire et gérant). */
class ReviewModerationController extends StaffController
{
    public function index(Request $request): Response
    {
        $status = $this->string($request->query('etat'));
        $status = array_key_exists($status, Reviews::STATUSES) ? $status : 'pending';

        return $this->page('equipe.avis', [
            'status' => $status,
            'reviews' => DB::table('reviews')->join('products', 'products.id', '=', 'reviews.product_id')
                ->where('status', $status)->orderBy('reviews.updated_at')->limit(100)->get(['reviews.*', 'products.name']),
        ]);
    }

    public function moderate(Request $request, int $review, Reviews $reviews): RedirectResponse
    {
        return $this->attempt(
            fn () => $reviews->moderate(
                $request->user()->id, $review, $this->string($request->input('decision')),
                $this->string($request->input('motif')), $this->string($request->input('vu')),
            ),
            'Décision enregistrée.',
        );
    }
}
