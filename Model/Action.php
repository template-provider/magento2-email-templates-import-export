<?php

declare(strict_types = 1);

namespace TemplateProvider\EMailTemplatesImportExport\Model;

enum Action: string
{
    case Create = 'create';
    case Update = 'update';

    /**
     * It exists already, and existing templates must not change.
     */
    case Skip = 'skip';
}
