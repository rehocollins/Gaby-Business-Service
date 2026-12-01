<?php

namespace App\Domain\Orders;

use RuntimeException;

/** Sert à annuler la transaction d'un calcul d'essai tout en gardant son résultat. */
final class PreviewResult extends RuntimeException
{
    /** @param  array{before: array<string, mixed>, after: array<string, mixed>}  $result */
    public function __construct(public readonly array $result)
    {
        parent::__construct('Aperçu : rien n’a été enregistré.');
    }
}
