<?php

namespace App\Http\Controllers\Staff;

use App\Domain\Delivery\RecordAttempt;
use App\Domain\Orders\AssignCourier;
use App\Domain\Orders\CancelOrder;
use App\Domain\Orders\MarkInformed;
use App\Domain\Orders\OrderActionRefused;
use App\Domain\Orders\OrderExport;
use App\Domain\Orders\OrderPdf;
use App\Domain\Orders\OrderStatus;
use App\Domain\Orders\StaffOrders;
use App\Domain\Orders\UpdateOrder;
use App\Domain\Orders\UpdateOrderStatus;
use App\Domain\Payments\Balance;
use App\Domain\Payments\RecordPayment;
use App\Domain\Returns\ProcessReturn;
use App\Domain\Returns\TransferCredit;
use App\Domain\Staff\Role;
use App\Domain\Stock\Lots;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/** Suivi des commandes. Chaque action est décidée par son service, qui revérifie le rôle. */
class OrderController extends StaffController
{
    private const REFUSALS = [
        OrderActionRefused::TRANSITION_NOT_ALLOWED => 'Ce changement n’est plus possible : l’état de la commande a peut-être changé. Rechargez la page.',
        OrderActionRefused::COURIER_REQUIRED => 'Attribuez d’abord un livreur actif.',
        OrderActionRefused::PAYMENT_REQUIRED => 'Une expédition se paie d’avance : le paiement complet doit être enregistré avant d’expédier.',
        OrderActionRefused::INVALID_COURIER => 'Ce livreur n’est pas disponible.',
        OrderActionRefused::REASON_REQUIRED => 'Indiquez le motif de l’annulation (1 000 caractères au plus).',
        OrderActionRefused::GOODS_NOT_RETURNED => 'La commande est partie en livraison : confirmez que la marchandise est revenue.',
        OrderActionRefused::REFUND_EXCEEDS_PAID => 'Le remboursement dépasse la somme encaissée.',
        OrderActionRefused::REQUEST_CONFLICT => 'Cette saisie a déjà été enregistrée avec un autre contenu. Rechargez la page.',
        OrderActionRefused::CHANGED => 'La commande a changé entre-temps. Rechargez la page et vérifiez avant de recommencer.',
        OrderActionRefused::LOT_HELD => 'Un article vient d’un lot bloqué ou périmé : modifiez ou annulez la commande.',
        OrderActionRefused::INVALID_DATE => 'Choisissez une date prévue valable, à partir d’aujourd’hui.',
        OrderActionRefused::ATTEMPT_REASON_REQUIRED => 'Choisissez le résultat, et écrivez le motif sauf pour une absence (500 caractères au plus).',
        OrderActionRefused::COLLECTION_REQUIRED => 'Indiquez la somme reçue (0 si rien) et, au-dessus de 0, le moyen de paiement.',
        OrderActionRefused::TOTAL_CHANGED => 'Le total a changé : touchez de nouveau « Voir le nouveau total », puis enregistrez.',
    ];

    public function __construct(private StaffOrders $orders) {}

    public function index(Request $request): Response
    {
        $role = $this->role($request);
        $filter = $this->string($request->query('etat'));
        $toInform = $filter === StaffOrders::TO_INFORM && $role !== Role::Courier;
        if (! $toInform && $filter !== StaffOrders::ALL && OrderStatus::tryFrom($filter) === null) {
            $filter = StaffOrders::OPEN;
        }

        $list = $this->orders->paginate($role, $request->user()->id, $filter);

        return $this->page('equipe.commandes', [
            'failures' => $this->orders->failures($list->pluck('id')->all()),
            'toInform' => $role === Role::Courier ? 0 : $this->orders->countToInform($role, $request->user()->id),
            'news' => $role === Role::Courier ? null : $this->orders->news(),
            'role' => $role,
            'filter' => $filter,
            'orders' => $list,
            'counts' => $this->orders->counts($role, $request->user()->id),
            // Animations : la commande qui vient de changer d'étape, et les commandes arrivées depuis l'alerte.
            'arrivee' => (int) session('arrivee'),
            'depuis' => max(0, (int) $this->integer($request->query('depuis'))),
        ]);
    }

