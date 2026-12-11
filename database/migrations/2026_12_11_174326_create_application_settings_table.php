<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('application_settings', function (Blueprint $table): void {
            $table->string('name', 120)->primary();
            $table->text('value');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('application_settings');
    }
};
