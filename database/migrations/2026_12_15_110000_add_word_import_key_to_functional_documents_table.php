<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('functional_documents', function (Blueprint $table): void {
            $table->uuid('word_import_key')->nullable()->unique();
        });
    }

    public function down(): void
    {
        Schema::table('functional_documents', function (Blueprint $table): void {
            $table->dropUnique(['word_import_key']);
            $table->dropColumn('word_import_key');
        });
    }
};
