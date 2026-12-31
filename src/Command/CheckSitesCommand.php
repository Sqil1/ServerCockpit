<?php

declare(strict_types=1);

namespace App\Command;

use App\Repository\SiteRepository;
use App\Site\SiteCheckerInterface;
use App\Site\SiteCheckRecorder;
use Psr\Clock\ClockInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\Lock\LockFactory;

#[AsCommand(
    name: 'app:sites:check',
    description: 'Contrôle tous les sites suivis. À lancer toutes les cinq minutes'
)]
final class CheckSitesCommand extends Command
{
    public function __construct(
        private readonly SiteRepository $siteRepository,
        private readonly SiteCheckerInterface $checker,
        private readonly SiteCheckRecorder $recorder,
        private readonly LockFactory $lockFactory,
        private readonly ClockInterface $clock,
        private readonly LoggerInterface $logger,
    ) {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $lock = $this->lockFactory->createLock('app-sites-check');
        if (!$lock->acquire()) {
            $io->note('Un contrôle est déjà en cours. Rien n\'a été fait.');

            return Command::SUCCESS;
        }

        $done = $failed = $broken = 0;
        try {
            foreach ($this->siteRepository->findToCheck() as $site) {
                try {
                    $now = $this->clock->now()->getTimestamp();
                    $result = $this->checker->check($site->getUrl(), $site->getExpectedStatus(), $site->getExpectedText());
                    if ($this->recorder->record($site, $result, $now)) {
                        ++$done;
                        $failed += $result->isOk() ? 0 : 1;
                    }
                } catch (\Throwable $exception) {
                    // Une erreur de l'application, pas du site : elle ne doit ni passer pour une panne, ni arrêter les autres.
                    ++$broken;
                    $this->logger->error('Contrôle du site n° {site} impossible ({type}).', ['site' => $site->getId(), 'type' => $exception::class]);
                }
            }
        } finally {
            $lock->release();
        }

        $io->writeln(\sprintf('%d site(s) contrôlé(s), dont %d en échec.', $done, $failed));
        if ($broken > 0) {
            $io->error(\sprintf('%d contrôle(s) impossible(s). Voir le journal technique.', $broken));

            return Command::FAILURE;
        }

        return Command::SUCCESS;
    }
}
