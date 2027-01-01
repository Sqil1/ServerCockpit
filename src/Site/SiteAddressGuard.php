<?php

declare(strict_types=1);

namespace App\Site;

use App\Enum\CheckFailure;
use App\Exception\RefusedAddressException;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\IpUtils;

/**
 * Empêche une adresse saisie, ou une redirection, de faire visiter au serveur son propre réseau.
 */
final class SiteAddressGuard implements SiteAddressGuardInterface
{
    private const PORTS = ['http' => 80, 'https' => 443];

    /**
     * En plus des réseaux privés connus de Symfony : diffusion, usages réservés, passerelles.
     */
    private const MORE_REFUSED = ['224.0.0.0/4', '192.0.0.0/24', '192.88.99.0/24', 'ff00::/8', '100::/64', '3fff::/20', '5f00::/16'];

    /**
     * @param string $refusedNetworks d'autres réseaux à refuser, séparés par des virgules
     */
    public function __construct(
        private readonly HostResolverInterface $resolver,
        #[Autowire(env: 'APP_SITES_REFUSED_NETWORKS')]
        private readonly string $refusedNetworks = '',
    ) {
    }

    public function check(string $url): SiteTarget
    {
        // Espaces, retours à la ligne et « \ » sont lus différemment d'un outil à l'autre.
        if (1 === preg_match('/[\x00-\x20\x7f\\\\]/', $url) || !\is_array($parts = parse_url($url)) || '' === ($parts['host'] ?? '')) {
            throw self::invalid('Indiquez une adresse complète, comme https://www.exemple.fr/.');
        }

        $scheme = strtolower($parts['scheme'] ?? '');
        if (!isset(self::PORTS[$scheme])) {
            throw self::invalid('L\'adresse doit commencer par http:// ou https://.');
        }
        if (isset($parts['user']) || isset($parts['pass']) || str_contains((string) strtok(substr($url, \strlen($scheme) + 3), '/?#'), '@')) {
            throw self::invalid('L\'adresse ne doit contenir ni identifiant ni mot de passe.');
        }
        if (isset($parts['port']) && !\in_array($parts['port'], self::PORTS, true)) {
            throw self::invalid('Seuls les ports 80 et 443 sont acceptés.');
        }

        $host = $this->cleanHost($parts['host']);
        $ip = $this->publicAddress($host);

        $url = $scheme.'://'.$host.(isset($parts['port']) ? ':'.$parts['port'] : '').($parts['path'] ?? '/').(isset($parts['query']) ? '?'.$parts['query'] : '');

        return new SiteTarget($url, $host, $ip);
    }

    private function cleanHost(string $host): string
    {
        if (str_starts_with($host, '[')) {
            if (false === filter_var(trim($host, '[]'), \FILTER_VALIDATE_IP, \FILTER_FLAG_IPV6)) {
                throw self::invalid('Cette adresse IP n\'est pas valable.');
            }

            return $host;
        }
        if (false !== filter_var($host, \FILTER_VALIDATE_IP)) {
            return $host;
        }

        $ascii = idn_to_ascii(rtrim($host, '.'), \IDNA_NONTRANSITIONAL_TO_ASCII, \INTL_IDNA_VARIANT_UTS46);
        // Un nom complet, qui finit par des lettres. Cela écarte « localhost » et les nombres qui désignent une adresse IP.
        if (false === $ascii || 1 !== preg_match('/^(?:[a-z0-9_](?:[a-z0-9_-]*[a-z0-9_])?\.)+(?:[a-z]{2,}|xn--[a-z0-9-]+)$/', $ascii)) {
            throw self::invalid('Indiquez un nom de domaine complet, comme www.exemple.fr.');
        }

        return $ascii;
    }

    private function publicAddress(string $host): string
    {
        $literal = trim($host, '[]');
        $addresses = false !== filter_var($literal, \FILTER_VALIDATE_IP) ? [$literal] : $this->resolver->resolve($host);
        if ([] === $addresses) {
            throw new RefusedAddressException(CheckFailure::UnknownHost, 'Ce nom de domaine est introuvable.');
        }

        $refused = $this->refusedNetworks();
        // Une seule adresse privée suffit à refuser : sinon, le hasard du DNS déciderait.
        foreach ($addresses as $address) {
            if (false === filter_var($address, \FILTER_VALIDATE_IP, \FILTER_FLAG_NO_PRIV_RANGE | \FILTER_FLAG_NO_RES_RANGE) || IpUtils::checkIp($address, $refused)) {
                throw new RefusedAddressException(CheckFailure::PrivateAddress, 'Cette adresse mène à un réseau privé ou local. Un service interne se suit par la page « Services et conteneurs ».');
            }
        }

        return $addresses[0];
    }

    /**
     * @return list<string>
     */
    private function refusedNetworks(): array
    {
        $added = array_values(array_filter(array_map('trim', explode(',', $this->refusedNetworks)), static fn (string $network): bool => '' !== $network));
        foreach ($added as $network) {
            [$address, $size] = explode('/', $network, 2) + [1 => ''];
            $max = str_contains($address, ':') ? 128 : 32;
            // Un réglage illisible protégerait moins que prévu, sans prévenir : on refuse tout.
            if (false === filter_var($address, \FILTER_VALIDATE_IP) || !ctype_digit($size) || (int) $size < 1 || (int) $size > $max) {
                throw self::invalid('Le réglage APP_SITES_REFUSED_NETWORKS est incorrect : aucun site ne peut être contrôlé.');
            }
        }

        return [...IpUtils::PRIVATE_SUBNETS, ...self::MORE_REFUSED, ...$added];
    }

    private static function invalid(string $message): RefusedAddressException
    {
        return new RefusedAddressException(CheckFailure::InvalidAddress, $message);
    }
}
