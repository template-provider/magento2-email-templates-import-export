<?php

declare(strict_types = 1);

namespace TemplateProvider\EMailTemplatesImportExport\Test\Unit\Model;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use TemplateProvider\EMailTemplatesImportExport\Model\Entry;
use TemplateProvider\EMailTemplatesImportExport\Model\ImportExportException;
use TemplateProvider\EMailTemplatesImportExport\Model\ImportMode;
use TemplateProvider\EMailTemplatesImportExport\Model\Magento\TemplateStorage;
use TemplateProvider\EMailTemplatesImportExport\Model\PlannedEntry;
use TemplateProvider\EMailTemplatesImportExport\Model\Planner;

/**
 * This shop has the template "Order" with the ID 7.
 *
 * @internal
 */
#[CoversClass(Planner::class)]
#[CoversClass(PlannedEntry::class)]
#[CoversClass(Entry::class)]
final class PlannerTest extends TestCase
{
    #[TestWith([ImportMode::Update, 'update', true])]
    #[TestWith([ImportMode::Skip, 'skip', false])]
    public function test_recognises_templates_by_their_name(ImportMode $mode, string $action, bool $isSaved): void
    {
        $planned = $this->plan([new Entry('Order', []), new Entry('Invoice', [])], $mode);

        self::assertCount(2, $planned);
        self::assertSame(
            [$action, 7, $isSaved],
            [$planned[0]->action->value, $planned[0]->id, $planned[0]->isSaved()],
        );
        self::assertSame(
            ['create', null, true],
            [$planned[1]->action->value, $planned[1]->id, $planned[1]->isSaved()],
        );
        self::assertSame('Order', $planned[0]->entry->code);
        self::assertSame([], [...$planned[0]->warnings, ...$planned[1]->warnings]);
    }

    public function test_an_archive_with_two_templates_of_the_same_name_is_refused(): void
    {
        $this->expectExceptionObject(new ImportExportException('The archive contains Email template "TÜR" more than once.'));

        $this->plan([new Entry('tür', []), new Entry('other', []), new Entry('TÜR', [])]);
    }

    #[TestWith(['Order', 'Örder'])]
    #[TestWith(['Örder', 'Order'])]
    public function test_two_templates_must_not_replace_the_same_one(string $first, string $second): void
    {
        $this->expectExceptionObject(new ImportExportException(
            \sprintf('The archive contains Email template "%s" more than once.', $second),
        ));

        $this->plan([new Entry($first, []), new Entry($second, [])]);
    }

    #[TestWith(['{{widget template="x.phtml" block_id="12"}}'])]
    #[TestWith(['{{widget page_id=&quot;3&quot;}}'])]
    #[TestWith(["{{block block_id='3'}}"])]
    #[TestWith(['{{widget block_id=\"3\"}}'])]
    #[TestWith(['{{widget id_path="product/12"}}'])]
    #[TestWith(['{{widget id_path=&quot;category/3&quot;}}'])]
    public function test_warns_about_ids_of_the_other_shop(string $content): void
    {
        $entries = [new Entry('Invoice', ['template_text' => $content]), new Entry('Order', ['template_text' => $content])];
        $planned = $this->plan($entries, ImportMode::Skip);

        self::assertSame(
            ['Email template "Invoice" refers to a page, block, product or category by ID, which may be another one in this shop.'],
            $planned[0]->warnings,
        );
        self::assertSame([], $planned[1]->warnings);
    }

    public function test_identifiers_are_the_same_everywhere(): void
    {
        $content = '{{widget block_id="footer-links"}} {{block id="7"}} my_block_id="7" block_id="7up"';

        self::assertSame([], $this->plan([new Entry('Invoice', ['template_text' => $content])])[0]->warnings);
    }

    /**
     * @param list<Entry> $entries
     *
     * @return list<PlannedEntry>
     */
    private function plan(array $entries, ImportMode $mode = ImportMode::Update): array
    {
        $storage = self::createStub(TemplateStorage::class);
        $storage->method('find')->willReturnCallback(static fn (string $code): ?int => \in_array($code, ['Order', 'Örder'], true) ? 7 : null);

        return (new Planner($storage))->plan($entries, $mode);
    }
}
