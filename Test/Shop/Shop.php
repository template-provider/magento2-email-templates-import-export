<?php

declare(strict_types = 1);

namespace TemplateProvider\EMailTemplatesImportExport\Test\Shop;

use PDO;
use RuntimeException;
use Symfony\Component\Process\Process;
use ZipArchive;

/**
 * One of the two shops of dev/magento.
 */
final readonly class Shop
{
    private const string EXPORT = '/var/export/';

    public function __construct(private string $directory)
    {
    }

    public function export(): Outcome
    {
        return $this->magento('tp:export:email-templates');
    }

    public function import(
        string $fileName,
        string $mode = 'update',
        string $mediaMode = 'update',
        string ...$options,
    ): Outcome {
        return $this->magento('tp:import:email-templates', $mode, $mediaMode, $fileName, ...$options);
    }

    public function magento(string ...$arguments): Outcome
    {
        return $this->run('', 'php', 'bin/magento', ...$arguments);
    }

    /**
     * Replaces all email templates.
     *
     * @param list<array<mixed>> $templates
     *
     * @return list<array<mixed>> the columns of all email templates
     */
    public function fill(array $templates): array
    {
        return $this->content($this->helper(json_encode($templates, JSON_THROW_ON_ERROR), 'fill'));
    }

    /**
     * @return list<array<mixed>> the columns of all email templates
     */
    public function dump(): array
    {
        return $this->content($this->helper('', 'dump'));
    }

    /**
     * @return array<mixed> the subject and the body of the mail that a customer would get
     */
    public function render(string $name): array
    {
        return $this->helper('', 'render', $name);
    }

    /**
     * Deletes all email templates, and the archives and images of the tests.
     */
    public function reset(): void
    {
        $this->helper('', 'reset');

        foreach (['email/ie/*', 'email/ie/.*', 'email/ie/locked/*', 'email/ie/locked/.*', 'customer/ie/*'] as $pattern) {
            $files = glob($this->directory . '/pub/media/' . $pattern);
            array_map(unlink(...), array_filter(false === $files ? [] : $files, is_file(...)));
        }

        array_map(unlink(...), $this->archives());
    }

    /**
     * @return list<string> absolute paths
     */
    public function archives(): array
    {
        $archives = glob($this->directory . self::EXPORT . '*.zip');

        return false === $archives ? [] : $archives;
    }

    public function addArchive(string $fileName, string $source): void
    {
        $this->createDirectory(self::EXPORT);
        copy($source, $this->directory . self::EXPORT . $fileName);
    }

    /**
     * @param array<int, array<string, mixed>> $templates by the ID that archives before version 3 contain
     * @param array<string, string> $files further files by name
     */
    public function createArchive(string $fileName, array $templates, array $files = []): void
    {
        $content = ['eMailTemplates' => [], 'media' => []];

        foreach ($templates as $id => $fields) {
            $content['eMailTemplates'][$id] = ['emailtemplate' => ['id' => $id] + $fields, 'media' => []];
        }

        // before version 3 this list decided what got imported
        foreach (array_keys($files) as $name) {
            $content['media'][] = str_replace('media/', '', $name);
        }

        $this->createDirectory(self::EXPORT);
        $zip = new ZipArchive();
        $zip->open($this->directory . self::EXPORT . $fileName, ZipArchive::CREATE | ZipArchive::OVERWRITE);
        $zip->addFromString('emailtemplates.json', json_encode($content, JSON_THROW_ON_ERROR));

        foreach ($files as $name => $data) {
            $zip->addFromString($name, $data);
        }

        $zip->close();
    }

    public function write(string $path, string $content): void
    {
        $this->createDirectory(\dirname($path));
        file_put_contents($this->directory . '/' . $path, $content);
    }

    public function read(string $path): ?string
    {
        $file = $this->directory . '/' . $path;

        return is_file($file) ? (string) file_get_contents($file) : null;
    }

    public function path(string $path): string
    {
        return $this->directory . '/' . $path;
    }

    /**
     * @return string the first column of the first row
     */
    public function sql(string $statement): string
    {
        $database = new PDO('mysql:host=db;dbname=' . basename($this->directory), 'root', '');
        $result = $database->query($statement);

        return false === $result || 0 === $result->columnCount() ? '' : (string) $result->fetchColumn();
    }

    private function createDirectory(string $path): void
    {
        if (!is_dir($this->directory . '/' . $path)) {
            mkdir($this->directory . '/' . $path, 0o770, true);
        }
    }

    /**
     * @return array<mixed>
     */
    private function helper(string $input, string ...$command): array
    {
        $outcome = $this->run($input, 'php', __DIR__ . '/../../dev/shop.php', ...$command);

        if (0 !== $outcome->exitCode) {
            throw new RuntimeException($outcome->all());
        }

        $content = json_decode($outcome->output, true, flags: JSON_THROW_ON_ERROR);

        return \is_array($content) ? $content : [];
    }

    /**
     * @param array<mixed> $list
     *
     * @return list<array<mixed>>
     */
    private function content(array $list): array
    {
        return array_values(array_filter($list, is_array(...)));
    }

    private function run(string $input, string ...$command): Outcome
    {
        $process = new Process(array_values($command), $this->directory, null, $input, 600);
        $exitCode = $process->run();

        return new Outcome($exitCode, $process->getOutput(), $process->getErrorOutput());
    }
}
