<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('equipments', function (Blueprint $table): void {
            $table->boolean('allows_equipment_text')->default(true)->change();
        });

        DB::table('equipments')->where('allows_equipment_text', false)->update(['allows_equipment_text' => true]);
    }

    public function down(): void
    {
        Schema::table('equipments', function (Blueprint $table): void {
            $table->boolean('allows_equipment_text')->default(false)->change();
        });
    }
};
