<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('word_import_rubric_aliases', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('template', 100);
            $table->string('section_code', 32);
            $table->string('title_hash', 64);
            $table->foreignId('rubric_id')->constrained()->cascadeOnDelete();
            $table->timestamps();
            $table->unique(['user_id', 'template', 'section_code', 'title_hash'], 'word_import_rubric_alias_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('word_import_rubric_aliases');
    }
};
