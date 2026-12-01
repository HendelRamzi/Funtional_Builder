<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('rubrics', function (Blueprint $table) {
            $table->dropUnique('rubrics_code_unique');
            $table->dropColumn('code');
        });

        // Seuls les sous-titres qui répètent exactement le titre général sont retirés.
        DB::table('rubrics')->orderBy('id')->chunkById(100, function ($rubrics): void {
            foreach ($rubrics as $rubric) {
                $definition = json_decode($rubric->definition, true, flags: JSON_THROW_ON_ERROR);
                foreach ($definition['groups'] as &$group) {
                    if (($group['label'] ?? null) === $rubric->label) {
                        $group['label'] = null;
                    }
                }
                unset($group);
                DB::table('rubrics')->where('id', $rubric->id)->update([
                    'definition' => json_encode($definition, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
                ]);
            }
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('rubrics', function (Blueprint $table) {
            // Le rollback restaure la colonne, sans inventer les anciens codes supprimés.
            $table->string('code', 100)->nullable()->unique();
        });
    }
};
