<?php

declare(strict_types = 1);

namespace TemplateProvider\EMailTemplatesImportExport\Test\Shop;

use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;

/**
 * @internal
 */
#[CoversNothing]
final class ImportTest extends ShopTestCase
{
    /**
     * Before version 3 the ID decided, which belongs to any other template in another shop.
     */
    public function test_never_replaces_a_template_with_another_name(): void
    {
        $id = $this->id($this->target->fill([$this->template('Invoice', 'my invoice')])[0]);
        $this->target->createArchive('a.zip', [$id => $this->template('Order', 'the order')]);
        $this->import('a.zip');

        self::assertSame(['Invoice' => 'my invoice', 'Order' => 'the order'], $this->textsOfTarget());
    }

    public function test_a_template_keeps_its_id_because_the_configuration_refers_to_it(): void
    {
        $before = $this->target->fill([$this->template('Other'), $this->template('Order', 'old')]);
        // the ID in the archive is the one of the other template
        $this->target->createArchive('a.zip', [$this->id($before[0]) => $this->template('ORDER', 'replaced')]);
        $this->import('a.zip');

        self::assertSame(['Other' => 'new', 'ORDER' => 'replaced'], $this->textsOfTarget());
        self::assertSame(array_column($before, 'template_id'), array_column($this->target->dump(), 'template_id'));
    }

    public function test_existing_templates_can_be_kept(): void
    {
        $this->target->fill([$this->template('Order', 'old')]);
        $this->target->createArchive('a.zip', [
            901 => $this->template('Order', '{{media url="email/ie/a.png"}}'), 902 => $this->template('Invoice'),
        ], ['media/email/ie/a.png' => 'a']);
        $outcome = $this->import('a.zip', 'skip');

        self::assertSame(['Order' => 'old', 'Invoice' => 'new'], $this->textsOfTarget());
        self::assertStringContainsString('A total of 1 item(s)', $outcome->output);
        self::assertNull($this->target->read('pub/media/email/ie/a.png'));
    }

    /**
     * @param array<string, null|string> $expected
     */
    #[DataProvider('mediaModes')]
    public function test_media_modes(string $mode, array $expected): void
    {
        $this->target->write('pub/media/email/ie/old.png', 'old');
        $content = '{{media url="email/ie/old.png"}} {{media url="email/ie/new.png"}}';
        $this->target->createArchive('a.zip', [901 => $this->template('Order', $content)], [
            'media/email/ie/old.png' => 'replaced',
            'media/email/ie/new.png' => 'new',
        ]);
        $this->import('a.zip', 'update', $mode);

        self::assertSame($expected, [
            'old.png' => $this->target->read('pub/media/email/ie/old.png'),
            'new.png' => $this->target->read('pub/media/email/ie/new.png'),
        ]);
    }

    /**
     * @return iterable<string, array{string, array<string, null|string>}>
     */
    public static function mediaModes(): iterable
    {
        yield 'update' => ['update', ['old.png' => 'replaced', 'new.png' => 'new']];

        yield 'skip' => ['skip', ['old.png' => 'old', 'new.png' => 'new']];

        yield 'none' => ['none', ['old.png' => 'old', 'new.png' => null]];
    }

    public function test_a_dry_run_changes_nothing(): void
    {
        $before = $this->target->fill([$this->template('Order', 'old')]);
        $this->target->createArchive(
            'a.zip',
            [901 => $this->template('Order', '{{media url="email/ie/a.png"}}'), 902 => $this->template('Invoice')],
            ['media/email/ie/a.png' => 'a'],
        );
        $outcome = $this->import('a.zip', 'update', 'update', '--dry-run');

        self::assertSame(
            "update: Email template \"Order\"\ncreate: Email template \"Invoice\"\nmedia: email/ie/a.png\n"
            . "A total of 3 item(s) would be imported/updated. Nothing has been changed.\n",
            $outcome->output,
        );
        self::assertSame($before, $this->target->dump());
        self::assertNull($this->target->read('pub/media/email/ie/a.png'));
    }

    /**
     * @param list<string> $names
     */
    #[DataProvider('refusals')]
    public function test_a_dry_run_fails_like_the_import(array $names, string $text, string $message): void
    {
        $before = $this->target->fill([$this->template('Order', 'old')]);
        $templates = [900 => $this->template('Order', '{{media url="email/ie/a.png"}}')];

        foreach ($names as $number => $name) {
            $templates[901 + $number] = $this->template($name, $text);
        }

        $this->target->createArchive('a.zip', $templates, ['media/email/ie/a.png' => 'a']);
        $dryRun = $this->target->import('a.zip', 'update', 'update', '--dry-run');
        $import = $this->target->import('a.zip');

        self::assertSame(1, $dryRun->exitCode, $dryRun->all());
        self::assertStringContainsString($message, $dryRun->errorOutput);
        self::assertSame($import->all(), $dryRun->all());
        self::assertSame($import->exitCode, $dryRun->exitCode);
        self::assertSame($before, $this->target->dump());
        self::assertNull($this->target->read('pub/media/email/ie/a.png'));
    }

