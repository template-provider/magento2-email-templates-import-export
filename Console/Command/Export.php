<?php

declare(strict_types = 1);

namespace TemplateProvider\EMailTemplatesImportExport\Console\Command;

use Exception;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Formatter\OutputFormatter;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\ConsoleOutputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use TemplateProvider\EMailTemplatesImportExport\Model\Exporter;

class Export extends Command
{
    public function __construct(private readonly Exporter $exporter)
    {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->setName('tp:export:email-templates')
            ->setDescription('Export Email Templates');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $errorOutput = $output instanceof ConsoleOutputInterface ? $output->getErrorOutput() : $output;

        try {
            $result = $this->exporter->export();
        } catch (Exception $exception) {
            $errorOutput->writeln(
                '<error>' . OutputFormatter::escape($exception->getMessage()) . '</error>',
                OutputInterface::VERBOSITY_QUIET,
            );

            return self::FAILURE;
        }

        foreach ($result->warnings as $warning) {
            $errorOutput->writeln('<comment>' . OutputFormatter::escape($warning) . '</comment>');
        }

        $output->writeln(
            null === $result->path
                ? 'There are no email templates to export.'
                : \sprintf(
                    'Exported %d email templates and %d media files to %s',
                    $result->entries,
                    $result->media,
                    OutputFormatter::escape($result->path),
                ),
        );

        return self::SUCCESS;
    }
}
