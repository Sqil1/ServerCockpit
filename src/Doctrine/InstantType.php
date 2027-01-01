<?php

declare(strict_types=1);

namespace App\Doctrine;

use Doctrine\DBAL\Platforms\AbstractPlatform;
use Doctrine\DBAL\Types\BigIntType;

/**
 * Un instant, en secondes universelles. Un entier ordinaire de PostgreSQL s'arrête en janvier 2038.
 */
final class InstantType extends BigIntType
{
    public const NAME = 'instant';

    public function getName(): string
    {
        return self::NAME;
    }

    /**
     * Doctrine rend ces nombres sous forme de texte, pour les machines 32 bits. Le serveur est en 64 bits.
     */
    public function convertToPHPValue(mixed $value, AbstractPlatform $platform): ?int
    {
        return null === $value ? null : (int) $value;
    }

    /**
     * Un commentaire sur la colonne dit à Doctrine que ce BIGINT est un instant.
     */
    public function requiresSQLCommentHint(AbstractPlatform $platform): bool
    {
        return true;
    }
}