    /**
     * @return iterable<string, array{list<string>, string, string}>
     */
    public static function refusals(): iterable
    {
        yield 'too long' => [['Large'], str_repeat('x', 65_536), 'Email template "Large" cannot be saved'];

        // the same name for the database
        yield 'twice' => [['Tur', 'Tür'], 'new', 'Email template "Tür" cannot be saved'];
    }

    public function test_two_templates_never_replace_the_same_one(): void
    {
        foreach ([['Tur', 'Tür'], ['Tür', 'Tur']] as $names) {
            $before = $this->target->fill([$this->template('tur', 'old')]);
            $this->target->createArchive('a.zip', [901 => $this->template($names[0]), 902 => $this->template($names[1])]);
            $outcome = $this->target->import('a.zip');

            self::assertSame(1, $outcome->exitCode);
            self::assertStringContainsString('more than once', $outcome->errorOutput);
            self::assertSame($before, $this->target->dump());
        }
    }

    public function test_private_directories_stay_untouched(): void
    {
        $this->target->write('pub/media/customer/ie/passport.png', 'private');
        $this->target->createArchive('a.zip', [901 => $this->template('Order', '{{media url="customer/ie/passport.png"}}')], [
            'media/customer/ie/passport.png' => 'replaced',
        ]);
        $outcome = $this->import('a.zip');

        self::assertStringContainsString('customer/ie/passport.png is not a media file that may be imported', $outcome->errorOutput);
        self::assertSame('private', $this->target->read('pub/media/customer/ie/passport.png'));
    }

    public function test_quiet_does_not_hide_errors(): void
    {
        $outcome = $this->target->import('missing.zip', 'update', 'update', '-q');

        self::assertSame(1, $outcome->exitCode);
        self::assertSame('', $outcome->output);
        self::assertStringContainsString('missing.zip is not a readable ZIP archive', $outcome->errorOutput);
        self::assertStringContainsString('No email template has been imported.', $outcome->errorOutput);
    }

    /**
     * Magento itself cuts off what is too long, without a word.
     */
    public function test_imports_nothing_if_one_template_does_not_fit_into_the_database(): void
    {
        $largest = str_repeat('ä', 32_767);
        $this->target->createArchive('fits.zip', [901 => $this->template('Large', $largest)]);
        $this->import('fits.zip');
        self::assertSame(['Large' => $largest], $this->textsOfTarget());

        $this->target->createArchive('a.zip', [
            901 => $this->template('Order', '{{media url="email/ie/a.png"}}'), 902 => $this->template('Too large', $largest . 'ä'),
        ], ['media/email/ie/a.png' => 'a']);
        $outcome = $this->target->import('a.zip');

        self::assertSame(1, $outcome->exitCode);
        self::assertStringContainsString('Email template "Too large" cannot be saved', $outcome->errorOutput);
        self::assertStringContainsString('No email template has been imported.', $outcome->errorOutput);
        self::assertSame(['Large' => $largest], $this->textsOfTarget());
        self::assertNull($this->target->read('pub/media/email/ie/a.png'));
    }

    public function test_imports_nothing_if_a_media_file_cannot_be_written(): void
    {
        $this->target->write('pub/media/email/ie/locked/x.txt', '');
        chmod($this->target->path('pub/media/email/ie/locked'), 0o500);
        $this->target->write('pub/media/email/ie/old.png', 'old');
        $content = '{{media url="email/ie/old.png"}} {{media url="email/ie/new.png"}} {{media url="email/ie/locked/a.png"}}';
        $this->target->createArchive('a.zip', [901 => $this->template('Order', $content)], [
            'media/email/ie/old.png' => 'replaced',
            'media/email/ie/new.png' => 'new',
            'media/email/ie/locked/a.png' => 'a',
        ]);

        try {
            $outcome = $this->target->import('a.zip');
        } finally {
            chmod($this->target->path('pub/media/email/ie/locked'), 0o700);
        }

        self::assertSame(1, $outcome->exitCode);
        self::assertStringContainsString('No email template has been imported.', $outcome->errorOutput);
        self::assertSame([], $this->target->dump());
        self::assertSame('old', $this->target->read('pub/media/email/ie/old.png'));
        self::assertNull($this->target->read('pub/media/email/ie/new.png'));
        self::assertSame([], glob($this->target->path('pub/media/email/ie/.*.tmp')));
    }

    /**
     * The database cuts off what is too long, without a word.
     */
    #[TestWith(['template_code', 150])]
    #[TestWith(['template_subject', 200])]
    #[TestWith(['template_sender_name', 200])]
    #[TestWith(['template_sender_email', 200])]
    #[TestWith(['orig_template_code', 200])]
    #[TestWith(['orig_template_variables', 65_535])]
    public function test_no_column_is_cut_off(string $column, int $length): void
    {
        $value = str_repeat('x', $length);
        $this->target->createArchive('fits.zip', [901 => $this->template('Order', 'x', [$column => $value])]);
        $this->import('fits.zip');
        $before = $this->target->dump();
        self::assertSame($value, $before[0][$column]);

        $this->target->createArchive('a.zip', [901 => $this->template('Other', 'x', [$column => str_repeat('y', $length + 1)])]);
        $outcome = $this->target->import('a.zip');

        self::assertSame(1, $outcome->exitCode);
        self::assertStringContainsString('cannot store its ' . $column, $outcome->errorOutput);
        self::assertSame($before, $this->target->dump());
    }

