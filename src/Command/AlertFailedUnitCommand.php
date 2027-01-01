<?php

declare(strict_types=1);

namespace App\Command;

use Psr\Clock\ClockInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;
use Symfony\Component\Mailer\Transport\TransportInterface;
use Symfony\Component\Mime\Email;

/**
 * Lancée par servercockpit-alerte@.service quand une tâche du serveur échoue.
 *
 * Le courriel part directement, sans la base : il doit partir même quand elle est en panne.
 * Il ne contient jamais le texte du journal, qui peut citer des données.
 */
#[AsCommand(
    name: 'app:supervision:alerte-unite',
    description: 'Envoie un courriel : une tâche du serveur a échoué'
)]
final class AlertFailedUnitCommand extends Command
{
    private const TEST_UNIT = 'essai';

    public function __construct(
        private readonly TransportInterface $transport,
        private readonly ClockInterface $clock,
        #[Autowire(env: 'default::ALERTES_EMAIL')]
        private readonly ?string $recipient,
        #[Autowire(env: 'default::MAILER_EXPEDITEUR')]
        private readonly ?string $sender,
        #[Autowire(param: 'kernel.project_dir')]
        private readonly string $projectDir,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addArgument('unite', InputArgument::REQUIRED, 'Nom de la tâche en échec, ou « essai »');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $unit = $input->getArgument('unite');
        // Rien d'autre qu'un nom de tâche ne peut entrer dans le courriel.
        if (!\is_string($unit) || 1 !== preg_match('/^[A-Za-z0-9:._-]{1,200}$/D', $unit)) {
            $output->writeln('Nom de tâche refusé.');

            return Command::INVALID;
        }
        if (null === $this->recipient || '' === $this->recipient || null === $this->sender || '' === $this->sender) {
            $output->writeln('Le courriel d\'alerte n\'est pas réglé : rien n\'est envoyé.');

            return Command::FAILURE;
        }

        $host = (string) gethostname();
        $version = basename((string) realpath($this->projectDir));
        $date = \DateTimeImmutable::createFromInterface($this->clock->now())->setTimezone(new \DateTimeZone('Europe/Paris'))->format('d/m/Y à H:i');
        if (self::TEST_UNIT === $unit) {
            $subject = '[ServerCockpit] Essai du courriel d\'alerte';
            $lines = ['Ceci est un essai. Les alertes de ServerCockpit arriveront à cette adresse.', '', 'Machine : '.$host, 'Date : '.$date];
        } else {
            $subject = \sprintf('[ServerCockpit] Échec de %s sur %s', $unit, $host);
            $lines = [
                'Une tâche de ServerCockpit a échoué.',
                '',
                'Tâche : '.$unit,
                'Machine : '.$host,
                'Date : '.$date,
                'Version : '.$version,
                '',
                'Pour lire la raison, sur le serveur :',
                '  sudo journalctl -u '.$unit.' -n 30 --no-pager',
                '',
                'Pour recommencer :',
                '  sudo systemctl start '.$unit,
            ];
        }

        try {
            $this->transport->send((new Email())->from($this->sender)->to($this->recipient)->subject($subject)->text(implode("\n", $lines)."\n"));
        } catch (TransportExceptionInterface $exception) {
            // Le message du fournisseur peut citer le compte : seul son code est gardé.
            $output->writeln(\sprintf('Le courriel n\'est pas parti (%s, code %d).', $exception::class, $exception->getCode()));

            return Command::FAILURE;
        }
        $output->writeln('Courriel envoyé pour '.$unit.'.');

        return Command::SUCCESS;
    }
}
