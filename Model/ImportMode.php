<?php

declare(strict_types = 1);

namespace TemplateProvider\EMailTemplatesImportExport\Model;

/**
 * What happens to email templates and media files that exist already.
 */
enum ImportMode: string
{
    case Update = 'update';
    case Skip = 'skip';

    /**
     * Only for media files: do not import any.
     */
    case None = 'none';
}
