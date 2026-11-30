<?php

namespace App\Support;

use RuntimeException;

/**
 * Empêche la production de démarrer avec une variable d'émulateur.
 *
 * Avec FIREBASE_AUTH_EMULATOR_HOST, la signature des jetons n'est plus
 * vérifiée : un faux jeton est accepté.
 */
final class EmulatorGuard
{
    public const VARIABLES = [
        'FIREBASE_AUTH_EMULATOR_HOST',
        'FIRESTORE_EMULATOR_HOST',
        'FIREBASE_STORAGE_EMULATOR_HOST',
        'STORAGE_EMULATOR_HOST',
        'FIREBASE_DATABASE_EMULATOR_HOST',
    ];

    public static function assertSafe(string $environment): void
    {
        // Seuls ces environnements ont le droit d'utiliser les émulateurs.
        if (in_array($environment, ['local', 'testing'], true)) {
            return;
        }

        $defined = array_values(array_filter(self::VARIABLES, self::isDefined(...)));

        if ($defined !== []) {
            throw new RuntimeException(
                "Démarrage refusé : variable(s) d'émulateur définie(s) en environnement « $environment » : "
                .implode(', ', $defined).'.'
            );
        }
    }

    private static function isDefined(string $name): bool
    {
        // Les bibliothèques lisent ces trois sources ; env() ne suffit pas
        // quand la configuration est en cache.
        foreach ([getenv($name), $_ENV[$name] ?? null, $_SERVER[$name] ?? null] as $value) {
            if (is_string($value) && $value !== '') {
                return true;
            }
        }

        return false;
    }
}
