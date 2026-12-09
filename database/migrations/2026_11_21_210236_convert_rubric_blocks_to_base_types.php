<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::transaction(function (): void {
            foreach (DB::table('rubrics')->lazyById(100) as $rubric) {
                $original = json_decode($rubric->definition, true, flags: JSON_THROW_ON_ERROR);
                $definition = $original;
                foreach ($definition['groups'] as $index => $group) {
                    $formats = array_intersect($group['allowed_blocks'], ['alarms', 'parameters', 'timers']);
                    if ($formats && count($group['allowed_blocks']) > 1) {
                        throw new RuntimeException('Une configuration mixte nécessite une conversion explicite pour conserver ses formats.');
                    }
                    $group['item_format'] = $formats ? reset($formats) : ($group['item_format'] ?? 'text');
                    $group['allowed_blocks'] = array_values(array_unique(array_map(
                        fn (string $type): string => match ($type) {
                            'alarms', 'parameters', 'timers' => 'bullet_list',
                            'heading' => 'paragraph',
                            default => $type,
                        },
                        $group['allowed_blocks'],
                    )));
                    $definition['groups'][$index] = $group;
                }
                if ($definition !== $original) {
                    DB::table('rubrics')->where('id', $rubric->id)->update([
                        'definition' => json_encode($definition, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
                    ]);
                }
            }
        });
    }

    public function down(): void
    {
        // Les configurations converties sont conservées.
    }
};
