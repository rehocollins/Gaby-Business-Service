<?php

namespace App\Http\Controllers;

use App\Domain\Pages\Pages;
use Illuminate\View\View;

/** Une page publiée, vue par les clients. */
class PageController extends Controller
{
    public function show(string $slug): View
    {
        $page = array_key_exists($slug, Pages::TITLES) ? Pages::published($slug) : null;
        abort_if($page === null, 404);

        return view('shop.page', ['slug' => $slug, 'titre' => __(Pages::TITLES[$slug]), 'body' => $page->body, 'date' => $page->published_at, 'apercu' => false]);
    }
}
