<?php

// Processus de test : une action (commandes, stock, catégories) avec sa propre connexion MySQL.
// Usage : php order_worker.php <action> <heure de départ> <arguments JSON en base64>

use App\Domain\Catalog\CatalogRefused;
use App\Domain\Catalog\ManageCategory;
use App\Domain\Orders\CancelOrder;
use App\Domain\Orders\CreateOrder;
use App\Domain\Orders\ExpireOrders;
use App\Domain\Orders\OrderActionRefused;
use App\Domain\Orders\OrderRejected;
use App\Domain\Orders\OrderStatus;
use App\Domain\Orders\UpdateOrderStatus;
use App\Domain\Payments\RecordPayment;
use App\Domain\Stock\AdjustStock;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;

require __DIR__.'/../../vendor/autoload.php';

$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

if (! $app->environment('testing') || ! str_ends_with(DB::connection()->getDatabaseName(), '_test')) {
    fwrite(STDOUT, 'REFUS_ENVIRONNEMENT');
    exit(1);
}

[, $action, $startAt, $encoded] = $argv;
$args = json_decode(base64_decode($encoded), true, flags: JSON_THROW_ON_ERROR);

config(['cache.default' => 'database']); // verrous partagés entre processus, comme en service

DB::connection()->getPdo();
$late = microtime(true) > (float) $startAt;
while (microtime(true) < (float) $startAt) {
    usleep(500);
}

try {
    $output = match ($action) {
        'create' => $app->make(CreateOrder::class)->handle($args['user'], $args['input'], $args['guest'] ?? null)['created'] ? 'CREATED' : 'DUPLICATE',
        'cancel' => $app->make(CancelOrder::class)->handle($args['actor'], $args['order'], 'essai') ? 'CANCELLED' : 'ALREADY_CANCELLED',
        'confirm' => $app->make(UpdateOrderStatus::class)->handle($args['actor'], $args['order'], OrderStatus::Confirmed) ? 'CONFIRMED' : 'ALREADY_CONFIRMED',
        'expire' => $app->make(ExpireOrders::class)->expire($args['order']) ? 'EXPIRED' : 'NOT_EXPIRED',
        'pay' => $app->make(RecordPayment::class)->handle($args['actor'], $args['order'], $args['input'])['recorded'] ? 'RECORDED' : 'ALREADY_RECORDED',
        'adjust' => $app->make(AdjustStock::class)->handle($args['actor'], $args['variant'], $args['type'], $args['quantity'], $args['request']) ? 'APPLIED' : 'ALREADY_APPLIED',
        'move' => $app->make(ManageCategory::class)->update($args['actor'], $args['category'], $args['name'], $args['parent'], 1) ?? 'MOVED',
    };
} catch (OrderRejected|OrderActionRefused $e) {
    $output = 'REJECTED:'.$e->reason;
} catch (CatalogRefused $e) {
    $output = 'REJECTED:catalog';
} catch (Throwable $e) {
    $output = 'ERROR:'.$e::class.':'.substr($e->getMessage(), 0, 200);
}

fwrite(STDOUT, ($late ? 'LATE ' : '').$output);
