<?php

use App\Domain\Account\DeleteAccount;
use App\Domain\Orders\ExpireOrders;
use App\Domain\Orders\ExpiryReminder;
use App\Domain\Stock\Lots;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('orders:expire', function (ExpireOrders $expireOrders) {
    $result = $expireOrders->handle();
    $this->info("Commandes expirées : {$result['expired']} ; échecs : {$result['failed']}");

    return $result['failed'] === 0 ? 0 : 1;
})->purpose('Annule les commandes en attente, sans paiement, dont le délai est dépassé');

Artisan::command('orders:remind', function (ExpiryReminder $reminder) {
    $result = $reminder->handle();
    $this->info("Rappels envoyés : {$result['sent']} ; échecs : {$result['failed']}");

    return $result['failed'] === 0 ? 0 : 1;
})->purpose('Rappelle par e-mail les commandes en attente bientôt annulées');

Artisan::command('accounts:purge', function (DeleteAccount $accounts) {
    $result = $accounts->purge();
    $this->info("Comptes supprimés chez Firebase : {$result['done']} ; échecs : {$result['failed']}");

    return $result['failed'] === 0 ? 0 : 1;
})->purpose('Reprend les suppressions de comptes restées en attente chez Firebase');

Artisan::command('lots:expire', function () {
    $this->info('Unités sorties de la vente : '.Lots::expireAll());
})->purpose('Sort de la vente les lots arrivés à leur limite');

// Nécessite la tâche cron « schedule:run » sur le serveur (voir docs/installation.md).
Schedule::command('orders:expire')->everyFifteenMinutes()->withoutOverlapping(10);
Schedule::command('orders:remind')->everyFifteenMinutes()->withoutOverlapping(10);
Schedule::command('accounts:purge')->hourly()->withoutOverlapping(10);
// Peu après minuit à l'heure du Cameroun.
Schedule::command('lots:expire')->dailyAt('00:15')->timezone('Africa/Douala')->withoutOverlapping(10);
