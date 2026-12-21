<?php

namespace App\Modules\FunctionalDocuments\Application;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class WordImportRubricAliases
{
    public function templates(int $userId): array
    {
        return DB::table('word_import_rubric_aliases')->where('user_id', $userId)->where('template', '!=', '')
            ->distinct()->orderBy('template')->pluck('template')->all();
    }

    public function forTemplate(int $userId, string $template): array
    {
        return DB::table('word_import_rubric_aliases')->where('user_id', $userId)->where('template', Str::lower($template))
            ->get(['section_code', 'title_hash', 'rubric_id'])->groupBy('section_code')
            ->map(fn ($aliases): array => $aliases->pluck('rubric_id', 'title_hash')->all())->all();
    }

    /** @return array<string, string> */
    public function labels(int $userId, int $rubricId, string $section): array
    {
        return DB::table('word_import_rubric_aliases')->where('user_id', $userId)
            ->where('rubric_id', $rubricId)->where('section_code', $section)
            ->whereNotNull('title')->distinct()->orderBy('title')->pluck('title', 'title')->all();
    }

    public function restoreTitles(int $userId, string $template, array $observed): void
    {
        if ($observed === []) {
            return;
        }

        $missing = DB::table('word_import_rubric_aliases')->where('user_id', $userId)
            ->where('template', Str::lower($template))->whereNull('title')->get(['id', 'section_code', 'title_hash']);
        foreach ($missing as $alias) {
            $title = $observed[$alias->section_code][$alias->title_hash] ?? null;
            if ($title !== null) {
                DB::table('word_import_rubric_aliases')->where('id', $alias->id)->whereNull('title')
                    ->update(['title' => Str::limit(trim($title), 255, '')]);
            }
        }
    }

    public function remember(int $userId, string $template, string $section, string $title, int $rubricId): void
    {
        DB::table('word_import_rubric_aliases')->upsert([[
            'user_id' => $userId, 'template' => Str::lower($template), 'section_code' => $section,
            'title_hash' => hash('sha256', WordRubricContent::label($title)),
            'rubric_id' => $rubricId, 'title' => Str::limit(trim($title), 255, ''), 'created_at' => now(), 'updated_at' => now(),
        ]], ['user_id', 'template', 'section_code', 'title_hash'], ['rubric_id', 'title', 'updated_at']);
    }
}
