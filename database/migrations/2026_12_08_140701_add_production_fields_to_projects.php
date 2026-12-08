<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Transition documentaire : une table par migration. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('projects', function (Blueprint $table): void {
            $table->foreignId('project_manager_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->string('lifecycle', 16)->default('development');
            $table->timestamp('production_started_at')->nullable();
            $table->foreignId('production_started_by')->nullable()->constrained('users')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('projects', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('production_started_by');
            $table->dropConstrainedForeignId('project_manager_id');
            $table->dropColumn(['lifecycle', 'production_started_at']);
        });
    }
};
