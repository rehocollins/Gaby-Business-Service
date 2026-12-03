<?php

namespace App\Domain\Account;

use App\Domain\Catalog\CatalogRefused;
use App\Domain\Orders\OrderStatus;
use App\Domain\Payments\Balance;
use App\Domain\Staff\AuditLog;
use App\Domain\Staff\Role;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Suppression demandée par le client (docs/securite.md). Refusée tant qu'une commande ou un retour
 * est en cours, ou qu'une somme reste due d'un côté ou de l'autre. Les commandes et les paiements
 * restent, sans les données personnelles. La suppression chez Firebase vient après : si elle échoue,
 * le compte est déjà fermé et une tâche la reprend.
 */
final class DeleteAccount
{
    public function __construct(private readonly AccountRemover $remover) {}

    public function handle(int $userId): void
    {
        DB::transaction(function () use ($userId) {
            $user = DB::table('users')->where('id', $userId)->lockForUpdate()->first();
            if ($user === null || $user->role !== Role::Customer->value) {
                throw new CatalogRefused('Un compte de l’équipe se retire par le propriétaire.', 'delete');
            }
            $orders = DB::table('orders')->where('user_id', $userId)->lockForUpdate()->get();
            foreach ($orders as $order) {
                $open = ! in_array($order->status, [OrderStatus::Delivered->value, OrderStatus::Cancelled->value], true);
                if ($open || Balance::of($order) !== 0) {
                    throw new CatalogRefused('Suppression impossible pour l’instant : une commande est en cours, ou une somme reste à payer ou à vous rembourser. Écrivez à la boutique.', 'delete');
                }
            }
            $ids = $orders->pluck('id');
            if (DB::table('returns')->whereIn('order_id', $ids)->whereIn('status', ['requested', 'approved'])->exists()) {
                throw new CatalogRefused('Suppression impossible pour l’instant : un retour est en cours.', 'delete');
            }

            DB::table('orders')->whereIn('id', $ids)->update([
                'contact' => '', 'first_name' => 'Compte', 'last_name' => 'supprimé', 'whatsapp_phone' => '', 'secondary_phone' => null,
                'note' => null, 'neighborhood' => null, 'landmark' => null, 'billing_address' => null,
            ]);
            // L'historique peut citer des coordonnées : les textes libres et les anciennes versions sont effacés.
            DB::table('order_events')->whereIn('order_id', $ids)->update(['reason' => null, 'details' => null]);
            // Les livreurs y écrivent à la main : motif d'un échec de livraison, remarque sur l'argent reçu.
            DB::table('delivery_attempts')->whereIn('order_id', $ids)->update(['reason' => null]);
            DB::table('courier_collections')->whereIn('order_id', $ids)->update(['note' => null]);
            DB::table('returns')->whereIn('order_id', $ids)->update(['reason' => 'supprimé', 'decision_note' => null, 'delivery_refund_reason' => null]);
            // Les avis publiés restent sans nom ; les autres disparaissent.
            DB::table('reviews')->where('user_id', $userId)->where('status', 'published')->update(['user_id' => null, 'order_id' => null, 'author' => 'Client']);
            DB::table('reviews')->where('user_id', $userId)->delete();
            foreach (['favorites', 'delivery_profiles', 'cart_items', 'sessions'] as $table) {
                DB::table($table)->where('user_id', $userId)->delete();
            }
            DB::table('users')->where('id', $userId)->update([
                'name' => 'Compte supprimé', 'email' => null, 'email_offers_consent_at' => null, 'whatsapp_offers_consent_at' => null,
                'remember_token' => null, 'disabled_at' => now(), 'deleted_at' => now(), 'updated_at' => now(),
            ]);
            AuditLog::record($userId, 'account_deleted', 'user', $userId);
        });

        $this->removeIdentity($userId);
    }

    /** Reprend les suppressions chez Firebase restées en attente. @return array{done: int, failed: int} */
    public function purge(): array
    {
        $result = ['done' => 0, 'failed' => 0];
        foreach (DB::table('users')->whereNotNull('deleted_at')->whereNotNull('firebase_uid')->orderBy('id')->limit(50)->pluck('id') as $id) {
            $result[$this->removeIdentity((int) $id) ? 'done' : 'failed']++;
        }

        return $result;
    }

    private function removeIdentity(int $userId): bool
    {
        $uid = DB::table('users')->where('id', $userId)->whereNotNull('deleted_at')->value('firebase_uid');
        if ($uid === null) {
            return true;
        }
        try {
            $this->remover->remove($uid);
        } catch (Throwable $e) {
            report($e);

            return false;
        }
        DB::table('users')->where('id', $userId)->update(['firebase_uid' => null]);

        return true;
    }
}
