<?php

namespace App\Modules\FunctionalDocuments\Application;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class WordImportRubricAliases
{
    public function templates(int $userId): array
    {
        return DB::table('word_import_rubric_aliases')->where('user_id', $userId)->distinct()->orderBy('template')->pluck('template')->all();
    }

    public function forTemplate(int $userId, string $template): array
    {
        if ($template === '') {
            return [];
        }

        return DB::table('word_import_rubric_aliases')->where('user_id', $userId)->where('template', Str::lower($template))
            ->get(['section_code', 'title_hash', 'rubric_id'])->groupBy('section_code')
            ->map(fn ($aliases): array => $aliases->pluck('rubric_id', 'title_hash')->all())->all();
    }

    public function remember(int $userId, string $template, string $section, string $title, int $rubricId): void
    {
        DB::table('word_import_rubric_aliases')->upsert([[
            'user_id' => $userId, 'template' => Str::lower($template), 'section_code' => $section,
            'title_hash' => hash('sha256', WordRubricContent::label($title)),
            'rubric_id' => $rubricId, 'created_at' => now(), 'updated_at' => now(),
        ]], ['user_id', 'template', 'section_code', 'title_hash'], ['rubric_id', 'updated_at']);
    }
}
