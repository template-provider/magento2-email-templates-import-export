<?php

declare(strict_types = 1);

namespace TemplateProvider\EMailTemplatesImportExport\Model;

/**
 * An email template as it stands in an archive.
 */
readonly class Entry
{
    /**
     * The columns that belong into an archive. The ID is none of them, because it differs between shops. Everything
     * else in an archive is ignored.
     */
    public const array FIELDS = [
        'template_code',
        'template_text',
        'template_styles',
        'template_type',
        'template_subject',
        'template_sender_name',
        'template_sender_email',
        'added_at',
        'modified_at',
        'orig_template_code',
        'orig_template_variables',
        'is_legacy',
    ];

    /**
     * @param string $code what the backend calls the name of the template; it is unique in a shop
     * @param array<string, null|bool|float|int|string> $fields
     */
    public function __construct(
        public string $code,
        public array $fields,
    ) {
    }

    /**
     * For messages.
     */
    public function name(): string
    {
        return \sprintf('Email template "%s"', $this->code);
    }

    public function content(): string
    {
        return (string) ($this->fields['template_text'] ?? '');
    }
}
