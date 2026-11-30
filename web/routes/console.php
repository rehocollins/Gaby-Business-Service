<?php

use App\Domain\Orders\ExpireOrders;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('orders:expire', function (ExpireOrders $expireOrders) {
    $result = $expireOrders->handle();
    $this->info("Commandes expirées : {$result['expired']} ; échecs : {$result['failed']}");

    return $result['failed'] === 0 ? 0 : 1;
})->purpose('Annule les commandes en attente, sans paiement, dont le délai est dépassé');

// Nécessite la tâche cron « schedule:run » sur le serveur (voir docs/installation.md).
Schedule::command('orders:expire')->everyFifteenMinutes()->withoutOverlapping(10);
