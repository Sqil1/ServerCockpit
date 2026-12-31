<?php

declare(strict_types=1);

namespace App\Tests\Unit\Site;

use App\Enum\CheckFailure;
use App\Site\SiteChecker;
use App\Site\SiteCheckResult;
use App\Tests\Support\LocalSiteGuard;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Process\Process;

/**
 * Interroge un faux site lancé sur cette machine. Rien ne sort sur Internet.
 */
final class SiteCheckerTest extends TestCase
{
    private static Process $server;
    private static int $port;

    public static function setUpBeforeClass(): void
    {
        self::$port = self::freePort();
        self::$server = new Process(
            [\PHP_BINARY, '-S', '127.0.0.1:'.self::$port, \dirname(__DIR__, 2).'/Support/fake-site.php'],
            env: ['PHP_CLI_SERVER_WORKERS' => '6'],
        );
        self::$server->start();
        self::waitFor(self::$port);
    }

    public static function tearDownAfterClass(): void
    {
        self::$server->stop(1);
    }

    /**
     * @return iterable<string, array{string, int, string|null, CheckFailure|null, int|null}>
     */
    public static function pages(): iterable
    {
        yield 'réponse attendue' => ['/ok', 200, null, null, 200];
        yield 'texte présent' => ['/ok', 200, 'Bienvenue', null, 200];
        yield 'texte absent' => ['/ok', 200, 'Au revoir', CheckFailure::MissingText, 200];
        yield 'erreur 500' => ['/erreur', 200, null, CheckFailure::WrongStatus, 500];
        yield 'erreur attendue' => ['/absent', 404, null, null, 404];
        yield 'trois redirections' => ['/saut/3', 200, 'Bienvenue', null, 200];
        yield 'quatre redirections' => ['/saut/4', 200, null, CheckFailure::TooManyRedirects, null];
        yield 'redirection attendue' => ['/saut/1', 302, null, null, 302];
        yield 'redirection vers une adresse locale' => ['/interne', 200, null, CheckFailure::InvalidAddress, null];
        yield 'redirection vers un nom interne' => ['/prive', 200, null, CheckFailure::PrivateAddress, null];
        yield 'redirection vers un fichier' => ['/fichier', 200, null, CheckFailure::InvalidAddress, null];
        yield 'redirection avec identifiant' => ['/identifiant', 200, null, CheckFailure::InvalidAddress, null];
        // Le texte est après quatre mégaoctets : la lecture s'arrête bien avant.
        yield 'page énorme' => ['/enorme', 200, 'FIN', CheckFailure::MissingText, 200];
    }

    #[DataProvider('pages')]
    public function testPage(string $path, int $expectedStatus, ?string $expectedText, ?CheckFailure $failure, ?int $status): void
    {
        $result = $this->check($path, $expectedStatus, $expectedText);

        self::assertSame($failure, $result->failure);
        self::assertSame($status, $result->status);
        self::assertSame(null === $failure, $result->isOk());
        self::assertGreaterThanOrEqual(0, $result->durationMs);
        self::assertNull($result->certificateExpiresAt);
    }

    public function testTheWholeCheckHasATimeLimit(): void
    {
        foreach (['/lent' => null, '/goutte' => 'jamais écrit'] as $path => $text) {
            $start = microtime(true);
            $result = $this->check($path, 200, $text, seconds: 0.6);

            self::assertSame(CheckFailure::Timeout, $result->failure, $path);
            self::assertLessThan(1.5, microtime(true) - $start, $path);
        }
    }

    public function testNobodyAnswers(): void
    {
        $port = self::freePort();
        $result = (new SiteChecker(new LocalSiteGuard($port)))->check('http://'.LocalSiteGuard::HOST.':'.$port.'/', 200, null);

        self::assertSame(CheckFailure::Connection, $result->failure);
    }

    public function testCertificate(): void
    {
        $file = tempnam(sys_get_temp_dir(), 'servercockpit-');
        self::assertIsString($file);
        $key = openssl_pkey_new(['private_key_type' => \OPENSSL_KEYTYPE_EC, 'curve_name' => 'prime256v1']);
        $config = tempnam(sys_get_temp_dir(), 'servercockpit-');
        file_put_contents($config, "[req]\ndistinguished_name=dn\n[dn]\n[ext]\nsubjectAltName=DNS:".LocalSiteGuard::HOST."\nbasicConstraints=CA:TRUE\n");
        $options = ['config' => $config, 'x509_extensions' => 'ext', 'digest_alg' => 'sha256'];
        $request = openssl_csr_new(['commonName' => LocalSiteGuard::HOST], $key, $options);
        $certificate = openssl_csr_sign($request, null, $key, 10, $options);
        openssl_x509_export($certificate, $pem);
        openssl_pkey_export($key, $keyPem, null, $options);
        file_put_contents($file, $pem.$keyPem);

        $port = self::freePort();
        $server = new Process([\PHP_BINARY, \dirname(__DIR__, 2).'/Support/fake-tls-site.php', $file, (string) $port]);
        $server->start();
        self::waitFor($port);
        $url = 'https://'.LocalSiteGuard::HOST.':'.$port.'/';

        try {
            $trusted = (new SiteChecker(new LocalSiteGuard($port), clientOptions: ['cafile' => $file]))->check($url, 200, null);
            self::assertNull($trusted->failure);
            self::assertEqualsWithDelta(time() + 10 * 86400, $trusted->certificateExpiresAt, 60);

            // Sans autorité reconnue, le site n'est pas « en ligne ».
            self::assertSame(CheckFailure::Certificate, (new SiteChecker(new LocalSiteGuard($port)))->check($url, 200, null)->failure);
        } finally {
            $server->stop(1);
            unlink($file);
            unlink($config);
        }
    }

    private function check(string $path, int $status, ?string $text, float $seconds = 10.0): SiteCheckResult
    {
        return (new SiteChecker(new LocalSiteGuard(self::$port), $seconds))->check('http://'.LocalSiteGuard::HOST.':'.self::$port.$path, $status, $text);
    }

    private static function freePort(): int
    {
        $socket = stream_socket_server('tcp://127.0.0.1:0');
        self::assertIsResource($socket);
        $port = (int) substr((string) strrchr((string) stream_socket_get_name($socket, false), ':'), 1);
        fclose($socket);

        return $port;
    }

    private static function waitFor(int $port): void
    {
        for ($i = 0; $i < 100; ++$i) {
            if ($socket = @fsockopen('127.0.0.1', $port)) {
                fclose($socket);

                return;
            }
            usleep(30_000);
        }
        self::fail('Le faux site ne démarre pas.');
    }
}
