<?php

declare(strict_types = 1);

namespace TemplateProvider\EMailTemplatesImportExport\Test\Shop;

use PHPUnit\Framework\Attributes\Before;
use PHPUnit\Framework\TestCase;

abstract class ShopTestCase extends TestCase
{
    protected const array IMAGES = ['email/ie/logo.png', 'email/ie/header.jpg', 'email/ie/single.gif', 'email/ie/none.webp'];

    protected Shop $source;

    protected Shop $target;

    #[Before]
    final protected function openShops(): void
    {
        $this->source = new Shop('/magento/source');
        $this->target = new Shop('/magento/target');
        $this->source->reset();
        $this->target->reset();
    }

    /**
     * @return list<array<mixed>>
     */
    final protected function fillSource(): array
    {
        $templates = json_decode((string) file_get_contents(__DIR__ . '/_files/templates.json'), true, flags: JSON_THROW_ON_ERROR);
        $templates = array_values(array_filter(\is_array($templates) ? $templates : [], is_array(...)));

        foreach (self::IMAGES as $image) {
            $this->source->write('pub/media/' . $image, 'content of ' . $image);
        }

        return $this->source->fill($templates);
    }

    /**
     * Exports from the source shop and hands the archive to the target shop.
     */
    final protected function transfer(): string
    {
        $outcome = $this->source->export();
        self::assertSame(0, $outcome->exitCode, $outcome->all());
        self::assertSame('', $outcome->errorOutput);
        $archives = $this->source->archives();
        self::assertCount(1, $archives);
        $this->target->addArchive('transfer.zip', $archives[0]);

        return 'transfer.zip';
    }

    final protected function import(string $fileName, string ...$arguments): Outcome
    {
        $outcome = $this->target->import($fileName, ...$arguments);
        self::assertSame(0, $outcome->exitCode, $outcome->all());

        return $outcome;
    }

    /**
     * @param array<string, mixed> $fields
     *
     * @return array<string, mixed>
     */
    final protected function template(string $name, string $text = 'new', array $fields = []): array
    {
        return $fields + [
            'template_code' => $name,
            'template_text' => $text,
            'template_styles' => null,
            'template_type' => 2,
            'template_subject' => 'Subject',
            'template_sender_name' => null,
            'template_sender_email' => null,
            'added_at' => '2025-01-01 00:00:00',
            'modified_at' => '2025-01-01 00:00:00',
            'orig_template_code' => null,
            'orig_template_variables' => null,
            'is_legacy' => 0,
        ];
    }

    /**
     * @param list<array<mixed>> $templates
     *
     * @return list<array<mixed>>
     */
    final protected function withoutIds(array $templates): array
    {
        return array_map(static function (array $template): array {
            unset($template['template_id']);

            return $template;
        }, $templates);
    }

    /**
     * @return array<string, string> the texts of the email templates in the target shop by their names
     */
    final protected function textsOfTarget(): array
    {
        $texts = [];

        foreach ($this->target->dump() as $template) {
            self::assertIsString($template['template_code']);
            self::assertIsString($template['template_text']);
            $texts[$template['template_code']] = $template['template_text'];
        }

        return $texts;
    }

    /**
     * @param array<mixed> $template
     */
    final protected function id(array $template): int
    {
        self::assertIsNumeric($template['template_id']);

        return (int) $template['template_id'];
    }
}
