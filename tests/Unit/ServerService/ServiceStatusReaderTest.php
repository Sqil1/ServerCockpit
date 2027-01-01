<?php

declare(strict_types=1);

namespace App\Tests\Unit\ServerService;

use App\Enum\ServiceState;
use App\ServerService\ServiceStatus;
use App\ServerService\ServiceStatusReader;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;

final class ServiceStatusReaderTest extends TestCase
{
    private const NOW = 1_800_000_000;
    private const NGINX = ['name' => 'nginx.service', 'state' => 'running', 'startedAt' => 1_799_990_000, 'restarts' => 0, 'shortName' => null];
    private const WEB = ['name' => 'web-fictif', 'state' => 'failed', 'startedAt' => null, 'restarts' => 4, 'shortName' => 'Site à moi - 2'];

    private const INSTANCE = ['name' => 'instance-fictive', 'state' => 'stopped', 'startedAt' => null, 'restarts' => null, 'shortName' => null];

    private string $file;

    protected function setUp(): void
    {
        $this->file = (string) tempnam(sys_get_temp_dir(), 'servercockpit-');
    }

    protected function tearDown(): void
    {
        @unlink($this->file);
    }

    public function testFreshFile(): void
    {
        $report = $this->read(self::content());

        self::assertNull($report->problem);
        self::assertSame(self::NOW - 60, $report->writtenAt);
        self::assertSame(
            [['systemd', 'nginx.service', ServiceState::Running, 1_799_990_000, 0], ['docker', 'web-fictif', ServiceState::Failed, null, 4], ['incus', 'instance-fictive', ServiceState::Stopped, null, null]],
            array_map(static fn (ServiceStatus $s): array => [$s->kind, $s->name, $s->state, $s->startedAt, $s->restarts], $report->services),
        );
    }

    public function testTheKindIsNamed(): void
    {
        self::assertSame(['Service', 'Conteneur Docker', 'Conteneur Incus'], array_map(static fn (ServiceStatus $s): string => $s->kindLabel(), $this->read(self::content())->services));
    }

    public function testOldFileNeverSaysRunning(): void
    {
        self::assertNull($this->read(self::content(['writtenAt' => self::NOW - 180]))->problem);

        $report = $this->read(self::content(['writtenAt' => self::NOW - 181]));
        self::assertNotNull($report->problem);
        self::assertCount(3, $report->services, 'Les noms restent utiles.');
        foreach ($report->services as $service) {
            self::assertSame([ServiceState::Unknown, null, null], [$service->state, $service->startedAt, $service->restarts]);
        }
    }

    /**
     * @return iterable<string, array{string|null}>
     */
    public static function unusableFiles(): iterable
    {
        yield 'absent' => [null];
        yield 'vide' => [''];
        yield 'à moitié écrit' => [substr(self::content(), 0, 60)];
        yield 'autre contenu' => ['"bonjour"'];
        yield 'trop gros' => [self::content().str_repeat(' ', 300_000)];
        yield 'autre version' => [self::content(['version' => 2])];
        yield 'daté du futur' => [self::content(['writtenAt' => self::NOW + 61])];
        yield 'date en texte' => [self::content(['writtenAt' => 'hier'])];
        yield 'champ en trop' => [self::content(['cle' => 'x'])];
        yield 'liste absente' => [(string) json_encode(['version' => 3, 'writtenAt' => self::NOW, 'systemd' => [], 'docker' => []])];
        foreach ([
            'état inventé' => ['state' => 'parfait'],
            'nom avec balise' => ['name' => '<b>nginx</b>'],
            'nom vide' => ['name' => ''],
            'redémarrages négatifs' => ['restarts' => -1],
            'démarrage dans le futur' => ['startedAt' => self::NOW + 3600],
            'variable d\'environnement' => ['env' => ['CLE=fictive']],
        ] as $case => $change) {
            yield $case => [self::content(['systemd' => [$change + self::NGINX]])];
        }
        foreach (self::trappedShortNames() as $case => $shortName) {
            yield 'nom court : '.$case => [self::content(['systemd' => [['shortName' => $shortName] + self::NGINX]])];
        }
        yield 'nom court absent' => [self::content(['systemd' => [array_diff_key(self::NGINX, ['shortName' => 0])]])];
        yield 'nom en double' => [self::content(['systemd' => [self::NGINX, self::NGINX]])];
        yield 'état absent' => [self::content(['systemd' => [['name' => 'nginx.service']]])];
    }

    /**
     * @return array<string, mixed>
     */
    private static function trappedShortNames(): array
    {
        return [
            'vide' => '', 'trop long' => str_repeat('é', 25), 'guillemet' => 'Ba"se', 'apostrophe' => "L'été", 'barre oblique inverse' => 'Ba\\se',
            'retour à la ligne' => "Ba\nse", 'retour à la fin' => "Base\n", 'tabulation' => "Ba\tse", 'code HTML' => '<b>Base</b>', 'entité HTML' => 'Base&lt;',
            'octet nul' => "Ba\0se", 'sens d\'écriture inversé' => "Ba\u{202E}se", 'espace invisible' => "Ba\u{200B}se", 'autre alphabet' => 'Ваse', 'nombre' => 12, 'liste' => ['Base'],
        ];
    }

    public function testTheShortNameIsReadAndTheExactNameKept(): void
    {
        foreach (['Base', 'Œuvre-été 2 à l Aÿ', str_repeat('é', 24)] as $shortName) {
            [$service] = $this->read(self::content(['systemd' => [['shortName' => $shortName] + self::NGINX]]))->services;
            self::assertSame([$shortName, 'nginx.service'], [$service->displayName(), $service->name]);
        }
        [$service] = $this->read(self::content())->services;
        self::assertSame([null, 'nginx.service'], [$service->shortName, $service->displayName()]);

        $old = $this->read(self::content(['writtenAt' => self::NOW - 600]))->services[1];
        self::assertSame(['Site à moi - 2', ServiceState::Unknown], [$old->displayName(), $old->state]);
    }

    #[DataProvider('unusableFiles')]
    public function testUnusableFileGivesNoService(?string $content): void
    {
        $report = $this->read($content);

        self::assertNotNull($report->problem);
        self::assertSame([], $report->services);
        self::assertStringNotContainsString($this->file, $report->problem);
    }

    /**
     * @param array<string, mixed> $changes
     */
    private static function content(array $changes = []): string
    {
        return (string) json_encode($changes + ['version' => 3, 'writtenAt' => self::NOW - 60, 'systemd' => [self::NGINX], 'docker' => [self::WEB], 'incus' => [self::INSTANCE]]);
    }

    private function read(?string $content): \App\ServerService\ServiceReport
    {
        null === $content ? unlink($this->file) : file_put_contents($this->file, $content);

        return (new ServiceStatusReader($this->file, new MockClock('@'.self::NOW)))->read();
    }
}
