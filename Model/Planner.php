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
        $ids = [];

        foreach ($entries as $entry) {
            $code = mb_strtolower($entry->code);
            $id = $this->templateStorage->find($entry->code);

            // for the database, upper and lower case are the same, and also some letters like u and ü
            if (isset($codes[$code]) || (null !== $id && isset($ids[$id]))) {
                throw new ImportExportException(\sprintf('The archive contains %s more than once.', $entry->name()));
            }

            $codes[$code] = $code;

            if (null !== $id) {
                $ids[$id] = $id;
            }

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
