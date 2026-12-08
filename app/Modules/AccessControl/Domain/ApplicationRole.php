<?php

namespace App\Modules\AccessControl\Domain;

/** Roles globaux ; les affectations documentaires portent leur perimetre. */
enum ApplicationRole: string
{
    case SuperAdmin = 'Super Admin';
    case ProjectManager = 'Chef de projet';
    case Engineer = 'Ingénieur';
}
