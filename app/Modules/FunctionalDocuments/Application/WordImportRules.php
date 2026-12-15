<?php

namespace App\Modules\FunctionalDocuments\Application;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class WordImportRules
{
    public function templates(int $userId): array
    {
        return DB::table('word_import_rules')->where('user_id', $userId)->distinct()->orderBy('template')->pluck('template')->all();
    }

    public function forTemplate(int $userId, string $template): array
    {
        if ($template === '') {
            return [];
        }

        return DB::table('word_import_rules')->where('user_id', $userId)->where('template', Str::lower($template))
            ->pluck('group_key', 'context_hash')->all();
    }

    public function remember(int $userId, string $template, string $context, string $group): void
    {
        DB::table('word_import_rules')->upsert([[
            'user_id' => $userId, 'template' => Str::lower($template), 'context_hash' => $context,
            'group_key' => $group, 'created_at' => now(), 'updated_at' => now(),
        ]], ['user_id', 'template', 'context_hash'], ['group_key', 'updated_at']);
    }
}
