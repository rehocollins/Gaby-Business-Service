<?php

namespace App\Http\Controllers\Staff;

use App\Domain\Catalog\CatalogRefused;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

abstract class StaffController extends Controller
{
    /** Exécute une action du catalogue et traduit un refus en message sur le formulaire. */
    protected function attempt(callable $action, string $success, ?callable $redirect = null): RedirectResponse
    {
        try {
            $result = $action();
        } catch (CatalogRefused $e) {
            abort_if($e->forbidden, 403);

            return back()->withInput()->withErrors([$e->field => __($e->getMessage())]);
        }

        return ($redirect ? $redirect($result) : back())->with('succes', __($success));
    }

    /** @param array<string, mixed> $data */
    protected function page(string $view, array $data = []): Response
    {
        return response()->view($view, $data)->header('Cache-Control', 'no-store, private');
    }

    /**
     * Entier saisi par une personne : « 2 500 » est accepté. Vide : null.
     * Toute autre saisie vaut -1, que les règles refusent ensuite.
     */
    protected function integer(mixed $value): ?int
    {
        if (! is_string($value) && ! is_int($value)) {
            return $value === null ? null : -1;
        }
        $digits = preg_replace('/[\s\x{00A0}\x{202F}]+/u', '', (string) $value);
        if ($digits === '' || $digits === null) {
            return null;
        }

        return preg_match('/\A\d{1,10}\z/', $digits) === 1 ? (int) $digits : -1;
    }

    protected function search(Request $request): string
    {
        $value = $request->query('q');

        return is_string($value) ? mb_substr(trim($value), 0, 80) : '';
    }

    protected function string(mixed $value): string
    {
        return is_string($value) ? $value : '';
    }
}
