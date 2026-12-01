<?php

namespace App\Domain\Reviews;

use App\Domain\Catalog\CatalogRefused;
use App\Domain\Staff\Ability;
use App\Domain\Staff\AuditLog;
use App\Domain\Staff\StaffGuard;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Avis des acheteurs (docs/page-produit.md). Réservés à qui a reçu le produit, publiés après
 * modération. La boutique peut refuser ou masquer avec un motif, jamais réécrire un avis.
 */
final class Reviews
{
    public const STATUSES = ['pending' => 'En attente', 'published' => 'Publié', 'rejected' => 'Refusé', 'hidden' => 'Masqué'];

    /** La commande livrée de ce client qui contient le produit, s'il y en a une. */
    public function purchase(int $userId, int $productId): ?int
    {
        $id = DB::table('orders')->join('order_items', 'order_items.order_id', '=', 'orders.id')
            ->where('orders.user_id', $userId)->where('orders.status', 'delivered')->where('order_items.product_id', $productId)
            ->value('orders.id');

        return $id === null ? null : (int) $id;
    }

    /** Écrit ou modifie son avis : dans les deux cas il attend de nouveau la modération. */
    public function submit(int $userId, string $userName, int $productId, int $rating, string $comment): void
    {
        $comment = trim($comment);

        DB::transaction(function () use ($userId, $userName, $productId, $rating, $comment) {
            $user = DB::table('users')->where('id', $userId)->lockForUpdate()->first();
            $order = $user === null || $user->disabled_at !== null ? null : $this->purchase($userId, $productId);
            if ($order === null) {
                throw new CatalogRefused('Seul un client qui a reçu ce produit peut donner son avis.', 'review', forbidden: true);
            }
            if ($rating < 1 || $rating > 5 || mb_strlen($comment) > 1000) {
                throw new CatalogRefused('Choisissez une note de 1 à 5 ; commentaire de 1 000 caractères au plus.', 'review');
            }
            DB::table('reviews')->upsert([[
                'user_id' => $userId, 'product_id' => $productId, 'order_id' => $order, 'author' => self::publicName($userName),
                'rating' => $rating, 'comment' => $comment === '' ? null : $comment, 'status' => 'pending',
                'moderation_reason' => null, 'moderated_by' => null, 'moderated_at' => null, 'created_at' => now(), 'updated_at' => now(),
            ]], ['user_id', 'product_id'], ['order_id', 'author', 'rating', 'comment', 'status', 'moderation_reason', 'moderated_by', 'moderated_at', 'updated_at']);
        });
    }

    /** Publier, refuser ou masquer. Un motif est exigé pour tout sauf publier. */
    public function moderate(int $actorId, int $reviewId, string $status, string $reason, string $seen): void
    {
        $reason = trim($reason);

        DB::transaction(function () use ($actorId, $reviewId, $status, $reason, $seen) {
            StaffGuard::authorize($actorId, Ability::ManageCatalog);
            $review = DB::table('reviews')->where('id', $reviewId)->lockForUpdate()->first() ?? abort(404);
            if (! in_array($status, ['published', 'rejected', 'hidden'], true)) {
                throw new CatalogRefused('Choix inconnu.', 'review');
            }
            // L'avis a pu être réécrit pendant la lecture : on ne publie pas un texte non lu.
            if ($review->updated_at !== $seen) {
                throw new CatalogRefused('Cet avis a changé : rechargez la page et relisez-le.', 'review');
            }
            if ($status !== 'published' && ($reason === '' || mb_strlen($reason) > 500)) {
                throw new CatalogRefused('Écrivez le motif (500 caractères au plus). Un avis négatif n’est pas refusé pour ce seul motif.', 'review');
            }
            DB::table('reviews')->where('id', $reviewId)->update([
                'status' => $status, 'moderation_reason' => $status === 'published' ? null : $reason,
                'moderated_by' => $actorId, 'moderated_at' => now(), 'updated_at' => now(),
            ]);
            AuditLog::record($actorId, 'review_moderated', 'review', $reviewId, ['status' => $review->status], ['status' => $status, 'reason' => $reason ?: null]);
        });
    }

    /** @return array{list: Collection, count: int, average: ?float} les avis publiés ; la note ne compte qu'eux */
    public function published(int $productId): array
    {
        $query = fn () => DB::table('reviews')->where('product_id', $productId)->where('status', 'published');
        $count = $query()->count();

        return [
            'list' => $query()->orderByDesc('id')->limit(50)->get(['author', 'rating', 'comment', 'updated_at']),
            'count' => $count,
            'average' => $count === 0 ? null : round((float) $query()->avg('rating'), 1),
        ];
    }

    /** @return Collection<int, object> les avis d'un client, par produit */
    public function mine(int $userId): Collection
    {
        return DB::table('reviews')->join('products', 'products.id', '=', 'reviews.product_id')->where('user_id', $userId)
            ->orderByDesc('reviews.updated_at')->get(['reviews.*', 'products.name'])->keyBy('product_id');
    }

    /** Prénom et initiale du nom : rien d'autre n'est montré au public. */
    public static function publicName(string $name): string
    {
        $parts = preg_split('/\s+/u', trim($name)) ?: [];
        $first = mb_substr($parts[0] ?? '', 0, 40) ?: 'Client';

        return count($parts) > 1 ? $first.' '.mb_strtoupper(mb_substr(end($parts), 0, 1)).'.' : $first;
    }
}
