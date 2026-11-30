<?php

namespace Tests\Unit;

use App\Support\EmulatorGuard;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RuntimeException;

class EmulatorGuardTest extends TestCase
{
    /** @var array<string, array{0: string|false, 1: mixed, 2: mixed}> */
    private array $saved = [];

    protected function setUp(): void
    {
        parent::setUp();
        foreach (EmulatorGuard::VARIABLES as $name) {
            $this->saved[$name] = [getenv($name), $_ENV[$name] ?? null, $_SERVER[$name] ?? null];
            putenv($name);
            unset($_ENV[$name], $_SERVER[$name]);
        }
    }

    protected function tearDown(): void
    {
        foreach ($this->saved as $name => [$process, $env, $server]) {
            putenv($process === false ? $name : "$name=$process");
            if ($env !== null) {
                $_ENV[$name] = $env;
            } else {
                unset($_ENV[$name]);
            }
            if ($server !== null) {
                $_SERVER[$name] = $server;
            } else {
                unset($_SERVER[$name]);
            }
        }
        parent::tearDown();
    }

    public static function variables(): array
    {
        return array_combine(EmulatorGuard::VARIABLES, array_map(fn ($v) => [$v], EmulatorGuard::VARIABLES));
    }

    #[DataProvider('variables')]
    public function test_production_refuses_each_emulator_variable(string $name): void
    {
        putenv("$name=127.0.0.1:1");
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage($name);
        EmulatorGuard::assertSafe('production');
    }

    public function test_a_variable_present_only_in_env_or_server_is_also_refused(): void
    {
        foreach (['_ENV', '_SERVER'] as $source) {
            $GLOBALS[$source]['FIREBASE_AUTH_EMULATOR_HOST'] = '127.0.0.1:9099';
            try {
                EmulatorGuard::assertSafe('production');
                $this->fail("Non détectée dans $source.");
            } catch (RuntimeException) {
                $this->addToAssertionCount(1);
            }
            unset($GLOBALS[$source]['FIREBASE_AUTH_EMULATOR_HOST']);
        }
    }

    public function test_any_unknown_environment_is_treated_like_production(): void
    {
        putenv('FIREBASE_AUTH_EMULATOR_HOST=127.0.0.1:9099');
        $this->expectException(RuntimeException::class);
        EmulatorGuard::assertSafe('staging');
    }

    public function test_local_and_testing_may_use_emulators(): void
    {
        putenv('FIREBASE_AUTH_EMULATOR_HOST=127.0.0.1:9099');
        EmulatorGuard::assertSafe('local');
        EmulatorGuard::assertSafe('testing');
        $this->addToAssertionCount(1);
    }

    public function test_production_without_emulator_variables_starts(): void
    {
        EmulatorGuard::assertSafe('production');
        $this->addToAssertionCount(1);
    }
}
