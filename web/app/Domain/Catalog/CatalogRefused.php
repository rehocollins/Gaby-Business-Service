<?php

namespace App\Domain\Catalog;

use RuntimeException;

/** Action refusée sur le catalogue ou le stock : rien n'a été modifié. Le message s'affiche tel quel. */
final class CatalogRefused extends RuntimeException
{
    public function __construct(
        string $message,
        public readonly string $field = 'action',
        public readonly bool $forbidden = false,
    ) {
        parent::__construct($message);
    }
}
