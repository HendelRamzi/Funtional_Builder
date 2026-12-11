<?php

namespace App\Modules\ContentConfiguration\Application;

use Illuminate\Support\Facades\DB;

final class AlarmDelayText
{
    public const string TOKEN = '{delay}';

    public const string DEFAULT_TEMPLATE = 'activada despues de {delay} s.';

    private const string SETTING = 'rubrics.alarm_delay_text';

    private ?string $template = null;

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

    public function suffix(int|float|string|null $delay): string
    {
        return filled($delay)
            ? ', '.str_replace(self::TOKEN, (string) $delay, $this->template())
            : '';
    }
}
