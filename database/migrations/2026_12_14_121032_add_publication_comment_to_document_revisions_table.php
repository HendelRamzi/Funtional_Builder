<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('document_revisions', function (Blueprint $table): void {
            $table->text('publication_comment')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('document_revisions', function (Blueprint $table): void {
            $table->dropColumn('publication_comment');
        });
    }
};
