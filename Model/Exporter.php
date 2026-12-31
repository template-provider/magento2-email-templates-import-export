<?php

declare(strict_types = 1);

namespace TemplateProvider\EMailTemplatesImportExport\Model;

use JsonException;
use Magento\Framework\Exception\FileSystemException;
use TemplateProvider\EMailTemplatesImportExport\Model\Archive\ArchiveFormat;
use TemplateProvider\EMailTemplatesImportExport\Model\Archive\ArchiveWriter;
use TemplateProvider\EMailTemplatesImportExport\Model\Magento\ExportDirectory;
use TemplateProvider\EMailTemplatesImportExport\Model\Magento\MediaStorage;
use TemplateProvider\EMailTemplatesImportExport\Model\Magento\TemplateStorage;

class Exporter
{
    public function __construct(
        private readonly TemplateStorage $templateStorage,
        private readonly MediaReferences $mediaReferences,
        private readonly MediaPath $mediaPath,
        private readonly MediaStorage $mediaStorage,
        private readonly ArchiveFormat $archiveFormat,
        private readonly ArchiveWriter $archiveWriter,
        private readonly ExportDirectory $exportDirectory,
    ) {
    }

    /**
     * @throws FileSystemException
     * @throws ImportExportException
     * @throws JsonException
     */
    public function export(): ExportResult
    {
        $entries = $this->templateStorage->all();
        $media = [];
        $warnings = [];

        foreach ($entries as $entry) {
            foreach ($this->mediaReferences->find($entry->content()) as $reference) {
                $path = $this->mediaPath->resolve($reference);

                if (null !== $path && $this->mediaStorage->exists($path)) {
                    $media[$reference] = $this->mediaStorage->absolutePath($path);

                    continue;
                }

                $warnings[] = \sprintf(
                    null === $path ? '%s: %s is not a media file that may be exported.' : '%s: %s does not exist.',
                    $entry->name(),
                    $reference,
                );
            }
        }

        if ([] === $entries) {
            return new ExportResult(null, 0, 0, []);
        }

        $path = $this->exportDirectory->newArchive();
        $this->archiveWriter->write($path, $this->archiveFormat->encode($entries), $media);

        return new ExportResult($path, \count($entries), \count($media), $warnings);
    }
}
