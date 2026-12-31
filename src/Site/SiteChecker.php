<?php

declare(strict_types=1);

namespace App\Site;

use App\Enum\CheckFailure;
use App\Exception\RefusedAddressException;
use Symfony\Component\HttpClient\Exception\TimeoutException;
use Symfony\Component\HttpClient\HttpClient;
use Symfony\Contracts\HttpClient\Exception\TransportExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;
use Symfony\Contracts\HttpClient\ResponseInterface;

/**
 * Contrôle un site, sans jamais lui faire confiance : temps, redirections et lecture sont limités.
 */
final class SiteChecker implements SiteCheckerInterface
{
    private const MAX_REDIRECTS = 3;
    private const MAX_BYTES = 512 * 1024;

    /**
     * @param float                $maxSeconds    pour le contrôle entier, redirections comprises
     * @param array<string, mixed> $clientOptions
     */
    public function __construct(
        private readonly SiteAddressGuardInterface $guard,
        private readonly float $maxSeconds = 10.0,
        private readonly array $clientOptions = [],
    ) {
    }

    public function check(string $url, int $expectedStatus, ?string $expectedText): SiteCheckResult
    {
        $start = microtime(true);
        $certificateExpiresAt = $status = $failure = null;

        try {
            // Suivre les redirections soi-même permet de vérifier chaque adresse avant de s'y connecter.
            for ($redirects = 0;; ++$redirects) {
                $target = $this->guard->check($url);
                $client = $this->client();
                $response = $this->request($client, $target, $start);
                $code = $response->getStatusCode();
                $this->checkConnectedIp($response, $target);
                $certificateExpiresAt = $this->earliest($certificateExpiresAt, $this->certificateEnd($response));
                $location = $this->redirection($response, $target);

                if ($code === $expectedStatus || $code < 300 || $code >= 400 || null === $location) {
                    $status = $code;
                    break;
                }
                $response->cancel();
                if ($redirects >= self::MAX_REDIRECTS) {
                    return $this->result(CheckFailure::TooManyRedirects, null, $start, $certificateExpiresAt);
                }
                $url = $location;
            }

            $failure = match (true) {
                $status !== $expectedStatus => CheckFailure::WrongStatus,
                null !== $expectedText && !$this->contains($client, $response, $expectedText, $start) => CheckFailure::MissingText,
                default => null,
            };
            $response->cancel();
        } catch (RefusedAddressException $exception) {
            $failure = $exception->failure;
        } catch (TransportExceptionInterface $exception) {
            $status = null;
            $failure = match (true) {
                $this->secondsLeft($start) <= 0.05 => CheckFailure::Timeout,
                1 === preg_match('/ssl|tls|certificate/i', $exception->getMessage()) => CheckFailure::Certificate,
                default => CheckFailure::Connection,
            };
        }

        return $this->result($failure, $status, $start, $certificateExpiresAt);
    }

    /**
     * Un client neuf à chaque étape : il ne garde ni connexion ouverte ni adresse apprise plus tôt.
     */
    private function client(): HttpClientInterface
    {
        return HttpClient::create($this->clientOptions, maxPendingPushes: 0);
    }

    private function request(HttpClientInterface $client, SiteTarget $target, float $start): ResponseInterface
    {
        $left = max(0.001, $this->secondsLeft($start));

        return $client->request('GET', $target->url, [
            // Se connecte à l'adresse vérifiée, sans redemander au DNS, qui pourrait répondre autre chose.
            'resolve' => [$target->host => $target->ip],
            // Un relais choisirait lui-même l'adresse.
            'no_proxy' => '*',
            'max_redirects' => 0,
            'timeout' => $left,
            'max_duration' => $left,
            'buffer' => false,
            'capture_peer_cert_chain' => true,
            // Sans compression : quelques octets ne peuvent pas devenir des gigaoctets.
            'headers' => ['User-Agent' => 'ServerCockpit', 'Accept-Encoding' => 'identity'],
        ]);
    }

    /**
     * L'outil HTTP retire sans rien dire l'identifiant d'une redirection : une adresse complète est donc lue telle quelle.
     */
    private function redirection(ResponseInterface $response, SiteTarget $target): ?string
    {
        $location = trim($response->getHeaders(false)['location'][0] ?? '');

        return match (true) {
            '' === $location => null,
            str_starts_with($location, '//') => strstr($target->url, '//', true).$location,
            1 === preg_match('/^[a-z][a-z0-9+.-]*:/i', $location) => $location,
            default => $response->getInfo('redirect_url') ?: null,
        };
    }

    /**
     * Second verrou : l'adresse réellement jointe doit être celle qui a été vérifiée.
     */
    private function checkConnectedIp(ResponseInterface $response, SiteTarget $target): void
    {
        $ip = $response->getInfo('primary_ip');
        if (!\is_string($ip) || false === @inet_pton($ip) || @inet_pton($ip) !== @inet_pton($target->ip)) {
            $response->cancel();
            throw new RefusedAddressException(CheckFailure::PrivateAddress, 'Adresse jointe différente de l\'adresse vérifiée.');
        }
    }

    private function contains(HttpClientInterface $client, ResponseInterface $response, string $text, float $start): bool
    {
        $content = '';
        foreach ($client->stream($response, max(0.001, $this->secondsLeft($start))) as $chunk) {
            if ($chunk->isTimeout()) {
                $response->cancel();

                throw new TimeoutException('Lecture trop longue.');
            }
            $content .= $chunk->getContent();
            if (str_contains($content, $text)) {
                return true;
            }
            if (\strlen($content) >= self::MAX_BYTES) {
                return false;
            }
        }

        return false;
    }

    private function certificateEnd(ResponseInterface $response): ?int
    {
        $certificate = $response->getInfo('peer_certificate_chain')[0] ?? null;
        $end = $certificate ? openssl_x509_parse($certificate)['validTo_time_t'] ?? null : null;

        // La base garde un nombre positif de 32 bits : jusqu'en 2106.
        return null === $end ? null : max(0, min(4_294_967_295, (int) $end));
    }

    private function earliest(?int $first, ?int $second): ?int
    {
        return null === $first || null === $second ? $first ?? $second : min($first, $second);
    }

    private function secondsLeft(float $start): float
    {
        return $this->maxSeconds - (microtime(true) - $start);
    }

    private function result(?CheckFailure $failure, ?int $status, float $start, ?int $certificateExpiresAt): SiteCheckResult
    {
        return new SiteCheckResult($failure, $status, (int) round(1000 * (microtime(true) - $start)), $certificateExpiresAt);
    }
}
