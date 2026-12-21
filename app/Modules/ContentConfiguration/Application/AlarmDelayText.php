<?php

namespace App\Modules\ContentConfiguration\Application;

use Illuminate\Support\Facades\DB;

final class AlarmDelayText
{
    public const string TOKEN = '{delay}';

    public const string DEFAULT_TEMPLATE = 'activada despues de {delay} s.';

    public const string CONDITION_TOKEN = '{condition}';

    public const string DEFAULT_CONDITION_TEMPLATE = 'Condicionado por {condition}.';

    private const string SETTING = 'rubrics.alarm_delay_text';

    private const string CONDITION_SETTING = 'rubrics.timer_condition_text';

    private ?string $template = null;

    private ?string $conditionTemplate = null;

    public function template(): string
    {
        return $this->template ??= DB::table('application_settings')->where('name', self::SETTING)->value('value')
            ?? self::DEFAULT_TEMPLATE;
    }

    public function save(string $template): void
    {
        DB::table('application_settings')->upsert(
            ['name' => self::SETTING, 'value' => $template],
            ['name'],
            ['value'],
        );

        $this->template = $template;
    }

    public function conditionTemplate(): string
    {
        return $this->conditionTemplate ??= DB::table('application_settings')->where('name', self::CONDITION_SETTING)->value('value')
            ?? self::DEFAULT_CONDITION_TEMPLATE;
    }

    public function saveCondition(string $template): void
    {
        DB::table('application_settings')->upsert(
            ['name' => self::CONDITION_SETTING, 'value' => $template],
            ['name'],
            ['value'],
        );

        $this->conditionTemplate = $template;
    }

    /** @return array{string, ?float, ?string} */
    public function splitSuffix(string $text): array
    {
        [$text, $condition] = $this->extractSuffix($text, $this->conditionTemplate(), self::CONDITION_TOKEN, '.+?');
        [$text, $delay] = $this->extractSuffix($text, $this->template(), self::TOKEN, '\d+(?:[.,]\d+)?', $condition !== null);

        return [$text, $delay === null ? null : (float) str_replace(',', '.', $delay), $condition];
    }

    /** @return array{string, ?string} */
    private function extractSuffix(string $text, string $template, string $token, string $value, bool $allowPeriod = false): array
    {
        if (trim(str_replace($token, '', $template)) === '') {
            return [$text, null];
        }

        $pattern = str_replace(preg_quote($token, '~'), '('.$value.')', preg_quote($template, '~'));
        $end = $allowPeriod && ! str_ends_with($template, '.') ? '\.?' : '';
        if (! preg_match('~(?:^|,\s*|\s+)'.$pattern.$end.'$~ui', $text, $matches, PREG_OFFSET_CAPTURE)) {
            return [$text, null];
        }

        return [rtrim(substr($text, 0, $matches[0][1])), trim($matches[1][0])];
    }

    public function suffix(int|float|string|null $delay, ?string $condition = null): string
    {
        $suffix = filled($delay) ? ', '.str_replace(self::TOKEN, (string) $delay, $this->template()) : '';
        if (filled($condition)) {
            $suffix = rtrim($suffix);
            $separator = $suffix === '' || in_array(substr($suffix, -1), ['.', '!', '?'], true) ? ' ' : '. ';
            $suffix .= $separator.str_replace(self::CONDITION_TOKEN, $condition, $this->conditionTemplate());
        }

        return $suffix;
    }
}
