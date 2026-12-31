<?php

declare(strict_types = 1);

namespace TemplateProvider\EMailTemplatesImportExport\Test\Unit\Model\Archive;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use TemplateProvider\EMailTemplatesImportExport\Model\Archive\ArchiveFormat;
use TemplateProvider\EMailTemplatesImportExport\Model\Entry;
use TemplateProvider\EMailTemplatesImportExport\Model\ImportExportException;
use TemplateProvider\EMailTemplatesImportExport\Model\MediaReferences;

/**
 * @internal
 */
#[CoversClass(ArchiveFormat::class)]
#[CoversClass(Entry::class)]
final class ArchiveFormatTest extends TestCase
{
    private const array FIELDS = [
        'template_code' => 'Grüße',
        'template_text' => '{{media url="a.png"}}',
        'template_styles' => 'p {}',
        'template_type' => 2,
        'template_subject' => 'Hello',
        'template_sender_name' => 'Ada',
        'template_sender_email' => 'ada@example.com',
        'added_at' => '2024-02-29 12:00:00',
        'modified_at' => '2025-02-28 12:00:00',
        'orig_template_code' => 'sales_email_order_template',
        'orig_template_variables' => '{"var name":"Name"}',
        'is_legacy' => '0',
    ];

    public function test_an_archive_contains_what_was_put_into_it(): void
    {
        $other = [...self::FIELDS, 'template_code' => 'B', 'template_text' => '{{media url="a.png"}}{{media url="b.png"}}', 'is_legacy' => null];
        $entries = [new Entry('Grüße', self::FIELDS), new Entry('B', $other)];
        $json = $this->format()->encode($entries);

        self::assertSame(var_export($entries, true), var_export($this->format()->decode($json), true));
        self::assertSame([
            'eMailTemplates' => [
                ['emailtemplate' => self::FIELDS, 'media' => ['a.png']],
                ['emailtemplate' => $other, 'media' => ['a.png', 'b.png']],
            ],
            'media' => ['a.png', 'b.png'],
        ], json_decode($json, true));
    }

    public function test_the_structure_before_version_3(): void
    {
        $json = json_encode([
            'eMailTemplates' => ['7' => ['emailtemplate' => ['id' => '7'] + self::FIELDS, 'media' => []]],
            'media' => [],
        ], JSON_THROW_ON_ERROR);

        self::assertSame(var_export([new Entry('Grüße', self::FIELDS)], true), var_export($this->format()->decode($json), true));
    }

    public function test_only_known_fields_are_read(): void
    {
        $entries = $this->format()->decode('{"eMailTemplates":[{"emailtemplate":'
            . '{"template_code":5,"template_text":"","template_type":1,"template_subject":"","template_id":7,"other":["x"]}}]}');

        self::assertCount(1, $entries);
        self::assertSame('5', $entries[0]->code);
        self::assertSame(array_keys(self::FIELDS), array_keys($entries[0]->fields));
        self::assertSame(['template_code' => 5, 'template_text' => '', 'template_type' => 1, 'template_subject' => ''], array_filter(
            $entries[0]->fields,
            static fn (mixed $value): bool => null !== $value,
        ));
    }

    public function test_an_entry_without_text(): void
    {
        self::assertSame('', (new Entry('A', []))->content());
        self::assertSame('5', (new Entry('A', ['template_text' => 5]))->content());
        self::assertSame('Email template "A"', (new Entry('A', []))->name());
    }

    #[TestWith([1])]
    #[TestWith([2])]
    #[TestWith(['1'])]
    #[TestWith(['2'])]
    public function test_the_types_that_magento_can_send(int|string $type): void
    {
        self::assertSame($type, $this->format()->decode($this->withType($type))[0]->fields['template_type']);
    }

    #[TestWith([null])]
    #[TestWith([0])]
    #[TestWith([3])]
    #[TestWith(['7'])]
    #[TestWith(['html'])]
    #[TestWith([''])]
    public function test_other_types_are_refused(null|int|string $type): void
    {
        $this->expectExceptionObject(new ImportExportException(
            'Email template "7" in emailtemplates.json has an invalid value for "template_type".',
        ));

        $this->format()->decode($this->withType($type));
    }

    #[DataProvider('invalidContents')]
    public function test_invalid_content_is_refused(string $json, string $message): void
    {
        $this->expectExceptionObject(new ImportExportException($message));

        $this->format()->decode($json);
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function invalidContents(): iterable
    {
        $incomplete = 'Email template "7" in emailtemplates.json has no name, no subject or no text.';

        yield 'no JSON' => ['{', 'emailtemplates.json is not valid JSON: Syntax error'];

        yield 'no object' => ['"eMailTemplates"', 'emailtemplates.json contains no email templates.'];

        yield 'other JSON' => ['{"pages":[]}', 'emailtemplates.json contains no email templates.'];

        yield 'no list' => ['{"eMailTemplates":"x"}', 'emailtemplates.json contains no email templates.'];

        yield 'no template' => ['{"eMailTemplates":{"7":1}}', $incomplete];

        yield 'no fields' => ['{"eMailTemplates":{"7":{"emailtemplate":1}}}', $incomplete];

        yield 'no name' => ['{"eMailTemplates":{"7":{"emailtemplate":{"template_text":"x","template_subject":"x"}}}}', $incomplete];

        yield 'empty name' => [
            '{"eMailTemplates":{"7":{"emailtemplate":{"template_code":false,"template_text":"x","template_subject":"x"}}}}', $incomplete,
        ];

        yield 'no text' => ['{"eMailTemplates":{"7":{"emailtemplate":{"template_code":"x","template_subject":"x"}}}}', $incomplete];

        yield 'no subject' => ['{"eMailTemplates":{"7":{"emailtemplate":{"template_code":"x","template_text":"x"}}}}', $incomplete];

        yield 'nested value' => [
            '{"eMailTemplates":{"7":{"emailtemplate":{"template_code":"x","template_text":["y"]}}}}',
            'Email template "7" in emailtemplates.json has an invalid value for "template_text".',
        ];
    }

    private function withType(null|int|string $type): string
    {
        $fields = [...self::FIELDS, 'template_type' => $type];

        return json_encode(['eMailTemplates' => [7 => ['emailtemplate' => $fields]]], JSON_THROW_ON_ERROR);
    }

    private function format(): ArchiveFormat
    {
        return new ArchiveFormat(new MediaReferences());
    }
}
