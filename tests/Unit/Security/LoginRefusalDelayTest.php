<?php

declare(strict_types=1);

namespace App\Tests\Unit\Security;

use App\EventListener\LoginRefusalDelayListener;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Security\Core\Exception\AuthenticationException;
use Symfony\Component\Security\Core\Exception\BadCredentialsException;
use Symfony\Component\Security\Core\Exception\TooManyLoginAttemptsAuthenticationException;
use Symfony\Component\Security\Http\Authenticator\AuthenticatorInterface;
use Symfony\Component\Security\Http\Event\LoginFailureEvent;

final class LoginRefusalDelayTest extends TestCase
{
    /**
     * @return iterable<string, array{AuthenticationException, float, float}>
     */
    public static function refusals(): iterable
    {
        yield 'compte inconnu, rapide' => [new BadCredentialsException(), 0.007, 1.0];
        yield 'compte connu, ancienne empreinte' => [new BadCredentialsException(), 0.42, 1.0];
        yield 'machine lente' => [new BadCredentialsException(), 1.3, 1.3];
        // Refusé sans rien calculer : attendre occuperait le serveur pour rien.
        yield 'trop d\'essais' => [new TooManyLoginAttemptsAuthenticationException(), 0.007, 0.007];
    }

    #[DataProvider('refusals')]
    public function testEveryRefusalLastsAtLeastOneSecond(AuthenticationException $exception, float $work, float $expected): void
    {
        $clock = new MockClock('2027-01-04 12:00:00');
        $start = (float) $clock->now()->format('U.u');
        $request = Request::create('/login', 'POST', server: ['REQUEST_TIME_FLOAT' => $start]);
        $clock->sleep($work);

        $listener = new LoginRefusalDelayListener($clock, 1.0);
        $listener(new LoginFailureEvent($exception, $this->createStub(AuthenticatorInterface::class), $request, null, 'main'));

        self::assertEqualsWithDelta($expected, (float) $clock->now()->format('U.u') - $start, 0.001);
    }
}