    /**
     * Magento saves any type, but fails when it sends the mail.
     */
    #[TestWith([null])]
    #[TestWith([7])]
    public function test_a_configured_template_keeps_a_type_that_can_be_sent(?int $type): void
    {
        $before = $this->target->fill([$this->template('Order', 'old')]);
        $this->target->createArchive('a.zip', [901 => $this->template('Order', 'new', ['template_type' => $type])]);
        $outcome = $this->target->import('a.zip');

        self::assertSame(1, $outcome->exitCode);
        self::assertStringContainsString('has an invalid value for "template_type"', $outcome->errorOutput);
        self::assertSame($before, $this->target->dump());
    }

    #[TestWith(['ORDER TÜR'])]
    #[TestWith(['Order Tur'])]
    #[TestWith(['Order Tür '])]
    public function test_names_are_compared_like_the_database_does(string $name): void
    {
        $id = $this->id($this->target->fill([$this->template('Order Tür', 'old')])[0]);
        $this->target->createArchive('a.zip', [901 => $this->template($name)]);
        $this->import('a.zip');

        self::assertSame([$name => 'new'], $this->textsOfTarget());
        self::assertSame($id, $this->id($this->target->dump()[0]));
    }

    /**
     * Shops before Magento 2.3.4 do not know "is_legacy" yet.
     */
    public function test_columns_without_a_value_get_their_default(): void
    {
        $this->target->createArchive('a.zip', [901 => $this->template('Order', 'x', [
            'is_legacy' => null, 'added_at' => null, 'modified_at' => null,
        ])]);
        $this->import('a.zip');
        $template = $this->target->dump()[0];

        self::assertSame('0', $template['is_legacy']);
        self::assertStringStartsWith('20', \is_string($template['added_at']) ? $template['added_at'] : '');
    }

    public function test_a_malicious_archive_writes_only_media_files(): void
    {
        $names = [
            '../../pub/evil.php', '../evil.png', 'email/ie/evil.php', 'email/ie/evil.php.png', 'email/ie/.htaccess',
            'email/ie/.user.ini', '/../../evil.png', 'email/ie/evil.phtml',
        ];
        $content = implode(' ', array_map(static fn (string $name): string => '{{media url="' . $name . '"}}', $names));
        $files = ['../../evil.php' => 'x', '/evil.php' => 'x', 'media/email/ie/evil-unused.php' => 'x'];

        foreach ($names as $name) {
            $files['media/' . $name] = 'x';
        }

        $this->target->createArchive('a.zip', [901 => $this->template('Order', $content)], $files);
        $outcome = $this->import('a.zip');

        self::assertSame(\count($names), substr_count($outcome->errorOutput, 'is not a media file that may be imported'));
        self::assertSame(['Order' => $content], $this->textsOfTarget());
        self::assertNull($this->target->read('evil.png'));
        self::assertNull($this->target->read('pub/evil.png'));
        self::assertNull($this->target->read('pub/evil.php'));
        self::assertSame([], glob($this->target->path('pub/media/email/ie/*evil*')));
        self::assertNull($this->target->read('pub/media/email/ie/.htaccess'));
        self::assertNull($this->target->read('pub/media/email/ie/.user.ini'));
    }

    /**
     * @param list<string> $arguments
     */
    #[DataProvider('wrongCalls')]
    public function test_wrong_calls_fail_with_a_message(array $arguments, int $exitCode, string $message): void
    {
        $this->target->write('var/export/text.zip', 'this is not an archive');
        $this->target->createArchive('empty.zip', []);
        $outcome = $this->target->magento('tp:import:email-templates', ...$arguments);

        self::assertSame($exitCode, $outcome->exitCode, $outcome->all());
        self::assertStringContainsString($message, $outcome->errorOutput);
    }

    /**
     * @return iterable<string, array{list<string>, int, string}>
     */
    public static function wrongCalls(): iterable
    {
        yield 'no arguments' => [[], 1, 'Not enough arguments (missing: "mode, media-mode, file-name")'];

        yield 'unknown mode' => [['replace', 'update', 'empty.zip'], 2, 'The mode must be update or skip'];

        yield 'mode only for media' => [['none', 'update', 'empty.zip'], 2, 'The mode must be update or skip'];

        yield 'unknown media mode' => [['update', 'x', 'empty.zip'], 2, 'The media mode must be update, skip or none'];

        yield 'missing file' => [['update', 'update', 'missing.zip'], 1, 'missing.zip is not a readable ZIP archive'];

        yield 'no archive' => [['update', 'update', 'text.zip'], 1, 'text.zip is not a readable ZIP archive'];
    }
}
