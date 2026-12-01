<?php

namespace App\Modules\ContentConfiguration\Domain;

enum FamilyScope: string
{
    case All = 'all';
    case Restricted = 'restricted';
}
