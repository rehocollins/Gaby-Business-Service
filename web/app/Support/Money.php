<?php

namespace App\Support;

final class Money
{
    /** 24000 → « 24 000 FCFA », sans retour à la ligne au milieu. */
    public static function fcfa(int $amount): string
    {
        return number_format($amount, 0, ',', "\u{202F}")."\u{00A0}FCFA";
    }
}
