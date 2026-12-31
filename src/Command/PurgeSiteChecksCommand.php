<?php

declare(strict_types=1);

namespace App\Command;

use App\Repository\SiteCheckRepository;
use Psr\Clock\ClockInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(
    name: 'app:sites:purge',
    description: 'Efface les résultats de contrôle de plus de 30 jours. Les sites restent'
)]
final class PurgeSiteChecksCommand extends Command
{
    public const DAYS = 30;

    public function __construct(
        private readonly SiteCheckRepository $checkRepository,
        private readonly ClockInterface $clock,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addOption('dry-run', null, InputOption::VALUE_NONE, 'Compte les résultats sans rien effacer');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        // Le jour limite est gardé en entier.
        $limit = \DateTimeImmutable::createFromInterface($this->clock->now())
            ->setTimezone(new \DateTimeZone(date_default_timezone_get()))
            ->setTime(0, 0)
            ->modify('-'.self::DAYS.' days');
        $io = new SymfonyStyle($input, $output);

        if ($input->getOption('dry-run')) {
            $io->note(\sprintf('À effacer : %d résultat(s) avant le %s. Rien n\'a été effacé.', $this->checkRepository->countBefore($limit->getTimestamp()), $limit->format('d/m/Y')));
        } else {
            $io->success(\sprintf('Effacé : %d résultat(s) avant le %s.', $this->checkRepository->deleteBefore($limit->getTimestamp()), $limit->format('d/m/Y')));
        }

        return Command::SUCCESS;
    }
}
