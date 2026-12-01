<?php

namespace App\Domain\Account;

use App\Domain\Orders\CreateOrder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

/** Coordonnées gardées à la demande du client, et ses accords pour les offres (aucun envoi pour l'instant). */
final class Preferences
{
    private const FIELDS = ['contact', 'first_name', 'last_name', 'whatsapp_phone', 'secondary_phone', 'neighborhood', 'landmark'];

    private const CONSENTS = ['email' => 'email_offers_consent_at', 'whatsapp' => 'whatsapp_offers_consent_at'];

    public function profile(int $userId): ?object
    {
        return DB::table('delivery_profiles')->where('user_id', $userId)->first();
    }

    /** @param  array<string, mixed>  $input  validées ici avec les règles de la commande */
    public function saveProfile(int $userId, array $input): void
    {
        $rules = array_intersect_key(CreateOrder::customerRules(['fulfillment_method' => 'delivery'] + $input), array_flip(self::FIELDS));
        // Retrait ou expédition : le quartier de Yaoundé et le repère ne sont pas toujours saisis.
        $rules['neighborhood'] = ['nullable', 'string', 'max:120'];
        $rules['landmark'] = ['nullable', 'string', 'max:255'];
        $data = Validator::make($input, $rules)->validate() + array_fill_keys(self::FIELDS, null);

        DB::table('delivery_profiles')->upsert(
            [['user_id' => $userId, 'created_at' => now(), 'updated_at' => now()] + array_intersect_key($data, array_flip(self::FIELDS))],
            ['user_id'], [...self::FIELDS, 'updated_at'],
        );
    }

    public function deleteProfile(int $userId): void
    {
        DB::table('delivery_profiles')->where('user_id', $userId)->delete();
    }

    /** À la commande : une case cochée donne l'accord ; une case laissée vide ne retire rien. @param  list<string>  $given */
    public function give(int $userId, array $given): void
    {
        foreach (array_intersect_key(self::CONSENTS, array_flip($given)) as $column) {
            DB::table('users')->where('id', $userId)->whereNull($column)->update([$column => now()]);
        }
    }

    /** Depuis le compte : l'état des cases fait foi, le retrait est immédiat. @param  list<string>  $given */
    public function set(int $userId, array $given): void
    {
        $this->give($userId, $given);
        foreach (array_diff_key(self::CONSENTS, array_flip($given)) as $column) {
            DB::table('users')->where('id', $userId)->update([$column => null]);
        }
    }
}
