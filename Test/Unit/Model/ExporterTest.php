<?php

declare(strict_types = 1);

namespace TemplateProvider\EMailTemplatesImportExport\Test\Unit\Model;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use TemplateProvider\EMailTemplatesImportExport\Model\Archive\ArchiveFormat;
use TemplateProvider\EMailTemplatesImportExport\Model\Archive\ArchiveWriter;
use TemplateProvider\EMailTemplatesImportExport\Model\Entry;
use TemplateProvider\EMailTemplatesImportExport\Model\Exporter;
use TemplateProvider\EMailTemplatesImportExport\Model\ExportResult;
use TemplateProvider\EMailTemplatesImportExport\Model\Magento\ExportDirectory;
use TemplateProvider\EMailTemplatesImportExport\Model\Magento\MediaStorage;
use TemplateProvider\EMailTemplatesImportExport\Model\Magento\TemplateStorage;
use TemplateProvider\EMailTemplatesImportExport\Model\MediaPath;
use TemplateProvider\EMailTemplatesImportExport\Model\MediaReferences;

/**
 * @internal
 */
#[CoversClass(Exporter::class)]
#[CoversClass(ExportResult::class)]
final class ExporterTest extends TestCase
{
    /** @var list<array{string, string, array<mixed>}> path, content and media of the written archives */
    private array $written = [];

    public function test_writes_templates_with_their_media(): void
    {
        $entries = [
            new Entry('Order', ['template_text' => '{{media url="/a.png"}} {{media url="missing.png"}} {{media url="../b.png"}} {{media url="c.png"}}']),
            new Entry('Invoice', ['template_text' => '{{media url="c.png"}}']),
        ];
        $result = $this->export($entries);

        self::assertSame(['/export/new.zip', 2, 2], [$result->path, $result->entries, $result->media]);
        self::assertSame([
            'Email template "Order": missing.png does not exist.',
            'Email template "Order": ../b.png is not a media file that may be exported.',
        ], $result->warnings);
        self::assertSame([[
            '/export/new.zip',
            (new ArchiveFormat(new MediaReferences()))->encode($entries),
            ['/a.png' => '/media/a.png', 'c.png' => '/media/c.png'],
        ]], $this->written);
    }

    public function test_writes_no_empty_archive(): void
    {
        $result = $this->export([]);

        self::assertSame([null, 0, 0, []], [$result->path, $result->entries, $result->media, $result->warnings]);
        self::assertSame([], $this->written);
    }

    /**
     * @param list<Entry> $entries
     */
    private function export(array $entries): ExportResult
    {
        $storage = self::createStub(TemplateStorage::class);
        $storage->method('all')->willReturn($entries);
        $media = self::createStub(MediaStorage::class);
        $media->method('exists')->willReturnCallback(static fn (string $path): bool => 'missing.png' !== $path);
        $media->method('absolutePath')->willReturnCallback(static fn (string $path): string => '/media/' . $path);
        $writer = self::createStub(ArchiveWriter::class);
        $writer->method('write')->willReturnCallback(function (string $path, string $content, array $media): void {
            $this->written[] = [$path, $content, $media];
        });
        $directory = self::createStub(ExportDirectory::class);
        $directory->method('newArchive')->willReturn('/export/new.zip');

        return (new Exporter(
            $storage,
            new MediaReferences(),
            new MediaPath(['png' => 'png'], []),
            $media,
            new ArchiveFormat(new MediaReferences()),
            $writer,
            $directory,
        ))->export();
    }
}
