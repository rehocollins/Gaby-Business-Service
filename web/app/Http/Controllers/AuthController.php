<?php

namespace App\Http\Controllers;

use App\Domain\Auth\Identity;
use App\Domain\Auth\IdentityVerifier;
use App\Domain\Auth\SignIn;
use App\Domain\Auth\SignInRefused;
use App\Domain\Favorites\ManageFavorites;
use App\Domain\Orders\CustomerOrders;
use App\Domain\Orders\StaffOrders;
use App\Domain\Staff\Role;
use App\Http\AccountSession;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Log;

class AuthController extends Controller
{
    /** @var array<string, array{int, string}> */
    private const REFUSALS = [
        SignInRefused::INVALID_TOKEN => [401, 'La connexion n’a pas pu être vérifiée. Recommencez.'],
        SignInRefused::STALE_LOGIN => [401, 'La connexion est trop ancienne. Recommencez.'],
        SignInRefused::PROVIDER_NOT_ALLOWED => [403, 'Ce mode de connexion n’est pas accepté.'],
        SignInRefused::NOT_STAFF => [403, 'Ce compte n’a pas accès à l’espace équipe. Les clients se connectent avec Google.'],
        SignInRefused::ACCOUNT_DISABLED => [403, 'Ce compte est désactivé. Contactez la boutique.'],
        SignInRefused::UNAVAILABLE => [503, 'La connexion est momentanément indisponible. Réessayez plus tard.'],
    ];

    public function login(Request $request): Response|RedirectResponse
    {
        return $request->user() ? redirect()->route('account') : $this->loginPage(staff: false);
    }

    public function staffLogin(Request $request): Response|RedirectResponse
    {
        $staffSession = $request->user() && $request->session()->get(AccountSession::PROVIDER) === Identity::PASSWORD;

        return $staffSession ? redirect()->route('staff.home') : $this->loginPage(staff: true);
    }

    public function store(Request $request, IdentityVerifier $verifier, SignIn $signIn): JsonResponse
    {
        $token = $request->validate(['id_token' => ['required', 'string', 'max:8192']])['id_token'];

        try {
            $identity = $verifier->verify($token);
            $user = $signIn->handle($identity);
        } catch (SignInRefused $e) {
            if ($e->reason === SignInRefused::UNAVAILABLE) {
                // Ni jeton ni message de la bibliothèque : seulement la nature de la panne.
                Log::error('Connexion Firebase indisponible', ['cause' => $e->getPrevious() ? $e->getPrevious()::class : 'configuration']);
            }
            [$status, $message] = self::REFUSALS[$e->reason];

            return response()->json(['reason' => $e->reason, 'message' => $message], $status);
        }

        $intended = (string) $request->session()->pull('url.intended', '');
        AccountSession::start($request, $user, $identity->provider);

        return response()->json(['redirect' => $this->destination($identity->provider, $intended)]);
    }

    public function destroy(Request $request): RedirectResponse
    {
        AccountSession::end($request);

        return redirect()->route('home');
    }

    public function account(Request $request, CustomerOrders $orders, ManageFavorites $favorites): Response
    {
        $google = $request->session()->get(AccountSession::PROVIDER) === Identity::GOOGLE;
        $id = $request->user()->id;

        return $this->private('auth.compte', [
            'user' => $request->user(),
            'google' => $google,
            // Commandes et suggestions : seulement pour une session client.
            'orders' => $google ? $orders->paginate($id) : null,
            'suggestions' => $google ? $favorites->suggestions($id) : [],
            'hasFavorites' => $google && $favorites->any($id),
        ]);
    }

    public function staffHome(Request $request, StaffOrders $orders): Response
    {
        $counts = $orders->counts(Role::from($request->user()->role), $request->user()->id);

        return $this->private('auth.equipe', [
            'user' => $request->user(),
            'aTraiter' => array_sum(array_diff_key($counts, ['delivered' => 0, 'cancelled' => 0])),
        ]);
    }

    /** La page demandée avant la connexion n'est reprise que si elle correspond au mode utilisé. */
    private function destination(string $provider, string $intended): string
    {
        $staff = $provider === Identity::PASSWORD;
        $path = trim((string) parse_url($intended, PHP_URL_PATH), '/');
        $forStaff = $path === 'equipe' || str_starts_with($path, 'equipe/');

        if ($path !== '' && $forStaff === $staff) {
            return url($path);
        }

        // Un client revient à l'accueil de la boutique ; le personnel va dans son espace.
        return route($staff ? 'staff.home' : 'home');
    }

    private function loginPage(bool $staff): Response
    {
        $web = (array) config('services.firebase.web');
        // Le navigateur et le serveur doivent viser le même projet.
        $ready = ! empty($web['apiKey']) && ! empty($web['authDomain']) && ! empty($web['appId'])
            && ($web['projectId'] ?? null) === config('services.firebase.project_id');

        $emulator = app()->environment(['local', 'testing']) ? config('services.firebase.auth_emulator_host') : null;

        return response()->view('auth.connexion', [
            'staff' => $staff,
            'firebase' => $ready ? ['app' => $web, 'emulator' => $emulator ? "http://$emulator" : null] : null,
        ]);
    }

    /** Pages personnelles : jamais gardées en cache. */
    private function private(string $view, array $data): Response
    {
        return response()->view($view, $data)->header('Cache-Control', 'no-store, private');
    }
}
