<?php

declare(strict_types = 1);

namespace TemplateProvider\EMailTemplatesImportExport\Console\Command;

use Magento\Framework\App\Area;
use Magento\Framework\App\State;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Formatter\OutputFormatter;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\ConsoleOutputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use TemplateProvider\EMailTemplatesImportExport\Model\Importer;
use TemplateProvider\EMailTemplatesImportExport\Model\ImportMode;
use TemplateProvider\EMailTemplatesImportExport\Model\ImportResult;
use TemplateProvider\EMailTemplatesImportExport\Model\Magento\ExportDirectory;
use Throwable;

class Import extends Command
{
    public function __construct(
        private readonly Importer $importer,
        private readonly ExportDirectory $exportDirectory,
        private readonly State $state,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->setName('tp:import:email-templates')
            ->setDescription('Import Email Templates')
            ->addArgument('mode', InputArgument::REQUIRED, 'Email templates that exist already: update or skip')
            ->addArgument(
                'media-mode',
                InputArgument::REQUIRED,
                'Media files that exist already: update or skip; none does not import any',
            )
            ->addArgument('file-name', InputArgument::REQUIRED, 'Archive in var/export')
            ->addOption('dry-run', null, InputOption::VALUE_NONE, 'Only show what would happen');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $errorOutput = $output instanceof ConsoleOutputInterface ? $output->getErrorOutput() : $output;
        $fileName = $input->getArgument('file-name');
        $mode = $this->mode($input, 'mode');
        $mediaMode = $this->mode($input, 'media-mode');
        $dryRun = true === $input->getOption('dry-run');

        if (!\is_string($fileName) || '' === $fileName) {
            return $this->refuse($errorOutput, 'Please name the archive.');
        }

        if (!$mode instanceof ImportMode || ImportMode::None === $mode) {
            return $this->refuse($errorOutput, 'The mode must be update or skip.');
        }

        if (!$mediaMode instanceof ImportMode) {
            return $this->refuse($errorOutput, 'The media mode must be update, skip or none.');
        }

        try {
            /** @var ImportResult $result */
            $result = $this->state->emulateAreaCode(
                Area::AREA_ADMINHTML,
                fn (): ImportResult => $this->importer->import(
                    $this->exportDirectory->path($fileName),
                    $mode,
                    $mediaMode,
                    $dryRun,
                ),
            );
        } catch (Throwable $throwable) {
            $errorOutput->writeln(
                '<error>' . OutputFormatter::escape($throwable->getMessage()) . '</error>',
                OutputInterface::VERBOSITY_QUIET,
            );
            $errorOutput->writeln('No email template has been imported.', OutputInterface::VERBOSITY_QUIET);

            return self::FAILURE;
        }

        $this->report($result, $output, $errorOutput, $dryRun);

        return self::SUCCESS;
    }

    private function refuse(OutputInterface $errorOutput, string $message): int
    {
        $errorOutput->writeln('<error>' . $message . '</error>', OutputInterface::VERBOSITY_QUIET);

        return self::INVALID;
    }

    private function mode(InputInterface $input, string $argument): ?ImportMode
    {
        $value = $input->getArgument($argument);

        return \is_string($value) ? ImportMode::tryFrom($value) : null;
    }

    private function report(
        ImportResult $result,
        OutputInterface $output,
        OutputInterface $errorOutput,
        bool $dryRun,
    ): void {
        foreach ($result->warnings as $warning) {
            $errorOutput->writeln('<comment>' . OutputFormatter::escape($warning) . '</comment>');
        }

        // a dry run is there to show the details
        $verbosity = $dryRun ? OutputInterface::VERBOSITY_NORMAL : OutputInterface::VERBOSITY_VERBOSE;

        foreach ($result->entries as $planned) {
            $output->writeln(
                OutputFormatter::escape($planned->action->value . ': ' . $planned->entry->name()),
                $verbosity,
            );
        }

        foreach ($result->media as $path) {
            $output->writeln(OutputFormatter::escape('media: ' . $path), $verbosity);
        }

        $output->writeln(\sprintf(
            $dryRun
                ? 'A total of %d item(s) would be imported/updated. Nothing has been changed.'
                : 'A total of %d item(s) have been imported/updated.',
            $result->count(),
        ));
    }
}
