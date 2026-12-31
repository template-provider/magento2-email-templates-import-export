<?php

declare(strict_types = 1);

namespace TemplateProvider\EMailTemplatesImportExport\Test\Shop;

use PHPUnit\Framework\Attributes\CoversNothing;

/**
 * From one shop into another.
 *
 * @internal
 */
#[CoversNothing]
final class RoundTripTest extends ShopTestCase
{
    public function test_an_empty_shop_gets_exactly_the_templates_of_the_other(): void
    {
        $expected = $this->fillSource();
        $archive = $this->transfer();
        $outcome = $this->import($archive);

        self::assertCount(3, $expected);
        self::assertSame($this->withoutIds($expected), $this->withoutIds($this->target->dump()));
        self::assertStringContainsString('A total of 7 item(s) have been imported/updated.', $outcome->output);
        self::assertSame('', $outcome->errorOutput);

        foreach (self::IMAGES as $image) {
            self::assertSame('content of ' . $image, $this->target->read('pub/media/' . $image));
        }

        self::assertSame([], glob($this->target->path('pub/media/email/ie/.*.tmp')));

        // the same once more: nothing is created twice, and the templates keep their IDs, which the configuration refers to
        $before = $this->target->dump();
        $this->import($archive);
        self::assertSame($before, $this->target->dump());
    }

    public function test_customers_get_the_imported_mail(): void
    {
        $this->fillSource();
        $this->import($this->transfer());
        $mail = $this->target->render('Bestellbestätigung – 日本語');
        self::assertIsString($mail['body']);

        self::assertSame('Danke für Ihre Bestellung, Ada', $mail['subject']);
        self::assertStringContainsString('Grüße, Ada! \backslash\ &quot;Zitat&quot;', $mail['body']);
        self::assertStringContainsString('<img src="http://localhost:8080/media/email/ie/logo.png">', $mail['body']);
        self::assertStringContainsString('Thank you, Ada', $mail['body']);
    }

    public function test_archives_of_version_1_2_0_can_be_imported(): void
    {
        $content = $this->fillSource();
        $this->target->addArchive('old.zip', __DIR__ . '/_files/emailtemplates-1.2.0.zip');
        $outcome = $this->import('old.zip', 'update', 'update');

        self::assertSame($this->withoutIds($content), $this->withoutIds($this->target->dump()));
        self::assertSame("image logo.png\n", $this->target->read('pub/media/email/ie/logo.png'));
        // that version only found images in double quotes, and none if there were several in one line
        self::assertSame(3, substr_count($outcome->errorOutput, 'neither in the archive nor in this shop'));
    }
}
