<?php

namespace App\Http\Controllers\Staff;

use App\Domain\Discounts\Discounts;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;

/** Codes de réduction (propriétaire et gérant). */
class DiscountController extends StaffController
{
    public function __construct(private Discounts $discounts) {}

    public function index(): Response
    {
        return $this->page('equipe.codes', ['codes' => DB::table('discount_codes')->orderByDesc('active')->orderByDesc('id')->get()]);
    }

    public function store(Request $request): RedirectResponse
    {
        $input = [
            'code' => $this->string($request->input('code')), 'type' => $this->string($request->input('type')),
            'value' => $this->integer($request->input('value')),
            'min_subtotal' => $this->integer($request->input('min_subtotal')),
            'max_uses' => $this->integer($request->input('max_uses')),
            'max_uses_per_customer' => $this->integer($request->input('max_uses_per_customer')),
            'starts_on' => $this->string($request->input('starts_on')), 'ends_on' => $this->string($request->input('ends_on')),
        ];

        return $this->attempt(fn () => $this->discounts->create($request->user()->id, $input), 'Code créé.');
    }

    public function toggle(Request $request, int $discount): RedirectResponse
    {
        $active = $request->input('active') === '1';

        return $this->attempt(fn () => $this->discounts->setActive($request->user()->id, $discount, $active), $active ? 'Code réactivé.' : 'Code désactivé : il ne peut plus être utilisé.');
    }
}
