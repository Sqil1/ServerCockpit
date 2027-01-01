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
 * Lance le vrai script du serveur avec de faux « systemctl », « docker » et « incus ».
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
              efface.service) printf 'LoadState=not-found\nActiveState=active\nActiveEnterTimestamp=Fri 2026-01-02 03:04:05 UTC\nNRestarts=0\n' ;;
              bavard.service) echo 'Warning: The unit file changed on disk.' >&2; printf 'LoadState=loaded\nActiveState=active\nActiveEnterTimestamp=Fri 2026-01-02 03:04:05 UTC\nNRestarts=0\n' ;;
              vide.service) ;;
              etrange.service) echo 'Reponse imprevue' ;;
              partiel.service) printf 'ActiveState=active\nActiveEnterTimestamp=Fri 2026-01-02 03:04:05 UTC\nNRestarts=0\n' ;;
              absent.service) printf 'LoadState=not-found\nActiveState=inactive\nActiveEnterTimestamp=\nNRestarts=0\n' ;;
              *) exit 1 ;;
            esac
            SH);
        $this->tool('docker', <<<'SH'
            # Comme le vrai outil : il se plaint d'un réglage illisible, puis répond.
            [ -n "${DOCKER_CONFIG:-}" ] || echo 'WARNING: Error loading config file: open /root/.docker/config.json: permission denied' >&2
            for name do :; done
            case "$name" in
              bavard) echo 'WARNING: un autre avertissement' >&2; echo '/bavard running 2026-01-02T03:04:05Z 0 -' ;;
              bavard-absent) echo 'WARNING: un autre avertissement' >&2; echo 'Error response from daemon: No such container: bavard-absent' >&2; exit 1 ;;
              vide) ;;
              etrange) echo 'Reponse imprevue' ;;
              tronque) echo '/tronque running' ;;
              trop-long) echo '/trop-long running 2026-01-02T03:04:05Z 0 - autre' ;;
              deux-lignes) echo 'WARNING: sur la mauvaise sortie'; echo '/deux-lignes running 2026-01-02T03:04:05Z 0 -' ;;
              sans-date) echo '/sans-date running bientot 0 -' ;;
              autre-sante) echo '/autre-sante running 2026-01-02T03:04:05Z 0 nouvelle' ;;
              refus) echo 'permission denied while trying to connect to the Docker daemon socket' >&2; exit 1 ;;
              web-fictif) echo '/web-fictif running 2026-01-02T03:04:05.123456789Z 1 healthy' ;;
              malade) echo '/malade running 2026-01-02T03:04:05Z 0 unhealthy' ;;
              boucle) echo '/boucle restarting 2026-01-02T03:04:05Z 40 -' ;;
              fini) echo '/fini exited 2026-01-02T03:04:05Z 0 -' ;;
              abc) echo '/autre-conteneur running 2026-01-02T03:04:05Z 0 -' ;;
              inconnu) echo 'Error: No such container: inconnu' >&2; exit 1 ;;
              *) echo 'Cannot connect to the Docker daemon' >&2; exit 1 ;;
            esac
            SH);
        $this->tool('incus', <<<'SH'
            # Comme le vrai outil : il veut un dossier où écrire ses réglages.
            [ -w "${INCUS_CONF:-/nonexistent}" ] || { echo 'Error: Failed to create config directory' >&2; exit 1; }
            [ "$1" = query ] && [ "$#" -eq 2 ] || { echo 'appel imprévu' >&2; exit 1; }
            # Réponse relevée sur Incus 6.0.4. Les noms d'interface sont choisis dans le conteneur.
            answer() { printf '{\n\t"cpu": {\n\t\t"usage": 1\n\t},\n\t"disk": null,\n\t"network": {\n\t\t"eth0": {\n\t\t\t"status": "Stopped",\n\t\t\t"state": "up"\n\t\t}\n\t},\n\t"pid": 1,\n\t"started_at": "%s",\n\t"status": "%s",\n\t"status_code": 103\n}\n' "$2" "$1"; }
            case "$2" in
              local:/1.0/instances/web-incus/state) answer Running 2026-01-02T03:04:05.123456789Z ;;
              local:/1.0/instances/arretee/state) answer Stopped 0001-01-01T00:00:00Z ;;
              local:/1.0/instances/gelee/state) answer Frozen 2026-01-02T03:04:05Z ;;
              local:/1.0/instances/cassee/state) answer Error 0001-01-01T00:00:00Z ;;
              local:/1.0/instances/sans-date/state) printf '{\n\t"status": "Running"\n}\n' ;;
              local:/1.0/instances/bavarde/state) echo 'If this is your first time running Incus' >&2; answer Running 2026-01-02T03:04:05Z ;;
              local:/1.0/instances/absente/state) echo 'Error: Failed to fetch instance "absente" in project "default": Instance not found' >&2; exit 1 ;;
              local:/1.0/instances/presque-absente/state) echo 'Error: Failed to fetch instance "autre" in project "default": Instance not found' >&2; exit 1 ;;
              local:/1.0/instances/vide/state) ;;
              local:/1.0/instances/imprevue/state) answer Rayonnante 2026-01-02T03:04:05Z ;;
              local:/1.0/instances/en-ligne/state) echo '{"status": "Running"}' ;;
              local:/1.0/instances/double/state) printf '{\n\t"status": "Running",\n\t"status": "Stopped"\n}\n' ;;
              *) echo 'Error: Get "http://unix.socket/1.0": connect: no such file or directory' >&2; exit 1 ;;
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
            systemd efface.service
            systemd bavard.service
            systemd vide.service
            systemd etrange.service
            systemd partiel.service
            docker web-fictif
            docker malade
            docker boucle
            docker fini
            docker abc
            docker inconnu
            docker coupe
            docker bavard
            docker bavard-absent
            docker vide
            docker etrange
            docker tronque
            docker trop-long
            docker deux-lignes
            docker sans-date
            docker autre-sante
            docker refus
            incus web-incus
            incus arretee
            incus gelee
            incus cassee
            incus sans-date
            incus bavarde
            incus absente
            incus presque-absente
            incus vide
            incus imprevue
            incus en-ligne
            incus double
            incus coupee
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
            // Fichier effacé, mais service encore en marche : il n'est pas introuvable.
            ['efface.service', ServiceState::Running, $start, 0],
            ['bavard.service', ServiceState::Running, $start, 0],
            ['vide.service', ServiceState::Unknown, null, null],
            ['etrange.service', ServiceState::Unknown, null, null],
            ['partiel.service', ServiceState::Unknown, null, null],
            ['web-fictif', ServiceState::Running, $start, 1],
            ['malade', ServiceState::Degraded, $start, 0],
            ['boucle', ServiceState::Starting, null, 40],
            ['fini', ServiceState::Stopped, null, 0],
            // Docker accepte un début d'identifiant : la réponse parle d'un autre conteneur.
            ['abc', ServiceState::Unknown, null, null],
            ['inconnu', ServiceState::Missing, null, null],
            ['coupe', ServiceState::Unknown, null, null],
            ['bavard', ServiceState::Running, $start, 0],
            ['bavard-absent', ServiceState::Missing, null, null],
            ['vide', ServiceState::Unknown, null, null],
            ['etrange', ServiceState::Unknown, null, null],
            ['tronque', ServiceState::Unknown, null, null],
            ['trop-long', ServiceState::Unknown, null, null],
            ['deux-lignes', ServiceState::Unknown, null, null],
            ['sans-date', ServiceState::Unknown, null, null],
            ['autre-sante', ServiceState::Unknown, null, null],
            ['refus', ServiceState::Unknown, null, null],
            ['web-incus', ServiceState::Running, $start, null],
            ['arretee', ServiceState::Stopped, null, null],
            ['gelee', ServiceState::Stopped, null, null],
            ['cassee', ServiceState::Failed, null, null],
            ['sans-date', ServiceState::Running, null, null],
            ['bavarde', ServiceState::Running, $start, null],
            ['absente', ServiceState::Missing, null, null],
            // La réponse parle d'une autre instance.
            ['presque-absente', ServiceState::Unknown, null, null],
            ['vide', ServiceState::Unknown, null, null],
            ['imprevue', ServiceState::Unknown, null, null],
            ['en-ligne', ServiceState::Unknown, null, null],
            ['double', ServiceState::Unknown, null, null],
            ['coupee', ServiceState::Unknown, null, null],
        ], array_map(static fn (ServiceStatus $s): array => [$s->name, $s->state, $s->startedAt, $s->restarts], $report->services));
    }

    public function testABadListWritesNothing(): void
    {
        file_put_contents($this->dir.'/out/services.json', 'ancien');
        foreach (['systemd --all', 'docker a;b', 'systemd $(id)', 'cron tache', 'docker', 'docker web"fictif', 'systemd ../../etc', 'incus', 'incus a/b', 'incus ../autre', 'incus a?project=x', 'incus --all'] as $line) {
            $process = $this->runScript($line);
            self::assertNotSame(0, $process->getExitCode(), $line);
            self::assertStringContainsString('ligne 1', $process->getErrorOutput(), $line);
            self::assertSame('ancien', file_get_contents($this->dir.'/out/services.json'), $line);
        }
    }

    public function testShortNames(): void
    {
        $longest = str_repeat('é', 24);
        $process = $this->runScript("systemd nginx.service Base\nsystemd panne.service\ndocker web-fictif   Site à moi - 2  \nincus web-incus {$longest}\nincus arretee ŒUVRE ÿ\nincus gelee -n");
        self::assertSame(0, $process->getExitCode(), $process->getErrorOutput());

        $report = (new ServiceStatusReader($this->dir.'/out/services.json', new NativeClock()))->read();
        self::assertNull($report->problem);
        self::assertSame(
            [['nginx.service', 'Base'], ['panne.service', null], ['web-fictif', 'Site à moi - 2'], ['web-incus', $longest], ['arretee', 'ŒUVRE ÿ'], ['gelee', '-n']],
            array_map(static fn (ServiceStatus $s): array => [$s->name, $s->shortName], $report->services),
        );
        self::assertSame(ServiceState::Running, $report->services[0]->state);
    }

    public function testATrappedShortNameWritesNothing(): void
    {
        file_put_contents($this->dir.'/out/services.json', 'ancien');
        $traps = [
            'Ba"se', "L'été", 'Ba\\se', 'Base\\', '\\n', '<b>Base</b>', '<script>alert(1)</script>', 'Base&lt;', 'Ba,se', 'Ba_se', 'Base.', 'Base # note', '$(id)', '`id`', '*', '%s',
            "Ba\tse", "Base\r", "Ba\0se", "Ba\x07se", "Ba\xE9se", "Ba\u{202E}se", "Ba\u{200B}se", "Ba\u{00A0}se", "e\u{0301}te", 'Ваse', 'Base 😀', '×', '÷', str_repeat('é', 25), str_repeat('a', 25),
        ];
        foreach ($traps as $trap) {
            $process = $this->runScript("# liste\nsystemd nginx.service Base\nsystemd panne.service ".$trap."\n");
            self::assertSame(1, $process->getExitCode(), $trap);
            self::assertSame("Nom court refusé, ligne 3 de la liste : 24 lettres, chiffres, espaces ou tirets au plus.\n", $process->getErrorOutput(), $trap);
            self::assertSame('ancien', file_get_contents($this->dir.'/out/services.json'), $trap);
        }

        // Un retour à la ligne commence une autre ligne : elle est refusée à son tour.
        $process = $this->runScript("systemd nginx.service Ba\nse");
        self::assertSame(1, $process->getExitCode());
        self::assertStringContainsString('ligne 2', $process->getErrorOutput());
    }

    public function testAnEmptyListIsValid(): void
    {
        self::assertSame(0, $this->runScript('')->getExitCode());
        $report = (new ServiceStatusReader($this->dir.'/out/services.json', new NativeClock()))->read();
        self::assertNull($report->problem);
        self::assertSame([], $report->services);
    }

    public function testDockerAndIncusAreNotRequired(): void
    {
        // Un outil absent et un outil jamais appelé : seuls les noms de la liste comptent.
        $this->tool('docker', 'echo appelé >> "$(dirname "$0")/appels"');
        $this->tool('incus', 'echo appelé >> "$(dirname "$0")/appels"');
        self::assertSame(0, $this->runScript('systemd nginx.service')->getExitCode());
        self::assertFileDoesNotExist($this->dir.'/appels');

        unlink($this->dir.'/docker');
        unlink($this->dir.'/incus');
        self::assertSame(0, $this->runScript("docker web-fictif\nincus web-incus")->getExitCode());
        $report = (new ServiceStatusReader($this->dir.'/out/services.json', new NativeClock()))->read();
        self::assertSame([ServiceState::Unknown, ServiceState::Unknown], array_map(static fn (ServiceStatus $s): ServiceState => $s->state, $report->services));
    }

    public function testTheScriptOnlyReads(): void
    {
        $code = (string) preg_replace('/^\s*#.*$/m', '', (string) file_get_contents(self::SCRIPT));
        preg_match_all('/\b(?:systemctl|docker|incus) ([a-z-]+)/', $code, $calls);

        self::assertSame(['inspect', 'query', 'show'], array_values(array_unique($this->sorted($calls[1]))));
        self::assertDoesNotMatchRegularExpression('/\beval\b|\.Config|\.Env|Environment|ExecStart|logs|-X|--request|expanded|\/config/', $code);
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
