<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('rubrics', 'position')) {
            Schema::table('rubrics', function (Blueprint $table): void {
                $table->unsignedBigInteger('position')->default(0);
                $table->index(['position', 'id']);
            });
        }

        // SQLite ne prend pas en charge UPDATE ... JOIN, utilisé par MySQL ci-dessous.
        if (DB::getDriverName() === 'sqlite') {
            DB::statement('
                WITH ranked AS (
                    SELECT id, ROW_NUMBER() OVER (ORDER BY label, id) AS catalogue_position
                    FROM rubrics
                )
                UPDATE rubrics
                SET position = (SELECT catalogue_position FROM ranked WHERE ranked.id = rubrics.id)
                WHERE position = 0
            ');

            return;
        }

        DB::statement('
            UPDATE rubrics
            JOIN (
                SELECT id, ROW_NUMBER() OVER (ORDER BY label, id) AS catalogue_position
                FROM rubrics
            ) AS ranked ON ranked.id = rubrics.id
            SET rubrics.position = ranked.catalogue_position
            WHERE rubrics.position = 0
        ');
    }

    public function down(): void
    {
        Schema::table('rubrics', function (Blueprint $table): void {
            $table->dropIndex(['position', 'id']);
            $table->dropColumn('position');
        });
    }
};
