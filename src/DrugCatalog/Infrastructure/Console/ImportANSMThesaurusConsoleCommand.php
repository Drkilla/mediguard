<?php

declare(strict_types=1);

namespace App\DrugCatalog\Infrastructure\Console;

use App\DrugCatalog\Application\Command\ImportANSMThesaurus\ImportANSMThesaurusCommand;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\Messenger\MessageBusInterface;

/**
 * CLI : lance l'import du Thesaurus ANSM via le command.bus.
 *
 * Usage :
 *   bin/console drug-catalog:import-thesaurus
 *   bin/console drug-catalog:import-thesaurus --pdf=/path/to/thesaurus.pdf
 */
#[AsCommand(
    name: 'drug-catalog:import-thesaurus',
    description: 'Import le Thesaurus ANSM des interactions medicamenteuses',
)]
final class ImportANSMThesaurusConsoleCommand extends Command
{
    public function __construct(
        private readonly MessageBusInterface $commandBus,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addOption('pdf', null, InputOption::VALUE_REQUIRED, 'Chemin local vers le PDF du Thesaurus (optionnel)');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);

        /** @var string|null $pdf */
        $pdf = $input->getOption('pdf');

        $io->title('Import Thesaurus ANSM');
        $io->text(null === $pdf ? 'Telechargement depuis l\'ANSM...' : 'Import depuis fichier local...');

        try {
            $this->commandBus->dispatch(new ImportANSMThesaurusCommand($pdf));
        } catch (\Throwable $e) {
            $io->error(sprintf('Echec de l\'import : %s', $e->getMessage()));

            return Command::FAILURE;
        }

        $io->success('Import termine.');

        return Command::SUCCESS;
    }
}
