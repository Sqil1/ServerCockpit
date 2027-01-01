<?php

declare(strict_types=1);

namespace App\Tests\Unit\Server;

use App\EventListener\SecurityHeadersListener;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Process\Process;

/**
 * Ce qui se vérifie sans serveur. Le reste est essayé dans une machine Debian jetable.
 */
final class ServerScriptsTest extends TestCase
{
    private const DIR = __DIR__.'/../../../server/';
    private const BIN = __DIR__.'/../../../bin/deployer-construire';

    /**
     * @return iterable<string, array{string}>
     */
    public static function scripts(): iterable
    {
        foreach (['commun', 'installer-vpn', 'certificat', 'installer', 'desinstaller', 'sauvegarder', 'restaurer', 'reglages', 'ouvrir', 'deployer'] as $name) {
            yield $name => [self::DIR.$name.'.sh'];
        }
        yield 'deployer-construire' => [self::BIN];
    }

    #[DataProvider('scripts')]
    public function testTheScriptIsValidAndStopsAtTheFirstError(string $script): void
    {
        self::assertFileExists($script);
        $check = new Process(['bash', '-n', $script]);
        self::assertSame(0, $check->run(), $check->getErrorOutput());
        self::assertMatchesRegularExpression('/^set -Eeuo pipefail$|^\. .*commun\.sh/m', (string) file_get_contents($script));
    }

    /**
     * Les autres applications du serveur ne doivent jamais être interrompues.
     */
    #[DataProvider('scripts')]
    public function testSharedServicesAreNeverRestarted(string $script): void
    {
        $code = (string) preg_replace('/^\s*#.*$/m', '', (string) file_get_contents($script));

        self::assertDoesNotMatchRegularExpression('/\b(restart|stop|kill|try-restart)\b[^\n]*\b(nginx|php8\.4-fpm|postgresql|incus|ufw|ssh)/', $code);
        self::assertDoesNotMatchRegularExpression('/apt(-get)?\b[^\n]*(?<!--no-)\b(upgrade|dist-upgrade|full-upgrade|autoremove)\b/', $code);
        self::assertDoesNotMatchRegularExpression('/ufw\s+(disable|reset|reload|default|--force)/', $code);
        self::assertDoesNotMatchRegularExpression('/\brm -rf? (\/|"?\$\{?\w+\}?"?\/?)(\s|$)/', str_replace(['rm -rf "$TRAVAIL"', 'rm -rf "${TRAVAIL:?}"'], '', $code), 'Chaque effacement vise un dossier précis.');
    }

    public function testWithoutRootNothingHappens(): void
    {
        if (0 === posix_geteuid()) {
            self::markTestSkipped('Ce test se lance sans les droits root.');
        }
        foreach (['installer-vpn', 'certificat', 'installer', 'desinstaller', 'sauvegarder', 'restaurer', 'reglages', 'ouvrir', 'deployer'] as $name) {
            $process = new Process(['bash', self::DIR.$name.'.sh']);
            self::assertSame(1, $process->run(), $name);
            self::assertStringContainsString('root', $process->getErrorOutput(), $name);
        }
    }

    /**
     * nginx sert seul les images, styles et scripts : il doit poser les mêmes protections que l'application.
     */
    public function testStaticFilesHaveTheSameHeadersAsPages(): void
    {
        $nginx = (string) file_get_contents(self::DIR.'nginx/entetes.conf');
        $headers = (new \ReflectionClassConstant(SecurityHeadersListener::class, 'HEADERS'))->getValue();
        $headers['Strict-Transport-Security'] = 'max-age='.(new \ReflectionClassConstant(SecurityHeadersListener::class, 'HTTPS_SECONDS'))->getValue();

        foreach ($headers as $name => $value) {
            self::assertStringContainsString(\sprintf('add_header %s "%s" always;', $name, $value), $nginx);
        }
        self::assertSame(\count($headers), substr_count($nginx, 'add_header'));
    }

    /**
     * nginx ne sert directement que les dossiers nommés : un fichier public oublié répondrait « introuvable ».
     */
    public function testEveryPublicFileIsServed(): void
    {
        $nginx = (string) file_get_contents(self::DIR.'nginx/servercockpit.conf');
        $public = \dirname(__DIR__, 3).'/public';
        foreach ((array) scandir($public) as $name) {
            if (\in_array($name, ['.', '..', 'index.php', '.htaccess', 'bundles'], true)) {
                continue;
            }
            $served = is_dir($public.'/'.$name) ? str_contains($nginx, 'location ^~ /'.$name.'/ {') : 1 === preg_match('/^error\.(css|svg)$/', (string) $name);
            self::assertTrue($served, $name.' n\'est pas servi par nginx.');
        }
    }

