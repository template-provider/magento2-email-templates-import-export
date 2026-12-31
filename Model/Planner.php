<?php

declare(strict_types = 1);

namespace TemplateProvider\EMailTemplatesImportExport\Model;

use TemplateProvider\EMailTemplatesImportExport\Model\Magento\TemplateStorage;

/**
 * Decides what an import does with every email template, before anything is written.
 */
class Planner
{
    /** IDs differ between shops. Magento also accepts the identifier of a block, which does not. */
    private const string ID_REFERENCE = <<<'REGEX'
        ~\b(?:block_id|page_id)=\\*(?:"|&quot;|')\d+\\*(?:"|&quot;|')
        |\bid_path=\\*(?:"|&quot;|')(?:product|category)/\d~x
        REGEX;

    public function __construct(private readonly TemplateStorage $templateStorage)
    {
    }

    /**
     * @param list<Entry> $entries
     *
     * @return list<PlannedEntry>
     *
     * @throws ImportExportException
     */
    public function plan(array $entries, ImportMode $mode): array
    {
        $planned = [];
        $codes = [];

        foreach ($entries as $entry) {
            // the database does not distinguish between upper and lower case either
            $code = mb_strtolower($entry->code);

            if (\in_array($code, $codes, true)) {
                throw new ImportExportException(\sprintf('The archive contains %s more than once.', $entry->name()));
            }

            $codes[] = $code;
            $id = $this->templateStorage->find($entry->code);
            $action = match (true) {
                null === $id => Action::Create,
                ImportMode::Skip === $mode => Action::Skip,
                default => Action::Update,
            };
            $planned[] = new PlannedEntry(
                $entry,
                $action,
                $id,
                Action::Skip === $action ? [] : $this->references($entry),
            );
        }

        return $planned;
    }

    /**
     * @return list<string>
     */
    private function references(Entry $entry): array
    {
        return 1 !== preg_match(self::ID_REFERENCE, $entry->content()) ? [] : [\sprintf(
            '%s refers to a page, block, product or category by ID, which may be another one in this shop.',
            $entry->name(),
        )];
    }
}
