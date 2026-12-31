<?php

declare(strict_types=1);

namespace App\Enum;

/**
 * Pourquoi un contrôle a échoué. Une liste fermée : ni adresse ni message technique ne sont gardés.
 */
enum CheckFailure: string
{
    case InvalidAddress = 'invalid_address';
    case PrivateAddress = 'private_address';
    case UnknownHost = 'unknown_host';
    case Connection = 'connection';
    case Certificate = 'certificate';
    case Timeout = 'timeout';
    case TooManyRedirects = 'too_many_redirects';
    case WrongStatus = 'wrong_status';
    case MissingText = 'missing_text';

    public function label(): string
    {
        return match ($this) {
            self::InvalidAddress => 'Adresse refusée',
            self::PrivateAddress => 'Adresse privée ou locale, refusée',
            self::UnknownHost => 'Nom de domaine introuvable',
            self::Connection => 'Connexion impossible',
            self::Certificate => 'Certificat refusé',
            self::Timeout => 'Pas de réponse à temps',
            self::TooManyRedirects => 'Trop de redirections',
            self::WrongStatus => 'Code de réponse inattendu',
            self::MissingText => 'Texte attendu absent',
        };
    }
}
