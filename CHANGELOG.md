# Changelog

This project follows [Semantic Versioning](https://semver.org/).

## 3.0.0 - 2026-12-31

Read the [notes on the upgrade](README.md#upgrade). Archives of earlier versions can still be imported.

### Added

- Magento 2.4.7 to 2.4.9 with PHP 8.3 to 8.5.
- `--dry-run` shows what an import would do, and fails if the import would fail.
- Warnings about files that are missing or not allowed, and about references by ID.

### Changed

- Email templates are recognised by their name, no longer by their ID.
- An import is complete or changes no email template and no media file.
- Unknown modes are refused.

### Fixed

- An import into another shop replaced any email template that had the same ID there, so customers could get the wrong mail.
- A second import into another shop stopped with "Duplicate Of Template Name".
- All commands ended with an error and the exit code 1, even if they had worked.
- Images were missing in the archive if there were several in one line, or if they stood in single quotes or in quotes as
  HTML entities, like backgrounds.
- An export replaced another one made within the same second.
- Magento could not be installed while the module was present, because its commands asked for store views too early.
- Names, texts and other values that are too long for the database were cut off. They are refused now.
- Email templates of an unknown type were imported, but Magento could not send them. They are refused now.
- An export that may not read a media file names it.

### Security

- An archive could put any file into `pub/media`, also PHP scripts and `.htaccess`. Now only media files that an email
  template refers to are written. Archives are no longer extracted, their size is limited, and broken or encrypted ones are
  refused.
- An export contains only media files below `pub/media`.
- Files in private directories of `pub/media`, like uploads of customers, are neither exported nor imported.
- Other users of the server cannot read an archive.

### Removed

- PHP 8.2 and older, Magento 2.4.6 and older.
- The interface `Api\ContentInterface`.

## 1.2.0

### Added

- PHP 8.3 with Magento 2.4.7.

## 1.1.0

### Added

- PHP 8.1.

## 1.0.3

### Fixed

- The import command was missing when another module registered one under the same internal name.

## 1.0.2

### Fixed

- Import of email templates that were deleted in the shop.

## 1.0.1

### Fixed

- Images of email templates were missing in the archive.

## 1.0.0

- First release.
