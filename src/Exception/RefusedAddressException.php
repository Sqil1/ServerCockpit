<?php

declare(strict_types=1);

namespace App\Exception;

use App\Enum\CheckFailure;

/**
 * Une adresse que l'application n'a pas le droit d'interroger. Le message est fait pour l'écran.
 */
final class RefusedAddressException extends \RuntimeException
{
    public function __construct(public readonly CheckFailure $failure, string $message)
    {
        parent::__construct($message);
    }
}
