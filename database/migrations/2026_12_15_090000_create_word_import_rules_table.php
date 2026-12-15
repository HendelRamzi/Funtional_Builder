<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('word_import_rules', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('template', 100);
            $table->string('context_hash', 64);
            $table->string('group_key', 100);
            $table->timestamps();
            $table->unique(['user_id', 'template', 'context_hash']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('word_import_rules');
    }
};
