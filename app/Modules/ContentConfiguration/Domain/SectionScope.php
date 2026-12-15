<?php

namespace App\Modules\ContentConfiguration\Domain;

enum SectionScope: string
{
    case All = 'all';
    case Restricted = 'restricted';
}
