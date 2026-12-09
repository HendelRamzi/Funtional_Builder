<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        DB::transaction(function (): void {
            foreach (DB::table('rubrics')->lazyById(100) as $rubric) {
                $original = json_decode($rubric->definition, true, flags: JSON_THROW_ON_ERROR);
                $definition = $original;
                foreach ($definition['groups'] as $index => $group) {
                    if (($group['label'] ?? null) === $rubric->label) {
                        $definition['groups'][$index]['label'] = null;
                    }
                }
                if ($definition !== $original) {
                    DB::table('rubrics')->where('id', $rubric->id)->update([
                        'definition' => json_encode($definition, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
                    ]);
                }
            }
        });

        Schema::table('rubrics', function (Blueprint $table): void {
            $table->dropUnique('rubrics_code_unique');
            $table->dropColumn('code');
        });
    }

    public function down(): void
    {
        Schema::table('rubrics', function (Blueprint $table): void {
            // Le rollback restaure la colonne, sans inventer les anciens codes supprimés.
            $table->string('code', 100)->nullable()->unique();
        });
    }
};
