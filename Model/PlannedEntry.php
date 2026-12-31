<?php

declare(strict_types = 1);

namespace TemplateProvider\EMailTemplatesImportExport\Model;

/**
 * What an import does with one email template.
 */
readonly class PlannedEntry
{
    /**
     * @param null|int $id of the template that exists already
     * @param list<string> $warnings
     */
    public function __construct(
        public Entry $entry,
        public Action $action,
        public ?int $id,
        public array $warnings,
    ) {
    }

    public function isSaved(): bool
    {
        return Action::Skip !== $this->action;
    }
}
