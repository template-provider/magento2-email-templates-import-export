<?php

declare(strict_types = 1);

namespace TemplateProvider\EMailTemplatesImportExport\Test\Unit\Console;

use Magento\Framework\App\State;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Tester\CommandTester;
use TemplateProvider\EMailTemplatesImportExport\Console\Command\Export;
use TemplateProvider\EMailTemplatesImportExport\Console\Command\Import;
use TemplateProvider\EMailTemplatesImportExport\Model\Action;
use TemplateProvider\EMailTemplatesImportExport\Model\Entry;
use TemplateProvider\EMailTemplatesImportExport\Model\Exporter;
use TemplateProvider\EMailTemplatesImportExport\Model\ExportResult;
use TemplateProvider\EMailTemplatesImportExport\Model\Importer;
use TemplateProvider\EMailTemplatesImportExport\Model\ImportExportException;
use TemplateProvider\EMailTemplatesImportExport\Model\ImportMode;
use TemplateProvider\EMailTemplatesImportExport\Model\ImportResult;
use TemplateProvider\EMailTemplatesImportExport\Model\Magento\ExportDirectory;
use TemplateProvider\EMailTemplatesImportExport\Model\PlannedEntry;

/**
 * @internal
 */
#[CoversClass(Export::class)]
#[CoversClass(Import::class)]
final class CommandTest extends TestCase
{
    /** @var list<mixed> arguments of the import */
    private array $imported = [];

    public function test_export_prints_the_path_and_the_warnings(): void
    {
        $tester = $this->export(new ExportResult('/export/<b>.zip', 2, 3, ['<info>watch out</info>']));

        self::assertSame(0, $tester->getStatusCode());
        self::assertSame("Exported 2 email templates and 3 media files to /export/<b>.zip\n", $tester->getDisplay());
        self::assertSame("\e[33m<info>watch out</info>\e[39m\n", $tester->getErrorOutput());
        self::assertSame('tp:export:email-templates', (new Export(self::createStub(Exporter::class)))->getName());
        self::assertSame('Export Email Templates', (new Export(self::createStub(Exporter::class)))->getDescription());
    }

    public function test_export_without_content(): void
    {
        self::assertSame("There are no email templates to export.\n", $this->export(new ExportResult(null, 0, 0, []))->getDisplay());
    }

    public function test_quiet_hides_everything_but_errors(): void
    {
        $quiet = OutputInterface::VERBOSITY_QUIET;
        $failure = new ImportExportException('broken');

        self::assertSame(
            "\e[37;41mbroken\e[39;49m\nNo email template has been imported.\n",
            $this->import([], $quiet, $failure)->getErrorOutput(),
        );
        self::assertSame("\e[37;41mbroken\e[39;49m\n", $this->export($failure, $quiet)->getErrorOutput());
        self::assertStringContainsString('The mode must be', $this->import(['mode' => 'x'], $quiet)->getErrorOutput());

        $import = $this->import([], $quiet);
        self::assertSame('', $import->getDisplay() . $import->getErrorOutput());
    }

    public function test_export_that_fails(): void
    {
        $tester = $this->export(new ImportExportException('<b>disk</b> full'));

        self::assertSame(1, $tester->getStatusCode());
        self::assertSame('', $tester->getDisplay());
        self::assertSame("\e[37;41m<b>disk</b> full\e[39;49m\n", $tester->getErrorOutput());
    }

    /**
     * @param array<string, bool|string> $options
     * @param list<mixed> $expected
     */
    #[DataProvider('options')]
    public function test_import_passes_the_options_on(array $options, array $expected): void
    {
        $this->import($options);

        self::assertSame(['/export/a.zip', ...$expected], $this->imported);
    }

    /**
     * @return iterable<string, array{array<string, bool|string>, list<mixed>}>
     */
    public static function options(): iterable
    {
        yield 'update' => [[], [ImportMode::Update, ImportMode::Update, false]];

        yield 'skip' => [['mode' => 'skip', 'media-mode' => 'none'], [ImportMode::Skip, ImportMode::None, false]];

        yield 'dry run' => [['media-mode' => 'skip', '--dry-run' => true], [ImportMode::Update, ImportMode::Skip, true]];
    }

