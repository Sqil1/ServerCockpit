<?php

declare(strict_types=1);

namespace App\Tests\Unit\ServerService;

use App\Enum\ServiceState;
use App\ServerService\ServiceStatus;
use App\ServerService\ServiceStatusReader;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\NativeClock;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Process\Process;

/**
 * Lance le vrai script du serveur avec de faux « systemctl » et « docker ».
 */
final class StatusScriptTest extends TestCase
{
    private const SCRIPT = __DIR__.'/../../../server/service-status.sh';

    private string $dir;

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir().'/servercockpit-'.bin2hex(random_bytes(6));
        mkdir($this->dir.'/out', recursive: true);
        // Seul changement : le dossier des faux outils passe avant les vrais.
        $script = (string) file_get_contents(self::SCRIPT);
        self::assertStringContainsString("\nPATH=", $script);
        file_put_contents($this->dir.'/script.sh', str_replace("\nPATH=", "\nPATH=".$this->dir.':', $script));
        $this->tool('systemctl', <<<'SH'
            for name do :; done
            case "$name" in
              nginx.service) printf 'LoadState=loaded\nActiveState=active\nActiveEnterTimestamp=Fri 2026-01-02 03:04:05 UTC\nNRestarts=2\nEnvironment=CLE=valeur-secrete\n' ;;
              panne.service) printf 'LoadState=loaded\nActiveState=failed\nActiveEnterTimestamp=\nNRestarts=5\n' ;;
              arret.timer) printf 'LoadState=loaded\nActiveState=inactive\nActiveEnterTimestamp=\n' ;;
              absent.service) printf 'LoadState=not-found\nActiveState=inactive\nActiveEnterTimestamp=\nNRestarts=0\n' ;;
              *) exit 1 ;;
            esac
            SH);
        $this->tool('docker', <<<'SH'
            for name do :; done
            case "$name" in
              web-fictif) echo '/web-fictif running 2026-01-02T03:04:05.123456789Z 1 healthy' ;;
              malade) echo '/malade running 2026-01-02T03:04:05Z 0 unhealthy' ;;
              boucle) echo '/boucle restarting 2026-01-02T03:04:05Z 40 -' ;;
              fini) echo '/fini exited 2026-01-02T03:04:05Z 0 -' ;;
              abc) echo '/autre-conteneur running 2026-01-02T03:04:05Z 0 -' ;;
              inconnu) echo 'Error: No such container: inconnu' >&2; exit 1 ;;
              *) echo 'Cannot connect to the Docker daemon' >&2; exit 1 ;;
            esac
            SH);
    }

    protected function tearDown(): void
    {
        (new Filesystem())->remove($this->dir);
    }

    public function testTheApplicationReadsWhatTheScriptWrites(): void
    {
        $process = $this->runScript(<<<'TXT'
            # Un commentaire, puis une ligne vide.

            systemd nginx.service
            systemd panne.service
            systemd arret.timer
            systemd absent.service
            systemd refuse.service
            docker web-fictif
            docker malade
            docker boucle
            docker fini
            docker abc
            docker inconnu
            docker coupe
            TXT);
        self::assertSame(0, $process->getExitCode(), $process->getErrorOutput());

        $content = (string) file_get_contents($this->dir.'/out/services.json');
        self::assertStringNotContainsString('secrete', $content);
        self::assertSame(['services.json'], array_values(array_diff((array) scandir($this->dir.'/out'), ['.', '..'])), 'Aucun fichier de travail ne reste.');
        self::assertSame('0644', substr(\sprintf('%o', fileperms($this->dir.'/out/services.json')), -4));

        $report = (new ServiceStatusReader($this->dir.'/out/services.json', new NativeClock()))->read();
        self::assertNull($report->problem, $content);
        $start = strtotime('2026-01-02 03:04:05 UTC');
        self::assertSame([
            ['nginx.service', ServiceState::Running, $start, 2],
            ['panne.service', ServiceState::Failed, null, 5],
            ['arret.timer', ServiceState::Stopped, null, null],
            ['absent.service', ServiceState::Missing, null, null],
            ['refuse.service', ServiceState::Unknown, null, null],
            ['web-fictif', ServiceState::Running, $start, 1],
            ['malade', ServiceState::Degraded, $start, 0],
            ['boucle', ServiceState::Starting, null, 40],
            ['fini', ServiceState::Stopped, null, 0],
            // Docker accepte un début d'identifiant : ce n'est pas le conteneur demandé.
            ['abc', ServiceState::Missing, null, null],
            ['inconnu', ServiceState::Missing, null, null],
            ['coupe', ServiceState::Unknown, null, null],
        ], array_map(static fn (ServiceStatus $s): array => [$s->name, $s->state, $s->startedAt, $s->restarts], $report->services));
    }

    public function testABadListWritesNothing(): void
    {
        file_put_contents($this->dir.'/out/services.json', 'ancien');
        foreach (['systemd --all', 'docker a;b', 'systemd $(id)', 'cron tache', 'docker', 'docker web-fictif autre', 'docker web"fictif', 'systemd ../../etc'] as $line) {
            $process = $this->runScript($line);
            self::assertNotSame(0, $process->getExitCode(), $line);
            self::assertStringContainsString('ligne 1', $process->getErrorOutput(), $line);
            self::assertSame('ancien', file_get_contents($this->dir.'/out/services.json'), $line);
        }
    }

    public function testAnEmptyListIsValid(): void
    {
        self::assertSame(0, $this->runScript('')->getExitCode());
        $report = (new ServiceStatusReader($this->dir.'/out/services.json', new NativeClock()))->read();
        self::assertNull($report->problem);
        self::assertSame([], $report->services);
    }

    public function testTheScriptOnlyReads(): void
    {
        $code = (string) preg_replace('/^\s*#.*$/m', '', (string) file_get_contents(self::SCRIPT));
        preg_match_all('/\b(?:systemctl|docker) ([a-z-]+)/', $code, $calls);

        self::assertSame(['inspect', 'show'], array_values(array_unique($this->sorted($calls[1]))));
        self::assertDoesNotMatchRegularExpression('/\beval\b|\.Config|\.Env|Environment|ExecStart|logs/', $code);
    }

    /**
     * @param list<string> $values
     *
     * @return list<string>
     */
    private function sorted(array $values): array
    {
        sort($values);

        return $values;
    }

    private function runScript(string $list): Process
    {
        file_put_contents($this->dir.'/services.list', $list);
        $process = new Process(['sh', $this->dir.'/script.sh', $this->dir.'/services.list', $this->dir.'/out/services.json']);
        $process->run();

        return $process;
    }

    private function tool(string $name, string $code): void
    {
        file_put_contents($this->dir.'/'.$name, "#!/bin/sh\n".$code."\n");
        chmod($this->dir.'/'.$name, 0755);
    }
}
