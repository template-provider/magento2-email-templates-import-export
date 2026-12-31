<?php

declare(strict_types = 1);

namespace TemplateProvider\EMailTemplatesImportExport\Model\Magento;

use Magento\Email\Model\ResourceModel\Template as TemplateResource;
use Magento\Email\Model\ResourceModel\Template\CollectionFactory;
use Magento\Email\Model\Template;
use Magento\Email\Model\TemplateFactory;
use Magento\Framework\App\ResourceConnection;
use TemplateProvider\EMailTemplatesImportExport\Model\Entry;
use TemplateProvider\EMailTemplatesImportExport\Model\ImportExportException;
use TemplateProvider\EMailTemplatesImportExport\Model\PlannedEntry;
use Throwable;

/**
 * Loads and saves email templates.
 */
class TemplateStorage
{
    /** The columns that can be too short for a value. */
    private const array TEXTS = [
        'template_code',
        'template_text',
        'template_styles',
        'template_subject',
        'template_sender_name',
        'template_sender_email',
        'orig_template_code',
        'orig_template_variables',
    ];

    public function __construct(
        private readonly TemplateFactory $templateFactory,
        private readonly TemplateResource $templateResource,
        private readonly CollectionFactory $collectionFactory,
        private readonly ResourceConnection $resourceConnection,
    ) {
    }

    /**
     * @return list<Entry>
     */
    public function all(): array
    {
        $entries = [];

        foreach ($this->collectionFactory->create()->getItems() as $template) {
            $fields = [];

            foreach (Entry::FIELDS as $field) {
                $value = $template->getData($field);
                $fields[$field] = \is_scalar($value) ? $value : null;
            }

            $entries[] = new Entry((string) $fields['template_code'], $fields);
        }

        return $entries;
    }

    /**
     * @return null|int ID of the template with this name, as the database compares names
     */
    public function find(string $code): ?int
    {
        $collection = $this->collectionFactory->create();
        $collection->addFieldToFilter('template_code', ['eq' => $code]);

        foreach ($collection->getItems() as $template) {
            $id = $template->getId();

            return is_numeric($id) ? (int) $id : null;
        }

        return null;
    }

    /**
     * Saves everything and takes it back, so that Magento and the database check all of it.
     *
     * @param list<PlannedEntry> $entries
     *
     * @throws Throwable what the import would fail with
     */
    public function tryOut(array $entries): void
    {
        $connection = $this->resourceConnection->getConnection();
        $connection->beginTransaction();

        try {
            $this->saveEntries($entries);
        } finally {
            $connection->rollBack();
        }
    }

    /**
     * Saves everything or nothing.
     *
     * @param list<PlannedEntry> $entries
     * @param callable(): void $beforeCommit
     *
     * @throws Throwable only if nothing has been saved
     */
    public function save(array $entries, callable $beforeCommit): void
    {
        $connection = $this->resourceConnection->getConnection();
        $connection->beginTransaction();

        try {
            $this->saveEntries($entries);
            $beforeCommit();
            $connection->commit();
        } catch (Throwable $exception) {
            $connection->rollBack();

            throw $exception;
        }
    }

    /**
     * @param list<PlannedEntry> $entries
     *
     * @throws ImportExportException
     */
    private function saveEntries(array $entries): void
    {
        foreach ($entries as $entry) {
            $this->saveEntry($entry);
        }
    }

    /**
     * @throws ImportExportException
     */
    private function saveEntry(PlannedEntry $planned): void
    {
        try {
            $template = $this->load($planned->id);
            $template->addData($planned->entry->fields);
            $this->templateResource->save($template);
            $this->checkSaved($planned->entry, $this->load((int) $template->getId()));
        } catch (Throwable $exception) {
            throw new ImportExportException(
                \sprintf('%s cannot be saved: %s', $planned->entry->name(), $exception->getMessage()),
                previous: $exception,
            );
        }
    }

    private function load(?int $id): Template
    {
        $template = $this->templateFactory->create();

        if (null !== $id) {
            $this->templateResource->load($template, $id);
        }

        return $template;
    }

    /**
     * Magento does not notice when the database shortens a text that is too long, or replaces characters it does not
     * know.
     *
     * @throws ImportExportException
     */
    private function checkSaved(Entry $entry, Template $saved): void
    {
        foreach (self::TEXTS as $field) {
            if ((string) ($entry->fields[$field] ?? '') !== ($saved->getData($field) ?? '')) {
                throw new ImportExportException(\sprintf('the database of this shop cannot store its %s.', $field));
            }
        }
    }
}
