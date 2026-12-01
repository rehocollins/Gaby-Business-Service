<?php

namespace App\Domain\Delivery;

use App\Domain\Orders\OrderExport;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** L'argent encaissé par les livreurs : ce qui attend d'être vérifié, et le récapitulatif par livreur et par jour. */
final class CourierCash
{
    public const SUMMARY_DAYS = 31;

    /** @return Collection<int, object> les déclarations pas encore vérifiées, les plus anciennes d'abord */
    public function pending(): Collection
    {
        return $this->query()->whereNull('courier_collections.validated_at')->orderBy('courier_collections.id')->get();
    }

    /**
     * @return list<array{day: string, courier: string, count: int, due: int, declared: int, received: int, gap: int, waiting: int}>
     */
    public function summary(): array
    {
        $rows = [];
        $since = now()->subDays(self::SUMMARY_DAYS);
        foreach ($this->query()->where('declared_at', '>=', $since)->orderByDesc('declared_at')->get() as $c) {
            // Le jour se compte à l'heure du Cameroun.
            $day = OrderExport::localTime($c->declared_at)->format('Y-m-d');
            $row = &$rows["$day|$c->courier_id"];
            $row ??= ['day' => $day, 'courier' => $c->courier, 'count' => 0, 'due' => 0, 'declared' => 0, 'received' => 0, 'gap' => 0, 'waiting' => 0];
            $row['count']++;
            $row['due'] += (int) $c->due_amount;
            $row['declared'] += (int) $c->declared_amount;
            if ($c->validated_at === null) {
                $row['waiting'] += (int) $c->declared_amount; // pas encore remis à la boutique
            } else {
                $row['received'] += (int) $c->received_amount;
                $row['gap'] += (int) $c->received_amount - (int) $c->declared_amount;
            }
            unset($row);
        }

        return array_values($rows);
    }

    private function query(): Builder
    {
        return DB::table('courier_collections')
            ->join('orders', 'orders.id', '=', 'courier_collections.order_id')
            ->join('users', 'users.id', '=', 'courier_collections.courier_id')
            ->select('courier_collections.*', 'orders.number', 'users.name as courier');
    }
}
