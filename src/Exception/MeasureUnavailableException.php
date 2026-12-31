<?php

declare(strict_types=1);

namespace App\Exception;

/**
 * Une mesure ne peut pas être lue. Le message contient des chemins : il va au journal technique, pas à l'écran.
 */
final class MeasureUnavailableException extends \RuntimeException
{
}
