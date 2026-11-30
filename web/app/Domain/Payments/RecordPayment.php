<?php

namespace App\Domain\Payments;

use App\Domain\Orders\OrderActionRefused;
use App\Domain\Orders\OrderGuard;
use App\Domain\Staff\Role;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

/**
 * Enregistre un encaissement (montant positif) ou un remboursement (négatif)
 * DÉJÀ effectué hors de la plateforme. Aucun argent n'est déplacé ici.
 *
 * Possible quel que soit le statut de la commande : un paiement arrivé après
 * une annulation doit apparaître comme montant à rembourser.
 */
final class RecordPayment
{
    /**
     * @param  array{request_id: string, amount: int, method: string, reference?: string|null}  $input
     * @return array{payment_id: int, recorded: bool} recorded vaut faux si la demande était déjà enregistrée
     */
    public function handle(int $actorId, int $orderId, array $input): array
    {
        return DB::transaction(function () use ($actorId, $orderId, $input) {
            // Droits vérifiés avant les saisies : un non-autorisé n'apprend rien.
            $role = OrderGuard::actorRole($actorId);
            if (! in_array($role, [Role::Owner, Role::Manager], true)) {
                throw new OrderActionRefused(OrderActionRefused::FORBIDDEN);
            }
            $data = $this->validate($input);

            // Le verrou de la commande met les écritures concurrentes à la file,
            // y compris l'expiration.
            $order = OrderGuard::lockOrder($orderId, $actorId, $role);

            $existing = DB::table('payments')->where('order_id', $orderId)->where('request_id', $data['request_id'])->first();
            if ($existing !== null) {
                // Même identifiant mais contenu différent : ne pas l'ignorer en silence.
                if ((int) $existing->amount !== $data['amount'] || $existing->method !== $data['method']
                    || $existing->reference !== $data['reference']) {
                    throw new OrderActionRefused(OrderActionRefused::REQUEST_CONFLICT);
                }

                return ['payment_id' => (int) $existing->id, 'recorded' => false];
            }

            $paid = (int) $order->amount_paid + $data['amount'];
            if ($paid < 0) {
                throw new OrderActionRefused(OrderActionRefused::REFUND_EXCEEDS_PAID);
            }

            $now = now();
            $order->amount_paid = $paid;
            $paymentId = DB::table('payments')->insertGetId($data + [
                'order_id' => $orderId,
                'balance_after_paid' => $paid,
                'balance_after_due' => Balance::of($order),
                'user_id' => $actorId,
                'created_at' => $now,
            ]);
            DB::table('orders')->where('id', $orderId)->update(['amount_paid' => $paid, 'updated_at' => $now]);

            return ['payment_id' => $paymentId, 'recorded' => true];
        }, 5);
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array{request_id: string, amount: int, method: string, reference: string|null}
     */
    private function validate(array $input): array
    {
        $max = (int) config('shop.max_payment_amount');
        $methods = config('shop.payment_methods');

        $data = Validator::make($input, [
            'request_id' => ['required', 'string', 'max:64', 'regex:/^[A-Za-z0-9_\-]+$/'],
            'amount' => ['required', 'integer', 'not_in:0', "between:-$max,$max"],
            'method' => ['required', Rule::in(array_keys($methods))],
            // Référence obligatoire pour les moyens qui en produisent une.
            'reference' => [
                Rule::requiredIf(fn () => $methods[$input['method'] ?? ''] ?? false),
                'nullable', 'string', 'max:120',
            ],
        ])->validate();

        return [
            'request_id' => $data['request_id'],
            'amount' => (int) $data['amount'],
            'method' => $data['method'],
            'reference' => ($data['reference'] ?? null) ?: null,
        ];
    }
}
