<?php

// Processus de test : une tentative de commande avec sa propre connexion MySQL.
// Usage : php order_worker.php <userId> <heure de départ> <entrée en base64>

use App\Domain\Orders\CreateOrder;
use App\Domain\Orders\OrderRejected;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;

require __DIR__.'/../../vendor/autoload.php';

$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

if (! $app->environment('testing') || ! str_ends_with(DB::connection()->getDatabaseName(), '_test')) {
    fwrite(STDOUT, 'REFUS_ENVIRONNEMENT');
    exit(1);
}

[, $userId, $startAt, $encoded] = $argv;
$input = json_decode(base64_decode($encoded), true, flags: JSON_THROW_ON_ERROR);

DB::connection()->getPdo();
$late = microtime(true) > (float) $startAt;
while (microtime(true) < (float) $startAt) {
    usleep(500);
}

try {
    $result = $app->make(CreateOrder::class)->handle((int) $userId, $input);
    $output = $result['created'] ? 'CREATED' : 'DUPLICATE';
} catch (OrderRejected $e) {
    $output = 'REJECTED:'.$e->reason;
} catch (Throwable $e) {
    $output = 'ERROR:'.$e::class.':'.substr($e->getMessage(), 0, 200);
}

fwrite(STDOUT, ($late ? 'LATE ' : '').$output);
