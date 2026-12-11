<?php

use App\Modules\AccessControl\Domain\AccessPermission;
use App\Modules\AccessControl\Domain\ApplicationRole;
use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

return new class extends Migration
{
    public function up(): void
    {
        $engineer = Role::query()->where('name', ApplicationRole::Engineer->value)->where('guard_name', 'web')->first();

        $engineer?->givePermissionTo(Permission::findOrCreate(AccessPermission::RubricsReorder->value, 'web'));
    }

    public function down(): void
    {
        // La permission existait déjà. Un droit précédemment accordé doit être conservé.
    }
};
