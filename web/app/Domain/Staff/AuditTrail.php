<?php

namespace App\Domain\Staff;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;

/** La lecture du journal des actions sensibles. Il ne peut être ni modifié ni effacé depuis la boutique. */
final class AuditTrail
{
    public const PER_PAGE = 50;

    public const LABELS = [
        'announcement_changed' => 'Annonce modifiée', 'account_deleted' => 'Compte client supprimé',
        'category_created' => 'Catégorie créée', 'category_updated' => 'Catégorie modifiée', 'category_deleted' => 'Catégorie supprimée',
        'category_image_set' => 'Image de catégorie changée', 'category_image_removed' => 'Image de catégorie retirée',
        'banner_created' => 'Bannière ajoutée', 'banner_shown' => 'Bannière affichée', 'banner_hidden' => 'Bannière masquée', 'banner_deleted' => 'Bannière supprimée',
        'product_video_set' => 'Vidéo ajoutée', 'product_video_removed' => 'Vidéo retirée',
        'lots_enabled' => 'Suivi par lot activé', 'lots_disabled' => 'Suivi par lot arrêté', 'lots_settings' => 'Durée minimale des lots changée',
        'lot_received' => 'Entrée dans un lot', 'lot_counted' => 'Lot corrigé', 'lot_blocked' => 'Lot bloqué', 'lot_released' => 'Lot débloqué',
        'review_moderated' => 'Avis modéré',
        'discount_created' => 'Code de réduction créé', 'discount_enabled' => 'Code réactivé', 'discount_disabled' => 'Code désactivé',
        'delivery_zone_saved' => 'Zone de livraison enregistrée', 'pickup_location_saved' => 'Point de retrait enregistré',
        'order_alert_email_changed' => 'E-mail des commandes changé', 'orders_exported' => 'Commandes téléchargées',
        'page_draft_saved' => 'Brouillon de page enregistré', 'page_published' => 'Page publiée', 'page_unpublished' => 'Page retirée',
        'payment_methods_changed' => 'Moyens de paiement changés', 'whatsapp_number_changed' => 'Numéro WhatsApp changé',
        'product_created' => 'Produit créé', 'product_updated' => 'Produit modifié', 'product_published' => 'Produit publié',
        'product_unpublished' => 'Produit dépublié', 'product_duplicated' => 'Produit dupliqué', 'product_deleted' => 'Produit supprimé', 'products_imported' => 'Produits importés',
        'product_attributes_updated' => 'Caractéristiques modifiées', 'product_photos_added' => 'Photos ajoutées',
        'product_photo_main' => 'Photo principale changée', 'product_photo_removed' => 'Photo retirée',
        'variant_updated' => 'Variante modifiée', 'stock_adjusted' => 'Stock ajusté',
        'staff_invited' => 'Invitation créée', 'staff_invitation_cancelled' => 'Invitation annulée', 'staff_invitation_accepted' => 'Invitation acceptée',
        'staff_role_set' => 'Droits changés', 'staff_disabled' => 'Compte désactivé', 'staff_enabled' => 'Compte réactivé',
    ];

    public function paginate(string $action): LengthAwarePaginator
    {
        return DB::table('audit_logs')->leftJoin('users', 'users.id', '=', 'audit_logs.user_id')
            ->when(array_key_exists($action, self::LABELS), fn ($q) => $q->where('action', $action))
            ->orderByDesc('audit_logs.id')
            ->paginate(self::PER_PAGE, ['audit_logs.*', 'users.name as author'])->withQueryString();
    }
}
