<?php

declare(strict_types = 1);

namespace TemplateProvider\EMailTemplatesImportExport\Test\Unit\Model;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use TemplateProvider\EMailTemplatesImportExport\Model\Action;
use TemplateProvider\EMailTemplatesImportExport\Model\Archive\ArchiveFormat;
use TemplateProvider\EMailTemplatesImportExport\Model\Archive\ArchiveReader;
use TemplateProvider\EMailTemplatesImportExport\Model\Archive\OpenArchive;
use TemplateProvider\EMailTemplatesImportExport\Model\Entry;
use TemplateProvider\EMailTemplatesImportExport\Model\Importer;
use TemplateProvider\EMailTemplatesImportExport\Model\ImportExportException;
use TemplateProvider\EMailTemplatesImportExport\Model\ImportMode;
use TemplateProvider\EMailTemplatesImportExport\Model\ImportResult;
use TemplateProvider\EMailTemplatesImportExport\Model\Magento\MediaStorage;
use TemplateProvider\EMailTemplatesImportExport\Model\Magento\TemplateStorage;
use TemplateProvider\EMailTemplatesImportExport\Model\MediaPath;
use TemplateProvider\EMailTemplatesImportExport\Model\MediaReferences;
use TemplateProvider\EMailTemplatesImportExport\Model\PlannedEntry;
use TemplateProvider\EMailTemplatesImportExport\Model\Planner;

/**
 * The archive contains old.png, which this shop has already, and new.png, but not here.png, which this shop has.
 *
 * @internal
 */
#[CoversClass(Importer::class)]
#[CoversClass(ImportResult::class)]
#[CoversClass(PlannedEntry::class)]
final class ImporterTest extends TestCase
{
    private const string CONTENT = '{{media url="/old.png"}}{{media url="new.png"}}{{media url="here.png"}}'
        . '{{media url="gone.png"}}{{media url="../x.png"}}';

    /** @var list<string> what has been written, in this order */
    private array $written = [];

    private bool $isClosed = false;

    public function test_saves_content_and_media(): void
    {
        $result = $this->import($this->entries());

        self::assertSame(['create one', 'update two', 'old.png from /old.png', 'new.png from new.png', 'keep'], $this->written);
        self::assertSame(['old.png', 'new.png'], $result->media);
        self::assertSame(4, $result->count());
        self::assertCount(3, $result->entries);
        self::assertSame([
            'Email template "one": gone.png is neither in the archive nor in this shop.',
            'Email template "one": ../x.png is not a media file that may be imported.',
            'file stays',
            'warning of one',
        ], $result->warnings);
        self::assertTrue($this->isClosed);
    }

    public function test_keeps_existing_media(): void
    {
        $result = $this->import($this->entries(), ImportMode::Skip);

        self::assertSame(['new.png'], $result->media);
        self::assertCount(4, $result->warnings);
    }

    public function test_leaves_media_alone(): void
    {
        $result = $this->import($this->entries(), ImportMode::None);

        self::assertSame(['create one', 'update two', 'keep'], $this->written);
        self::assertSame([], $result->media);
        self::assertSame(['file stays', 'warning of one'], $result->warnings);
    }

    public function test_a_dry_run_reports_the_same_but_writes_nothing(): void
    {
        $expected = $this->import($this->entries());
        $this->written = [];
        $result = $this->import($this->entries(), dryRun: true);

        self::assertSame(var_export($expected->entries, true), var_export($result->entries, true));
        self::assertSame($expected->media, $result->media);
        self::assertSame(array_values(array_diff($expected->warnings, ['file stays'])), $result->warnings);
        self::assertSame(['try create one', 'try update two'], $this->written);
    }

    public function test_a_dry_run_fails_like_the_import(): void
    {
        $this->expectExceptionObject(new ImportExportException('Magento refuses.'));

        $this->import($this->entries(), dryRun: true, failure: 'Magento refuses.');
    }

    /**
     * @param list<string> $failed
     */
    #[TestWith([[], 'Magento refuses.'])]
    #[TestWith([['a.png', 'b.png'], 'Magento refuses. These media files could not be restored: a.png, b.png.'])]
    public function test_restores_media_after_a_failure(array $failed, string $message): void
    {
        try {
            $this->import($this->entries(), failure: 'Magento refuses.', notRestored: $failed);
            self::fail('The failure was not noticed.');
        } catch (ImportExportException $exception) {
            self::assertSame($message, $exception->getMessage());
        }

        self::assertSame(['create one', 'update two', 'old.png from /old.png', 'new.png from new.png', 'undo'], $this->written);
    }

