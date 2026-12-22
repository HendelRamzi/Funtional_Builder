<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('document_revisions', function (Blueprint $table): void {
            $table->json('purged_element_ids')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('document_revisions', function (Blueprint $table): void {
            $table->dropColumn('purged_element_ids');
        });
    }
};