    public function test_import_prints_the_total_and_the_warnings(): void
    {
        $tester = $this->import([]);

        self::assertSame(0, $tester->getStatusCode());
        self::assertSame("A total of 2 item(s) have been imported/updated.\n", $tester->getDisplay());
        self::assertSame("\e[33m<info>watch out</info>\e[39m\n", $tester->getErrorOutput());
    }

    public function test_import_shows_details_on_request(): void
    {
        $details = "create: Email template \"Order\"\nskip: Email template \"Order\"\nmedia: <b>.png\n";

        self::assertSame(
            $details . "A total of 2 item(s) have been imported/updated.\n",
            $this->import([], OutputInterface::VERBOSITY_VERBOSE)->getDisplay(),
        );
        self::assertSame(
            $details . "A total of 2 item(s) would be imported/updated. Nothing has been changed.\n",
            $this->import(['--dry-run' => true])->getDisplay(),
        );
    }

    /**
     * @param array<string, string> $options
     */
    #[DataProvider('invalidOptions')]
    public function test_import_refuses_unknown_options(array $options, string $message): void
    {
        $tester = $this->import($options);

        self::assertSame(2, $tester->getStatusCode());
        self::assertSame("\e[37;41m" . $message . "\e[39;49m\n", $tester->getErrorOutput());
        self::assertSame([], $this->imported);
    }

    /**
     * @return iterable<string, array{array<string, string>, string}>
     */
    public static function invalidOptions(): iterable
    {
        yield 'no file' => [['file-name' => ''], 'Please name the archive.'];

        yield 'unknown mode' => [['mode' => 'x'], 'The mode must be update or skip.'];

        yield 'mode for media' => [['mode' => 'none'], 'The mode must be update or skip.'];

        yield 'unknown media mode' => [['media-mode' => 'x'], 'The media mode must be update, skip or none.'];
    }

    public function test_import_that_fails(): void
    {
        $tester = $this->import([], OutputInterface::VERBOSITY_NORMAL, new ImportExportException('<b>broken</b>'));

        self::assertSame(1, $tester->getStatusCode());
        self::assertSame('', $tester->getDisplay());
        self::assertSame("\e[37;41m<b>broken</b>\e[39;49m\nNo email template has been imported.\n", $tester->getErrorOutput());
    }

    private function export(
        ExportResult|ImportExportException $result,
        int $verbosity = OutputInterface::VERBOSITY_NORMAL,
    ): CommandTester {
        $exporter = self::createStub(Exporter::class);
        $exporter->method('export')->willReturnCallback(
            static fn (): ExportResult => $result instanceof ImportExportException ? throw $result : $result,
        );

        return $this->execute(new Export($exporter), [], $verbosity);
    }

    /**
     * @param array<string, bool|string> $options
     */
    private function import(
        array $options,
        int $verbosity = OutputInterface::VERBOSITY_NORMAL,
        ImportExportException ...$failures,
    ): CommandTester {
        $entry = new Entry('Order', []);
        $importer = self::createStub(Importer::class);
        $importer->method('import')->willReturnCallback(
            function (mixed ...$arguments) use ($entry, $failures): ImportResult {
                $this->imported = array_values($arguments);

                return isset($failures[0]) ? throw $failures[0] : new ImportResult([
                    new PlannedEntry($entry, Action::Create, null, []),
                    new PlannedEntry($entry, Action::Skip, 7, []),
                ], ['<b>.png'], ['<info>watch out</info>']);
            },
        );
        $directory = self::createStub(ExportDirectory::class);
        $directory->method('path')->willReturnCallback(static fn (string $name): string => '/export/' . $name);
        $state = self::createStub(State::class);
        $state->method('emulateAreaCode')->willReturnCallback(
            static fn (string $area, callable $callback): mixed => 'adminhtml' === $area ? $callback() : null,
        );
        $command = new Import($importer, $directory, $state);
        self::assertSame('tp:import:email-templates', $command->getName());
        self::assertSame('Import Email Templates', $command->getDescription());

        return $this->execute($command, $options + ['mode' => 'update', 'media-mode' => 'update', 'file-name' => 'a.zip'], $verbosity);
    }

    /**
     * @param array<string, bool|string> $options
     */
    private function execute(Command $command, array $options, int $verbosity): CommandTester
    {
        $tester = new CommandTester($command);
        $tester->execute($options, ['capture_stderr_separately' => true, 'verbosity' => $verbosity, 'decorated' => true]);

        return $tester;
    }
}
