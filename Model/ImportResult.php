<?php

declare(strict_types = 1);

namespace TemplateProvider\EMailTemplatesImportExport\Model;

readonly class ImportResult
{
    /**
     * @param list<PlannedEntry> $entries
     * @param list<string> $media paths of the imported files below pub/media
     * @param list<string> $warnings
     */
    public function __construct(
        public array $entries,
        public array $media,
        public array $warnings,
    ) {
    }

    /**
     * Email templates and media files that are new or replaced.
     */
    public function count(): int
    {
        return \count(array_filter($this->entries, static fn (PlannedEntry $entry): bool => $entry->isSaved()))
            + \count($this->media);
    }
}
