<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('document_section_types', 'position')) {
            Schema::table('document_section_types', function (Blueprint $table): void {
                $table->unsignedBigInteger('position')->nullable();
            });
        }

        DB::table('document_section_types')->whereNull('position')->update(['position' => DB::raw('id')]);
    }

    public function down(): void
    {
        Schema::table('document_section_types', function (Blueprint $table): void {
            $table->dropColumn('position');
        });
    }
};
