<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Modules\AccessControl\Domain\ApplicationRole;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Console\Command;

/** Amorcage explicite d'un compte existant, sans nouveau compte ni mot de passe. */
class BootstrapSuperAdmin extends Command
{
    protected $signature = 'access:bootstrap-admin {email : Compte existant a promouvoir}';

    protected $description = 'Initialise les roles et attribue Super Admin au compte existant indique';

    public function handle(): int
    {
        $user = User::where('email', $this->argument('email'))->first();
        if (! $user || ! $user->is_active) {
            $this->error('Le compte doit exister et être actif.');

            return self::FAILURE;
        }
        app(RolesAndPermissionsSeeder::class)->run();
        $user->assignRole(ApplicationRole::SuperAdmin->value);
        $this->info('Rôle Super Admin attribué à '.$user->email.'.');

        return self::SUCCESS;
    }
}
