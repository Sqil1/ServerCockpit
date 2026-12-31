<?php

declare(strict_types=1);

namespace App\Tests\Unit\Site;

use App\Enum\CheckFailure;
use App\Exception\RefusedAddressException;
use App\Site\SiteAddressGuard;
use App\Tests\Support\FakeHostResolver;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class SiteAddressGuardTest extends TestCase
{
    /**
     * @return iterable<array{string, CheckFailure}>
     */
    public static function refusedAddresses(): iterable
    {
        foreach ([
            'ftp://site-fictif.example/', 'file:///etc/passwd', 'gopher://site-fictif.example/', '//site-fictif.example/', 'site-fictif.example', '', 'http://', 'http:///ok',
            'http://moi@site-fictif.example/', 'http://moi:cle@site-fictif.example/', 'http://@site-fictif.example/',
            "http://site-fictif.example/\r\nHost: autre", 'http://site-fictif.example\\@interne.example/', 'http://site-fictif.example/ espace',
            'http://site-fictif.example:22/', 'http://site-fictif.example:3306/', 'http://site-fictif.example:0/', 'http://site-fictif.example:99999/',
            'http://localhost/', 'http://serveur/', 'http://localhost./',
            // Autres façons d'écrire 127.0.0.1.
            'http://2130706433/', 'http://0x7f000001/', 'http://0177.0.0.1/', 'http://127.1/', 'http://0x7f.0.0.1/',
        ] as $url) {
            yield $url => [$url, CheckFailure::InvalidAddress];
        }

        foreach ([
            'http://127.0.0.1/', 'https://127.0.0.1/', 'http://10.1.2.3/', 'http://172.16.0.1/', 'http://192.168.1.1/', 'http://169.254.169.254/', 'http://100.64.0.1/', 'http://0.0.0.0/', 'http://224.0.0.1/', 'http://255.255.255.255/', 'http://192.0.0.8/',
            'http://[::1]/', 'http://[::]/', 'http://[fd00::1]/', 'http://[fe80::1]/', 'http://[ff02::1]/', 'http://[::ffff:127.0.0.1]/', 'http://[::ffff:7f00:1]/', 'http://[64:ff9b::7f00:1]/', 'http://[2002:7f00:1::]/',
            'http://interne.example/', 'https://INTERNE.example/', 'http://mixte.example/', 'http://mixte6.example/',
        ] as $url) {
            yield $url => [$url, CheckFailure::PrivateAddress];
        }

        yield 'nom inconnu' => ['http://inconnu.example/', CheckFailure::UnknownHost];
    }

    #[DataProvider('refusedAddresses')]
    public function testRefusedAddress(string $url, CheckFailure $reason): void
    {
        try {
            (new SiteAddressGuard(new FakeHostResolver()))->check($url);
            self::fail('Adresse acceptée : '.$url);
        } catch (RefusedAddressException $exception) {
            self::assertSame($reason, $exception->failure);
        }
    }

    public function testPublicAddressIsPinnedToTheVerifiedIp(): void
    {
        $guard = new SiteAddressGuard(new FakeHostResolver());

        $target = $guard->check('HTTPS://Site-Fictif.example./chemin?a=1');
        self::assertSame(['https://site-fictif.example/chemin?a=1', 'site-fictif.example', FakeHostResolver::PUBLIC_IP], [$target->url, $target->host, $target->ip]);
        self::assertSame('http://93.184.215.14:80/', $guard->check('http://93.184.215.14:80')->url);
        self::assertSame('2606:4700::1111', $guard->check('https://[2606:4700::1111]/')->ip);
    }

    public function testADomainThatChangesItsAddressIsRefusedTheSecondTime(): void
    {
        $guard = new SiteAddressGuard(new FakeHostResolver(['mobile.example' => [[FakeHostResolver::PUBLIC_IP], ['127.0.0.1']]]));
        $guard->check('http://mobile.example/');

        $this->expectException(RefusedAddressException::class);
        $guard->check('http://mobile.example/');
    }

    public function testMoreNetworksCanBeRefused(): void
    {
        // Un VPN peut utiliser des adresses qui ont l'air publiques.
        $guard = new SiteAddressGuard(new FakeHostResolver(), '93.184.0.0/16, 2606:4700::/32');
        foreach (['http://site-fictif.example/', 'http://[2606:4700::1111]/'] as $url) {
            try {
                $guard->check($url);
                self::fail($url);
            } catch (RefusedAddressException $exception) {
                self::assertSame(CheckFailure::PrivateAddress, $exception->failure);
            }
        }
    }

    public function testAWrongSettingRefusesEverything(): void
    {
        $this->expectException(RefusedAddressException::class);
        (new SiteAddressGuard(new FakeHostResolver(), '10.8.0.0/quatre'))->check('http://site-fictif.example/');
    }
}
