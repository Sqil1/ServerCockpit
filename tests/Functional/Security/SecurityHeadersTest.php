<?php

declare(strict_types=1);

namespace App\Tests\Functional\Security;

use App\Tests\Support\FunctionalTestCase;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\HttpFoundation\Response;

/**
 * Chaque réponse porte les en-têtes de protection, erreurs comprises.
 */
final class SecurityHeadersTest extends FunctionalTestCase
{
    private const POLICY = "default-src 'none'; script-src 'self'; style-src 'self'; img-src 'self'; font-src 'self'; connect-src 'self'; form-action 'self'; frame-ancestors 'none'; base-uri 'none'";

    /**
     * Hors débogage, Symfony ne refait jamais son cache seul : il faut repartir d'un cache neuf.
     */
    public static function setUpBeforeClass(): void
    {
        (new Filesystem())->remove(glob(\dirname(__DIR__, 3).'/var/cache/test/App_KernelTestContainer.*') ?: []);
    }

    protected function setUp(): void
    {
        parent::setUp();
        // Comme en ligne : en mode débogage, Symfony montre sa propre page d'erreur, sans politique.
        self::ensureKernelShutdown();
        $this->client = static::createClient(['debug' => false]);
    }

    public function testEveryKindOfResponse(): void
    {
        $this->client->request('GET', '/dashboard/');
        $this->assertProtected(302);
        $this->client->request('GET', '/login');
        $this->assertProtected(200);

        $this->client->loginUser($this->findUser(self::USER));
        foreach (['/dashboard/' => 200, '/sites' => 200, '/services' => 200, '/dashboard/api/system-stats' => 200, '/admin/user' => 403, '/rien-ici' => 404] as $url => $status) {
            $this->client->request('GET', $url);
            $this->assertProtected($status);
        }
        $this->client->request('POST', '/sites');
        $this->assertProtected(405);
    }

    /**
     * La page d'erreur de Symfony contient son style : la politique la rendrait illisible.
     */
    public function testErrorPageHasNothingInline(): void
    {
        $this->client->loginUser($this->findUser(self::USER));
        $crawler = $this->client->request('GET', '/rien-ici');
        self::assertResponseStatusCodeSame(404);
        self::assertSelectorTextContains('h2', '404');
        self::assertSelectorTextSame('h1', 'Page introuvable');
        self::assertSame('fr', $crawler->filter('html')->attr('lang'));
        self::assertCount(0, $crawler->filter('style, script, [style], [href^="data:"]'));
        self::assertCount(2, $links = $crawler->filter('link[href]'));
        foreach ($links->extract(['href']) as $href) {
            self::assertFileExists(\dirname(__DIR__, 3).'/public'.$href);
        }
        self::assertStringNotContainsString('rien-ici', (string) $this->client->getResponse()->getContent());
    }

    public function testBrowserKeepsHttpsOnlyWhenHttpsIsUsed(): void
    {
        $this->client->request('GET', '/login');
        self::assertResponseNotHasHeader('Strict-Transport-Security');

        $this->client->request('GET', '/login', server: ['HTTPS' => 'on']);
        self::assertResponseHeaderSame('Strict-Transport-Security', 'max-age=86400');
    }

    private function assertProtected(int $status): void
    {
        $url = $this->client->getRequest()->getUri();
        $response = $this->client->getResponse();
        self::assertInstanceOf(Response::class, $response);
        self::assertSame($status, $response->getStatusCode(), $url);
        self::assertSame(self::POLICY, $response->headers->get('Content-Security-Policy'), $url);
        self::assertSame('nosniff', $response->headers->get('X-Content-Type-Options'), $url);
        self::assertSame('DENY', $response->headers->get('X-Frame-Options'), $url);
        self::assertSame('same-origin', $response->headers->get('Referrer-Policy'), $url);
    }
}
