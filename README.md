# Email Templates Import Export for Magento 2

Exports all email templates of a Magento 2 shop (Marketing > Email Templates), with the images they use, into a ZIP archive,
and imports it into another shop. Everything happens on the command line; there is no page in the backend.

| Module | Magento Open Source / Adobe Commerce | PHP |
|---|---|---|
| 3.x | 2.4.7 to 2.4.9 | 8.3 to 8.5 |
| 1.x | up to 2.4.7 | 7.4, 8.1 to 8.3 |

Tested with Magento Open Source.

## Installation

```bash
composer require template-provider/email-templates-import-export
bin/magento module:enable TemplateProvider_EMailTemplatesImportExport
bin/magento setup:upgrade
```

## Export

```bash
bin/magento tp:export:email-templates
```

The command writes an archive like `var/export/emailtemplates_20260131_120000.zip` and prints its path.

## Import

Copy the archive into `var/export` of the other shop.

```bash
# only show what would happen
bin/magento tp:import:email-templates update update emailtemplates_20260131_120000.zip --dry-run

bin/magento tp:import:email-templates update update emailtemplates_20260131_120000.zip
```

| Argument | Values | Meaning |
|---|---|---|
| 1. `mode` | `update`, `skip` | replace or keep email templates that exist already |
| 2. `media-mode` | `update`, `skip`, `none` | replace or keep files that exist already, or do not import any |
| 3. `file-name` | | the archive, relative to `var/export` |
| `--dry-run` | | change nothing, only show what would happen |
| `-v` | | list every email template and file |

The exit code is 0 after success, 1 if the import failed or an argument is missing, and 2 for a wrong mode. Warnings and
errors go to the standard error output; `-q` hides everything but errors. A warning does not change the exit code, also not
if a file was left out.

### What exactly happens

- **All or nothing.** If something cannot be saved, no email template is imported, and media files are as they were before.
- **A dry run really saves everything in the database and takes it back**, so it also fails if Magento would refuse an email
  template. It uses up some IDs, but writes no media files. It cannot know whether the disk is full or not writable, and what
  other modules do after email templates are saved for good. Modules that call other systems already while an email template
  is saved do so in a dry run as well.
- **An email template exists already** if there is one with the same name. It gets the content of the archive and keeps its
  ID, so Magento goes on using it for the same mails. The database compares the names, just like in the
  backend: upper and lower case, spaces at the end and usually accents and umlauts make no difference, so "Tür" and "tur"
  are the same.
- **Media files** are those the text refers to with `{{media url=…}}`. Only images, videos, audio, PDF, office documents, text
  and ZIP files are exported and imported, never scripts, and nothing from private directories like `customer` and
  `downloadable`. The rest is left out with a warning. Another module can add types and private directories in its `di.xml`,
  see `MediaPath` in [etc/di.xml](etc/di.xml). An export stops if it may not read one of the files.
- **An archive is refused** if a value does not fit into the database, or if the type of an email template is neither text
  nor HTML, because Magento could not send it.
- An archive may contain up to 64 MiB of email templates and 2 GiB of media files, also adjustable in `di.xml`
  (`ArchiveReader`).

### Limits

- **Which mail uses which template is not exported.** Select new templates by hand, for example in Stores > Configuration >
  Sales > Sales Emails. Header and footer are selected in Content > Design > Configuration.
- An email template that was renamed in one shop is a new one for the other shop.
- Widgets that refer to a page, block, product or category by ID may show something else in another shop. The import warns
  about it.
- Files that are not referred to with `{{media url=…}}`, for example the logo from the configuration or images with their full
  address, are not part of the archive.
- Newsletter templates are not exported.
- The export reads media files from the local disk, not from a remote storage.

### Security

Whoever creates an archive decides what your customers get in their mails, and the directives in a template can read data of
the shop. Import only archives you trust, and use `--dry-run` first. What an archive can never do is write outside
`pub/media` or put a file there that the server runs. SVG images are allowed, though, and can contain JavaScript, which runs
when somebody opens the address of the image in a browser. If you do not need them, replace the item `svg` of
`allowedExtensions` in the `di.xml` of another module, for example with `png`.

Only the owner and the group of the file can read an archive.

## Upgrade

Archives of versions 1.0 to 1.2 can be imported. The names of the commands, their arguments and modes stay the same. This is
different:

- Magento 2.4.7 and PHP 8.3 are the minimum.
- **Email templates are recognised by their name, no longer by their ID.** Before, an import into another shop replaced
  whatever template had the same ID there. If you rename a template, the next import creates a new one.
- Commands return the exit code 0 after success. Before, they always failed at the end, even if they had done their work.
- Unknown modes are refused. Before, they meant `update`.
- An import with an error changes nothing. Before, everything up to the error was imported.
- An archive that contains two email templates for the same one in the shop is refused.
- Archives can only be read by the owner and the group of the file.
- Media files are only imported if an imported template refers to them, only of the types above, and not
  into private directories.
- The messages of the commands are different, except for "A total of … item(s) have been imported/updated."
- All PHP classes are new. `Api\ContentInterface` is gone. In your own code use:

  ```php
  // TemplateProvider\EMailTemplatesImportExport\Model\Importer, with ImportMode from the same namespace
  $importer->import($absolutePath, ImportMode::Update, ImportMode::Update, dryRun: false);
  ```

## Development

[AGENTS.md](AGENTS.md) describes the structure, the rules and the tests. Please report security problems as described in
[SECURITY.md](SECURITY.md).

## License

[OSL-3.0](LICENSE.txt) and [AFL-3.0](LICENSE_AFL.txt). The module is based on
[MSP_CmsImportExport](https://github.com/magespecialist/m2-MSP_CmsImportExport) by MageSpecialist, see [NOTICE](NOTICE).
