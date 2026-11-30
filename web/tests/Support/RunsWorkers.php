<?php

namespace Tests\Support;

use Illuminate\Support\Facades\Process;

/** Lance des actions réellement simultanées : un processus et une connexion chacune. */
trait RunsWorkers
{
    /**
     * @param  list<array{0: string, 1: array<string, mixed>}>  $jobs  paires [action, arguments]
     * @return array<string, int> nombre de processus par résultat
     */
    protected function race(array $jobs): array
    {
        $connection = config('database.connections.'.config('database.default'));
        $env = [
            'APP_ENV' => 'testing', 'APP_KEY' => config('app.key'), 'CACHE_STORE' => 'array',
            'DB_CONNECTION' => config('database.default'), 'DB_HOST' => $connection['host'],
            'DB_PORT' => (string) $connection['port'], 'DB_DATABASE' => $connection['database'],
            'DB_USERNAME' => $connection['username'], 'DB_PASSWORD' => $connection['password'],
        ];
        $startAt = sprintf('%.4F', microtime(true) + 4);

        $running = array_map(fn (array $job) => Process::path(base_path())->env($env)->timeout(120)->start([
            PHP_BINARY, base_path('tests/Support/order_worker.php'),
            $job[0], $startAt, base64_encode(json_encode($job[1])),
        ]), $jobs);

        $outcomes = [];
        foreach ($running as $process) {
            $result = $process->wait();
            $output = trim($result->output()) ?: 'AUCUNE_SORTIE '.substr($result->errorOutput(), 0, 300);
            $outcomes[$output] = ($outcomes[$output] ?? 0) + 1;
        }
        ksort($outcomes);

        return $outcomes;
    }
}
