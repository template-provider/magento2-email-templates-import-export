<?php

declare(strict_types = 1);

namespace TemplateProvider\EMailTemplatesImportExport\Model\Archive;

use JsonException;
use TemplateProvider\EMailTemplatesImportExport\Model\Entry;
use TemplateProvider\EMailTemplatesImportExport\Model\ImportExportException;
use TemplateProvider\EMailTemplatesImportExport\Model\MediaReferences;

/**
 * Writes and reads the file emailtemplates.json. Its structure is the same since version 1.0, but before 3.0 it also
 * contained the IDs of the templates.
 */
class ArchiveFormat
{
    /** Text and HTML; a string before version 3 */
    private const array TYPES = ['1', '2'];

    public function __construct(private readonly MediaReferences $mediaReferences)
    {
    }

    /**
     * @param list<Entry> $entries
     *
     * @throws JsonException
     */
    public function encode(array $entries): string
    {
        $templates = [];
        $allMedia = [];

        foreach ($entries as $entry) {
            $media = $this->mediaReferences->find($entry->content());
            $templates[] = ['emailtemplate' => $entry->fields, 'media' => $media];
            array_push($allMedia, ...$media);
        }

        return json_encode(
            ['eMailTemplates' => $templates, 'media' => array_values(array_unique($allMedia))],
            JSON_THROW_ON_ERROR,
        );
    }

    /**
     * @return list<Entry>
     *
     * @throws ImportExportException
     */
    public function decode(string $json): array
    {
        try {
            $data = json_decode($json, true, flags: JSON_THROW_ON_ERROR);
        } catch (JsonException $exception) {
            throw new ImportExportException(
                'emailtemplates.json is not valid JSON: ' . $exception->getMessage(),
                0,
                $exception,
            );
        }

        $templates = \is_array($data) ? $data['eMailTemplates'] ?? null : null;

        if (!\is_array($templates)) {
            throw new ImportExportException('emailtemplates.json contains no email templates.');
        }

        $entries = [];

        foreach ($templates as $key => $item) {
            $fields = \is_array($item) ? $item['emailtemplate'] ?? null : null;
            $entries[] = $this->decodeEntry(
                \sprintf('Email template "%s" in emailtemplates.json', $key),
                \is_array($fields) ? $fields : [],
            );
        }

        return $entries;
    }

    /**
     * @param array<mixed> $data
     *
     * @throws ImportExportException
     */
    private function decodeEntry(string $name, array $data): Entry
    {
        $fields = [];

        foreach (Entry::FIELDS as $field) {
            $value = $data[$field] ?? null;

            if (null !== $value && !\is_scalar($value)) {
                throw new ImportExportException(\sprintf('%s has an invalid value for "%s".', $name, $field));
            }

            $fields[$field] = $value;
        }

        if (!isset($fields['template_text'], $fields['template_subject'])
            || '' === (string) ($fields['template_code'] ?? '')
        ) {
            throw new ImportExportException($name . ' has no name, no subject or no text.');
        }

        // Magento saves other types, but cannot send such a mail
        if (!\in_array((string) $fields['template_type'], self::TYPES, true)) {
            throw new ImportExportException(\sprintf('%s has an invalid value for "template_type".', $name));
        }

        return new Entry((string) $fields['template_code'], $fields);
    }
}
