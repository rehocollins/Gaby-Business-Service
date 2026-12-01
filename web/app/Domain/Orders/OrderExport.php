<?php

namespace App\Domain\Orders;

use App\Domain\Payments\Balance;
use App\Domain\Staff\Ability;
use App\Domain\Staff\AuditLog;
use App\Domain\Staff\StaffGuard;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** Le relevé des commandes, pour que la boutique en garde une copie. Il contient des données de clients. */
final class OrderExport
{
    /** Périodes proposées, en jours. null : tout. */
    public const PERIODS = ['30' => 30, '90' => 90, 'tout' => null];

    // shortcut: 300 commandes demandent 21 s et 230 Mo à dompdf ; au-delà de 200 on choisit des dates.
    // À préparer en tâche de fond si la boutique doit sortir plus de 200 commandes d'un coup.
    public const MAX_ORDERS = 200;

    /** Vérifie le droit et inscrit au journal qui a emporté les données. */
    public function authorize(int $actorId, string $period): void
    {
        DB::transaction(function () use ($actorId, $period) {
            StaffGuard::authorize($actorId, Ability::ExportOrders);
            AuditLog::record($actorId, 'orders_exported', 'orders', 0, null, ['period' => $period]);
        });
    }

    /**
     * Les bornes de la période et son nom. Deux dates saisies remplacent la période choisie.
     *
     * @param  ?string  $first  AAAA-MM-JJ, premier jour au Cameroun
     * @param  ?string  $last  AAAA-MM-JJ, dernier jour compris
     * @return array{from: ?CarbonImmutable, to: ?CarbonImmutable, label: string} bornes en UTC, « to » exclu
     */
    public function bounds(string $period, ?string $first = null, ?string $last = null): array
    {
        if ($first === null && $last === null) {
            $days = self::PERIODS[$period];

            return [
                'from' => $days === null ? null : CarbonImmutable::now('UTC')->subDays($days),
                'to' => null,
                'label' => $days === null ? 'Toutes les commandes' : "$days derniers jours",
            ];
        }
        $day = fn (string $date) => CarbonImmutable::createFromFormat('!Y-m-d', $date, 'Africa/Douala');
        $french = fn (string $date) => $day($date)->format('d/m/Y');

        return [
            'from' => $first === null ? null : $day($first)->utc(),
            'to' => $last === null ? null : $day($last)->addDay()->utc(),
            'label' => match (true) {
                $first === null => 'Jusqu’au '.$french($last),
                $last === null => 'Depuis le '.$french($first),
                default => 'Du '.$french($first).' au '.$french($last),
            },
        ];
    }

    /**
     * Les commandes de la période, de la plus ancienne à la plus récente, avec leurs totaux.
     *
     * @return array{orders: list<array{order: object, items: Collection, steps: list<array{status: string, at: CarbonImmutable}>, cancelReason: ?string}>, totals: array<string, int>}
     */
    public function report(?CarbonImmutable $from = null, ?CarbonImmutable $to = null): array
    {
        $orders = $this->query($from, $to)->orderBy('created_at')->orderBy('id')->get();
        $ids = $orders->pluck('id');
        $items = DB::table('order_items')->whereIn('order_id', $ids)->orderBy('id')->get()->groupBy('order_id');
        $events = DB::table('order_events')->whereIn('order_id', $ids)->whereNotNull('to_status')
            ->whereColumn('to_status', '!=', 'from_status')->orderBy('id')->get()->groupBy('order_id');

        $totals = ['count' => 0, 'cancelled' => 0, 'amount' => 0, 'paid' => 0, 'due' => 0, 'refund' => 0];
        $lines = [];
        foreach ($orders as $o) {
            $cancelled = $o->status === OrderStatus::Cancelled->value;
            $balance = Balance::of($o);
            $totals['count']++;
            $totals['cancelled'] += (int) $cancelled;
            $totals['amount'] += $cancelled ? 0 : Balance::due($o); // les articles rendus sont retirés
            $totals['paid'] += (int) $o->amount_paid;
            $totals['due'] += max(0, $balance);
            $totals['refund'] += max(0, -$balance);

            $history = $events->get($o->id, collect());
            $lines[] = [
                'order' => $o,
                'items' => $items->get($o->id, collect()),
                'steps' => $history->map(fn ($e) => ['status' => $e->to_status, 'at' => self::localTime($e->created_at)])->values()->all(),
                // Le motif écrit par l’équipe est dans l’historique ; la commande ne garde qu’un code.
                'cancelReason' => ! $cancelled ? null : ($o->cancel_reason === OrderCanceller::EXPIRED
                    ? 'Expirée sans confirmation'
                    : $history->firstWhere('to_status', OrderStatus::Cancelled->value)?->reason),
            ];
        }

        return ['orders' => $lines, 'totals' => $totals];
    }

    public function count(?CarbonImmutable $from = null, ?CarbonImmutable $to = null): int
    {
        return $this->query($from, $to)->count();
    }

    /** Les dates sont enregistrées en UTC et lues à l’heure du Cameroun. */
    public static function localTime(string $utc): CarbonImmutable
    {
        return CarbonImmutable::parse($utc, 'UTC')->timezone('Africa/Douala');
    }

    private function query(?CarbonImmutable $from, ?CarbonImmutable $to): Builder
    {
        return DB::table('orders')
            ->when($from !== null, fn ($q) => $q->where('created_at', '>=', $from))
            ->when($to !== null, fn ($q) => $q->where('created_at', '<', $to));
    }
}
