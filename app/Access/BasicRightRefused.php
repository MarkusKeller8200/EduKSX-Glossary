<?php

namespace App\Access;

use InvalidArgumentException;

/** Grundrecht abgeschaltet (403) oder Mengengrenze erreicht (429), RO12 GK8/GK9. */
final class BasicRightRefused extends InvalidArgumentException
{
    public function __construct(string $message, public readonly int $status)
    {
        parent::__construct($message);
    }
}
