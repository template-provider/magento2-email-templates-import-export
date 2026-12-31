<?php

declare(strict_types = 1);

namespace TemplateProvider\EMailTemplatesImportExport\Test\Shop;

use PHPUnit\Framework\Attributes\CoversNothing;
use ZipArchive;

/**
 * @internal
 */
#[CoversNothing]
final class ExportTest extends ShopTestCase
{
    public function test_exports_within_the_same_second_do_not_overwrite_each_other(): void
    {
        $this->source->fill([$this->template('Order')]);

        // starting the command takes about a second, so some of these meet
        for ($i = 0; $i < 6; ++$i) {
            self::assertSame(0, $this->source->export()->exitCode);
        }

        self::assertCount(6, $this->source->archives());
    }

    public function test_only_media_files_get_into_the_archive(): void
    {
        $this->source->write('pub/media/email/ie/script.php', '<?php');
        $this->source->write('pub/media/email/ie/.htaccess', 'Deny');
        $this->source->fill([$this->template('Curious', <<<'HTML'
            {{media url="../../app/etc/env.php"}} {{media url="email/../../../app/etc/env.php"}}
            {{media url="email/ie/script.php"}} {{media url=email/ie/.htaccess}} {{media url="email/ie/missing.png"}}
            HTML)]);
        $outcome = $this->source->export();

        self::assertSame(0, $outcome->exitCode);
        self::assertSame(4, substr_count($outcome->errorOutput, 'is not a media file that may be exported'));
        self::assertStringContainsString('email/ie/missing.png does not exist', $outcome->errorOutput);
        $zip = new ZipArchive();
        $zip->open($this->source->archives()[0]);
        self::assertSame(1, $zip->numFiles);
    }

    public function test_private_files_of_customers_do_not_get_into_the_archive(): void
    {
        $this->source->write('pub/media/customer/ie/passport.png', 'private');
        $this->source->fill([$this->template('Curious', '{{media url="customer/ie/passport.png"}}')]);
        $outcome = $this->source->export();

        self::assertSame(0, $outcome->exitCode);
        self::assertStringContainsString('customer/ie/passport.png is not a media file that may be exported', $outcome->errorOutput);
        $zip = new ZipArchive();
        $zip->open($this->source->archives()[0]);
        self::assertSame(1, $zip->numFiles);
    }

    public function test_names_a_media_file_that_cannot_be_read(): void
    {
        $this->source->write('pub/media/email/ie/secret.png', 'x');
        chmod($this->source->path('pub/media/email/ie/secret.png'), 0);
        $this->source->fill([$this->template('Order', '{{media url="email/ie/secret.png"}}')]);
        $outcome = $this->source->export();

        self::assertSame(1, $outcome->exitCode);
        self::assertStringContainsString('pub/media/email/ie/secret.png cannot be read.', $outcome->errorOutput);
        self::assertStringNotContainsString('ZipArchive', $outcome->errorOutput);
        self::assertSame([], $this->source->archives());
    }

    public function test_the_archive_is_private_even_if_the_directory_is_not(): void
    {
        $this->source->fill([$this->template('Order')]);
        $this->source->write('var/export/x.txt', '');
        $directory = $this->source->path('var/export');
        $mode = (int) fileperms($directory) & 0o7777;
        chmod($directory, 0o777);

        try {
            self::assertSame(0, $this->source->export()->exitCode);
        } finally {
            chmod($directory, $mode);
        }

        self::assertSame(0, (int) fileperms($this->source->archives()[0]) & 0o117);
    }

    public function test_an_empty_shop_has_nothing_to_export(): void
    {
        $outcome = $this->source->export();

        self::assertSame(0, $outcome->exitCode);
        self::assertSame("There are no email templates to export.\n", $outcome->output);
        self::assertSame([], $this->source->archives());
    }
}
