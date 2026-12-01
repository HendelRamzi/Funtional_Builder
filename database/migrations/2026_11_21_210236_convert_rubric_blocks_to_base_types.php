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
        Schema::table('base_types', function (Blueprint $table) {
            // La configuration change de représentation, sans toucher aux équipements associés.
            DB::transaction(function (): void {
                DB::table('rubrics')->orderBy('id')->chunkById(100, function ($rubrics): void {
                    foreach ($rubrics as $rubric) {
                        $definition = json_decode($rubric->definition, true, flags: JSON_THROW_ON_ERROR);
                        foreach ($definition['groups'] as &$group) {
                            $formats = array_intersect($group['allowed_blocks'], ['alarms', 'parameters', 'timers']);
                            if (count($formats) > 1 || ($formats && count($group['allowed_blocks']) > 1)) {
                                throw new RuntimeException('Une configuration mixte nécessite une conversion explicite pour conserver ses formats.');
                            }
                            $group['item_format'] = $formats ? array_values($formats)[0] : ($group['item_format'] ?? 'text');
                            $group['allowed_blocks'] = array_values(array_unique(array_map(
                                fn (string $type): string => match ($type) {
                                    'alarms', 'parameters', 'timers' => 'bullet_list',
                                    'heading' => 'paragraph',
                                    default => $type,
                                }, $group['allowed_blocks'],
                            )));
                        }
                        unset($group);
                        DB::table('rubrics')->where('id', $rubric->id)->update([
                            'definition' => json_encode($definition, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
                        ]);
                    }
                });
            });
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('base_types', function (Blueprint $table) {
            // Les anciens blocs sont volontairement abandonnés ; conserver les configurations converties.
        });
    }
};
