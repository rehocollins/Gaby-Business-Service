<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use RuntimeException;

abstract class TestCase extends BaseTestCase
{
    public function createApplication()
    {
        $app = parent::createApplication();

        // Garde-fou exécuté AVANT toute remise à zéro de la base.
        $database = (string) $app['config']->get('database.connections.'.$app['config']->get('database.default').'.database');
        if (! str_ends_with($database, '_test')) {
            throw new RuntimeException("Tests refusés : la base « $database » ne finit pas par « _test ».");
        }

        return $app;
    }
}
