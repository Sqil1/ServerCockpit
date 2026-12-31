<?php

declare(strict_types=1);

namespace App\Command;

use App\Enum\AuditAction;
use App\Repository\AuditLogRepository;
use App\Service\AuditLogger;
use Psr\Clock\ClockInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(
    name: 'app:audit:purge',
    description: 'Efface les lignes trop anciennes du journal d\'audit'
)]
final class PurgeAuditLogCommand extends Command
{
    public const MONTHS = 6;
    public const PAGE_VIEW_DAYS = 30;

    public function __construct(
        private readonly AuditLogRepository $auditLogRepository,
        private readonly AuditLogger $auditLogger,
        private readonly ClockInterface $clock,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addOption('dry-run', null, InputOption::VALUE_NONE, 'Compte les lignes sans rien effacer');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $dryRun = (bool) $input->getOption('dry-run');

        // Le jour limite est gardé en entier : on n'efface que ce qui le précède.
        $today = \DateTimeImmutable::createFromInterface($this->clock->now())->setTime(0, 0);
        $viewsLimit = $today->modify('-'.self::PAGE_VIEW_DAYS.' days');
        $logLimit = $this->monthsBefore($today, self::MONTHS);

        $views = $dryRun
            ? $this->auditLogRepository->countBefore($viewsLimit, true)
            : $this->auditLogRepository->deleteBefore($viewsLimit, true);
        $others = $dryRun
            ? $this->auditLogRepository->countBefore($logLimit, false)
            : $this->auditLogRepository->deleteBefore($logLimit, false);

        $summary = \sprintf(
            '%d visite(s) de page avant le %s, %d autre(s) ligne(s) avant le %s',
            $views,
            $viewsLimit->format('d/m/Y'),
            $others,
            $logLimit->format('d/m/Y'),
        );

        if ($dryRun) {
            $io->note('À effacer : '.$summary.'. Rien n\'a été effacé.');

            return Command::SUCCESS;
        }

        if ($views + $others > 0) {
            // Le journal garde la trace de ce qui en a été retiré.
            $this->auditLogger->log(AuditAction::Purge, 'AuditLog', description: 'Effacé : '.$summary);
        }
        $io->success('Effacé : '.$summary.'.');

        return Command::SUCCESS;
    }

    /**
     * Six mois avant le 31 août, c'est le 28 février. PHP répondrait le 3 mars et effacerait trois jours de trop.
     */
    private function monthsBefore(\DateTimeImmutable $day, int $months): \DateTimeImmutable
    {
        $month = $day->modify('first day of -'.$months.' months');

        return $month->setDate(
            (int) $month->format('Y'),
            (int) $month->format('n'),
            min((int) $day->format('j'), (int) $month->format('t')),
        );
    }
}
