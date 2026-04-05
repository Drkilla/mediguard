<?php

declare(strict_types=1);

namespace App\DrugCatalog\Infrastructure\Console;

use App\DrugCatalog\Application\Command\ImportBDPMDrugs\ImportBDPMDrugsCommand;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\Messenger\MessageBusInterface;

/**
 * CLI : lance l'import BDPM via le command.bus.
 *
 * Usage :
 *   bin/console drug-catalog:import-bdpm
 *   bin/console drug-catalog:import-bdpm --cis=/path/to/CIS.txt --compo=/path/to/COMPO.txt
 */
#[AsCommand(
    name: 'drug-catalog:import-bdpm',
    description: 'Import le catalogue BDPM (specialites + substances) depuis l\'ANSM',
)]
final class ImportBDPMDrugsConsoleCommand extends Command
{
    public function __construct(
        private readonly MessageBusInterface $commandBus,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addOption('cis', null, InputOption::VALUE_REQUIRED, 'Chemin local vers CIS_bdpm.txt (optionnel)')
            ->addOption('compo', null, InputOption::VALUE_REQUIRED, 'Chemin local vers CIS_COMPO_bdpm.txt (optionnel)');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);

        /** @var string|null $cis */
        $cis = $input->getOption('cis');
        /** @var string|null $compo */
        $compo = $input->getOption('compo');

        if ((null === $cis) !== (null === $compo)) {
            $io->error('Les options --cis et --compo doivent etre fournies ensemble (ou aucune des deux).');

            return Command::INVALID;
        }

        $io->title('Import BDPM');
        $io->text(null === $cis ? 'Telechargement depuis l\'ANSM...' : 'Import depuis fichiers locaux...');

        try {
            $this->commandBus->dispatch(new ImportBDPMDrugsCommand($cis, $compo));
        } catch (\Throwable $e) {
            $io->error(sprintf('Echec de l\'import : %s', $e->getMessage()));

            return Command::FAILURE;
        }

        $io->success('Import termine.');

        return Command::SUCCESS;
    }
}