    /** Les commandes dans un fichier pour tableur (séparateur « ; » et accents lisibles dans Excel en français). */
    public function export(Request $request, OrderExport $export): Response|RedirectResponse
    {
        $period = $request->query('periode');
        $period = is_string($period) && array_key_exists($period, OrderExport::PERIODS) ? $period : 'tout';
        $dates = Validator::make($request->query(), [
            'du' => ['nullable', 'date_format:Y-m-d'],
            'au' => ['nullable', 'date_format:Y-m-d', ...($request->filled('du') ? ['after_or_equal:du'] : [])],
        ], [
            'date_format' => __('Date non valide.'),
            'au.after_or_equal' => __('La date de fin doit venir après la date de début.'),
        ]);
        if ($dates->fails()) {
            return redirect()->route('staff.orders')->withErrors($dates)->withInput();
        }
        $first = $request->query('du') ?: null;
        $last = $request->query('au') ?: null;
        ['from' => $from, 'to' => $to, 'label' => $label] = $export->bounds($period, $first, $last);

        $count = $export->count($from, $to);
        if ($count > OrderExport::MAX_ORDERS) {
            return redirect()->route('staff.orders')->withInput()->withErrors([
                'du' => __('Trop de commandes pour un seul PDF (:n, au plus :max). Choisissez des dates plus rapprochées.', ['n' => $count, 'max' => OrderExport::MAX_ORDERS]),
            ]);
        }
        $export->authorize($request->user()->id, $first === null && $last === null ? $period : "$first..$last");

        return response(OrderPdf::render($export->report($from, $to) + ['period' => $label]), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="commandes-gaby-'.now('Africa/Douala')->format('Y-m-d').'.pdf"',
            'Cache-Control' => 'no-store, private',
        ]);
    }

    public function show(Request $request, int $order): Response
    {
        $role = $this->role($request);
        $found = $this->orders->find($role, $request->user()->id, $order);
        abort_if($found === null, 404);
        $manager = in_array($role, [Role::Owner, Role::Manager], true);
        $courier = $role === Role::Courier;

        return $this->page('equipe.commande', [
            'order' => $found,
            'courier' => $courier,
            'manager' => $manager,
            'items' => $this->orders->items($order),
            'attempts' => $this->orders->attempts($order),
            'itemLots' => Lots::ofOrder($order),
            'held' => in_array($found->status, ['pending', 'confirmed', 'delivering', 'ready'], true) && Lots::orderIsHeld($order),
            'returns' => $courier ? collect() : $this->orders->returns($order),
            'taken' => $courier ? collect() : app(ProcessReturn::class)->taken($order),
            'targets' => $manager && Balance::of($found) < 0 ? app(TransferCredit::class)->targets($found) : collect(),
            // Le changement pas encore annoncé au client, pour préparer le bon message.
            'change' => $courier || $found->to_inform_event_id === null ? null : DB::table('order_events')->find($found->to_inform_event_id),
            // Un livreur ne reçoit ni l'historique, ni les paiements, ni la liste des livreurs.
            'events' => $courier ? collect() : $this->orders->events($order),
            'payments' => $manager ? $this->orders->payments($order) : collect(),
            'couriers' => $courier ? collect() : $this->orders->couriers(),
        ]);
    }

    public function status(Request $request, int $order, UpdateOrderStatus $update): RedirectResponse
    {
        $to = OrderStatus::tryFrom($this->string($request->input('statut')));
        abort_if($to === null, 422);
        $amount = $this->integer($request->input('montant'));
        $collection = $amount === null ? null : ['amount' => $amount, 'method' => $this->string($request->input('moyen')) ?: null];
        $response = $this->act(fn () => $update->handle($request->user()->id, $order, $to, $collection), 'État de la commande mis à jour.');
        if (session()->has('succes')) {
            session()->flash('arrivee', $order);
        }

        // Une livraison terminée disparaît des commandes du livreur : retour à sa liste.
        return $this->role($request) === Role::Courier && $to === OrderStatus::Delivered && session()->has('succes')
            ? redirect()->route('staff.orders')->with('succes', 'Livraison terminée.')
            : $response;
    }

    public function cancel(Request $request, int $order, CancelOrder $cancel): RedirectResponse
    {
        return $this->act(
            fn () => $cancel->handle($request->user()->id, $order, $this->string($request->input('motif')), $request->boolean('marchandise_revenue')),
            'Commande annulée : le stock est rétabli.',
        );
    }

    /** Pour le signal sonore et visuel : l'écran demande régulièrement s'il y a du nouveau. */
    public function news(Request $request): JsonResponse
    {
        abort_if($this->role($request) === Role::Courier, 403);

        return response()->json($this->orders->news())->header('Cache-Control', 'no-store, private');
    }

    public function informed(Request $request, int $order, MarkInformed $mark): RedirectResponse
    {
        return $this->act(
            fn () => $mark->handle($request->user()->id, $order, (int) $this->integer($request->input('changement'))),
            'Client marqué comme prévenu.',
        );
    }

    public function edit(Request $request, int $order): Response|RedirectResponse
    {
        $found = $this->editable($request, $order);

        return $found === null ? redirect()->route('staff.order', $order) : $this->editPage($found, null);
    }

    /** « Voir le nouveau total » calcule sans rien enregistrer ; « Enregistrer » applique. */
    public function update(Request $request, int $order, UpdateOrder $update): Response|RedirectResponse
    {
        $found = $this->editable($request, $order);
        if ($found === null) {
            return redirect()->route('staff.order', $order)->withErrors(['commande' => __(self::REFUSALS[OrderActionRefused::TRANSITION_NOT_ALLOWED])]);
        }
        $preview = $request->input('action') !== 'enregistrer';

        $input = $request->except(['_token', '_method', 'action', 'add_variant', 'add_quantity']);
        $lines = (array) $request->input('lines', []);
        foreach ((array) $request->input('add_variant', []) as $row => $variant) {
            $quantity = trim($this->string($request->input("add_quantity.$row")));
            if (is_string($variant) && ctype_digit($variant) && $quantity !== '') {
                // Une quantité illisible reste telle quelle : la vérification la refuse.
                $lines[$variant] = ctype_digit($quantity) ? (int) ($lines[$variant] ?? 0) + (int) $quantity : $quantity;
            }
        }
        $input = ['lines' => $lines, 'city' => config('shop.city')] + $input;

        try {
            $result = $update->handle($request->user()->id, $order, $input, $preview);
        } catch (OrderActionRefused $e) {
            abort_if($e->reason === OrderActionRefused::FORBIDDEN, 403);

            return redirect()->route('staff.order.edit', $order)->withInput()->withErrors(['commande' => __(self::REFUSALS[$e->reason])]);
        } catch (ValidationException $e) {
            return redirect()->route('staff.order.edit', $order)->withInput()->withErrors($e->errors());
        }

        if (! $preview) {
            return redirect()->route('staff.order', $order)->with('succes', __('Commande modifiée. Prévenez le client avec le nouveau récapitulatif.'));
        }
        $request->flash();

        return $this->editPage($found, $result);
    }

    private function editable(Request $request, int $order): ?object
    {
        abort_unless(in_array($this->role($request), [Role::Owner, Role::Manager], true), 403);
        $found = $this->orders->find($this->role($request), $request->user()->id, $order);
        abort_if($found === null, 404);

        return in_array($found->status, ['pending', 'confirmed'], true) ? $found : null;
    }

    /** @param  ?array{before: array<string, mixed>, after: array<string, mixed>}  $result */
    private function editPage(object $order, ?array $result): Response
    {
        return $this->page('equipe.commande-modifier', [
            'order' => $order,
            'items' => $this->orders->items($order->id),
            'variants' => $this->orders->sellableVariants(),
            'zones' => DB::table('delivery_zones')->where('active', true)->orderBy('kind')->orderBy('position')->orderBy('name')->get(),
            'pickups' => DB::table('pickup_locations')->where('active', true)->orderBy('position')->orderBy('name')->get(),
            'version' => UpdateOrder::version($order),
            'result' => $result,
        ]);
    }

    public function courier(Request $request, int $order, AssignCourier $assign): RedirectResponse
    {
        return $this->act(
            fn () => $assign->handle($request->user()->id, $order, (int) $this->integer($request->input('livreur')), $this->string($request->input('date')) ?: null),
            'Livraison enregistrée : livreur et date.',
        );
    }

    public function failedDelivery(Request $request, int $order, RecordAttempt $attempts): RedirectResponse
    {
        return $this->act(
            fn () => $attempts->handle($request->user()->id, $order, $this->string($request->input('resultat')), $this->string($request->input('motif')), (int) $this->integer($request->input('echecs'))),
            'Échec de livraison noté. Prévenez le client, puis choisissez une nouvelle date.',
        );
    }

    public function payment(Request $request, int $order, RecordPayment $record): RedirectResponse
    {
        $amount = (int) $this->integer($request->input('montant'));
        $amount = $request->input('sens') === 'remboursement' ? -$amount : $amount;
        // « -1 » signale une saisie illisible : elle ne doit pas devenir un montant de 1 FCFA.
        if ($this->integer($request->input('montant')) === -1) {
            $amount = 0;
        }

        try {
            return $this->act(fn () => $record->handle($request->user()->id, $order, [
                'request_id' => $this->string($request->input('request_id')),
                'amount' => $amount,
                'method' => $this->string($request->input('moyen')),
                'reference' => trim($this->string($request->input('reference'))),
            ]), 'Écriture enregistrée.');
        } catch (ValidationException $e) {
            $messages = [
                'amount' => __('Indiquez un montant entre 1 et :max FCFA.', ['max' => number_format(config('shop.max_payment_amount'), 0, ',', ' ')]),
                'method' => __('Choisissez un moyen de paiement.'),
                'reference' => __('La référence est obligatoire pour Orange Money et MTN MoMo (120 caractères au plus).'),
                'request_id' => __('Rechargez la page et recommencez.'),
            ];

            return back()->withInput()->withErrors(array_intersect_key($messages, $e->errors()));
        }
    }

    private function act(callable $action, string $success): RedirectResponse
    {
        try {
            $action();
        } catch (OrderActionRefused $e) {
            abort_if($e->reason === OrderActionRefused::FORBIDDEN, 403);
            abort_if($e->reason === OrderActionRefused::NOT_FOUND, 404);

            return back()->withInput()->withErrors(['commande' => __(self::REFUSALS[$e->reason])]);
        }

        return back()->with('succes', __($success));
    }

    private function role(Request $request): Role
    {
        return Role::from($request->user()->role);
    }
}