    public function test_writes_nothing_if_a_media_file_is_damaged(): void
    {
        try {
            $this->import($this->entries(), isDamaged: true);
            self::fail('The damage was not noticed.');
        } catch (ImportExportException $exception) {
            self::assertSame('damaged: /old.png new.png', $exception->getMessage());
        }

        self::assertSame([], $this->written);
        self::assertTrue($this->isClosed);
    }

    /**
     * @param list<PlannedEntry> $entries
     * @param list<string> $notRestored
     */
    private function import(
        array $entries,
        ImportMode $mediaMode = ImportMode::Update,
        bool $dryRun = false,
        bool $isDamaged = false,
        string $failure = '',
        array $notRestored = [],
    ): ImportResult {
        $archive = self::createStub(OpenArchive::class);
        $archive->method('content')->willReturn('json');
        $archive->method('hasMedia')->willReturnCallback(
            static fn (string $reference): bool => \in_array($reference, ['/old.png', 'new.png', '../x.png'], true),
        );
        $archive->method('mediaStream')->willReturnArgument(0);
        $archive->method('close')->willReturnCallback(function (): void {
            $this->isClosed = true;
        });
        $archive->method('checkMedia')->willReturnCallback(static function (array $references) use ($isDamaged): void {
            if ($isDamaged) {
                throw new ImportExportException('damaged: ' . implode(' ', array_filter($references, is_string(...))));
            }
        });
        $reader = self::createStub(ArchiveReader::class);
        $reader->method('open')->willReturnMap([['/path/a.zip', $archive]]);
        $decoded = array_map(static fn (PlannedEntry $planned): Entry => $planned->entry, $entries);
        $format = self::createStub(ArchiveFormat::class);
        $format->method('decode')->willReturnMap([['json', $decoded]]);
        $planner = self::createStub(Planner::class);
        $planner->method('plan')->willReturnMap([[$decoded, ImportMode::Skip, $entries]]);

        $importer = new Importer(
            $reader,
            $format,
            $planner,
            $this->templateStorage($failure),
            new MediaReferences(),
            new MediaPath(['png' => 'png'], []),
            $this->mediaStorage($notRestored),
        );

        return $importer->import('/path/a.zip', ImportMode::Skip, $mediaMode, $dryRun);
    }

    private function templateStorage(string $failure): TemplateStorage
    {
        $storage = self::createStub(TemplateStorage::class);
        $storage->method('save')->willReturnCallback(
            function (array $entries, callable $beforeCommit) use ($failure): void {
                $this->record('', $entries);
                $beforeCommit();
                $this->failWith($failure);
            },
        );
        $storage->method('tryOut')->willReturnCallback(function (array $entries) use ($failure): void {
            $this->record('try ', $entries);
            $this->failWith($failure);
        });

        return $storage;
    }

    /**
     * @param array<mixed> $entries
     */
    private function record(string $prefix, array $entries): void
    {
        foreach ($entries as $entry) {
            self::assertInstanceOf(PlannedEntry::class, $entry);
            $this->written[] = $prefix . $entry->action->value . ' ' . $entry->entry->code;
        }
    }

    private function failWith(string $message): void
    {
        if ('' !== $message) {
            throw new ImportExportException($message);
        }
    }

    /**
     * @param list<string> $notRestored
     */
    private function mediaStorage(array $notRestored): MediaStorage
    {
        $storage = self::createStub(MediaStorage::class);
        $storage->method('exists')->willReturnCallback(
            static fn (string $path): bool => \in_array($path, ['old.png', 'here.png'], true),
        );
        $storage->method('write')->willReturnCallback(function (string $path, string $source): void {
            $this->written[] = $path . ' from ' . $source;
        });
        $storage->method('keep')->willReturnCallback(function (): array {
            $this->written[] = 'keep';

            return ['file stays'];
        });
        $storage->method('undo')->willReturnCallback(function () use ($notRestored): array {
            $this->written[] = 'undo';

            return $notRestored;
        });

        return $storage;
    }

    /**
     * @return list<PlannedEntry>
     */
    private function entries(): array
    {
        return [
            $this->planned('one', Action::Create, self::CONTENT, ['warning of one']),
            $this->planned('two', Action::Update, '{{media url="new.png"}}', []),
            $this->planned('three', Action::Skip, '{{media url="missing.png"}}', []),
        ];
    }

    /**
     * @param list<string> $warnings
     */
    private function planned(string $code, Action $action, string $content, array $warnings): PlannedEntry
    {
        $entry = new Entry($code, ['template_text' => $content]);

        return new PlannedEntry($entry, $action, null, $warnings);
    }
}