    public function testNoRealNameIsWritten(): void
    {
        $settings = (string) file_get_contents(self::DIR.'installation.example.conf');

        self::assertMatchesRegularExpression('/^DOMAINE=\S+\.example$/m', $settings);
        self::assertMatchesRegularExpression('/^COURRIEL=\S+@\S+\.example$/m', $settings);
    }

    /** Incus bloqué ne doit pas bloquer l'installation sans fin. */
    public function testEveryCallToIncusHasATimeLimit(): void
    {
        $script = (string) file_get_contents(\dirname(__DIR__, 3).'/server/installer-vpn.sh');

        self::assertGreaterThan(0, preg_match_all('/^.*\bincus (?:project|network|query|list) .*$/m', $script, $lines));
        foreach ($lines[0] as $line) {
            self::assertStringContainsString('timeout 10 incus ', $line);
        }
    }

    /** Les clés sont lues dans un fichier de root : elles n'apparaissent jamais dans la liste des commandes. */
    public function testKeysAreTypedWithoutBeingShown(): void
    {
        $script = (string) file_get_contents(self::DIR.'reglages.sh');

        self::assertMatchesRegularExpression('/^lire_secret\(\) .*?read -rsp /ms', $script);
        self::assertSame(3, preg_match_all('/^    lire_secret \'(Clé d|Clé secrète|Mot de passe)/m', $script));
        self::assertSame(2, substr_count($script, 'umask 077'));
        self::assertDoesNotMatchRegularExpression('/--s3-|config create/', $script);
    }

    /** Une copie faite avant une mise à jour n'efface jamais celle d'une nuit. */
    public function testEachKindOfBackupIsCountedApart(): void
    {
        self::assertStringContainsString('-name "base-*-$SORTE.dump.age" | sort -r', (string) file_get_contents(self::DIR.'sauvegarder.sh'));
        self::assertStringContainsString('sauvegarder.sh --nuit', (string) file_get_contents(self::DIR.'systemd/servercockpit-sauvegarde.service'));
        foreach (['installer', 'desinstaller'] as $name) {
            self::assertDoesNotMatchRegularExpression('/bash [^\n]*sauvegarder\.sh/', (string) file_get_contents(self::DIR.$name.'.sh'));
        }
    }

    /** Le mot de passe d'envoi n'est donné qu'à la tâche qui envoie le courriel, jamais aux pages. */
    public function testAFailedBackupSendsAMail(): void
    {
        self::assertStringContainsString('OnFailure=servercockpit-alerte@%n.service', (string) file_get_contents(self::DIR.'systemd/servercockpit-sauvegarde.service'));
        foreach ((array) glob(self::DIR.'systemd/*') as $unit) {
            self::assertSame(str_contains((string) $unit, 'alerte@'), str_contains((string) file_get_contents((string) $unit), 'courriel.env'), (string) $unit);
        }
    }

    public function testTheSendingScriptNeedsAServer(): void
    {
        foreach (['' => 'est absent', '-oProxyCommand=essai' => 'mal écrit'] as $server => $reason) {
            $process = new Process(['bash', self::BIN], env: ['SERVERCOCKPIT_SERVEUR' => $server]);
            self::assertSame(1, $process->run());
            self::assertStringContainsString($reason, $process->getErrorOutput());
        }
    }

    /** Retirer le dernier appareil le coupe vraiment, et n'empêche pas la mise à jour suivante. */
    public function testTheVpnCanBeWrittenWithoutAnyDevice(): void
    {
        $script = <<<'BASH'
            set -Eeuo pipefail; shopt -s lastpipe
            MARQUE=essai; VPN_ADRESSE=192.0.2.1; VPN_PORT=1; CLE=cle; RELAIS=relais; INTERFACE=essai0; CONF=conf
            APPAREILS=$(mktemp); echo '# Aucun appareil.' >"$APPAREILS"
            poser() { cat; }
            eval "$(sed -n '/^ecrire_reglages() {/,/^}/p' "$1")"
            ecrire_reglages; rm -f "$APPAREILS"; echo FIN
            BASH;
        $process = new Process(['bash', '-c', $script, 'essai', self::DIR.'installer-vpn.sh']);

        self::assertSame(0, $process->run(), $process->getErrorOutput());
        self::assertStringContainsString('FIN', $process->getOutput());
    }

    /** Une coupure après le contrôle de santé ne doit jamais remettre l'ancien programme avec la nouvelle base. */
    public function testTheUpdateIsFinishedBeforeItsNoteIsPutAway(): void
    {
        $script = (string) file_get_contents(self::DIR.'installer.sh');
        $health = strpos($script, "verifier_sante || erreur 'ServerCockpit ne répond pas");
        self::assertIsInt($health);
        self::assertLessThan(strpos($script, 'mv -f "$ETAT/en-cours" "$ETAT/precedente"', $health), strpos($script, 'EN_BASCULE=0', $health));
    }
}
