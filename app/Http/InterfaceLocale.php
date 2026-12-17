<?php

namespace App\Http;

enum InterfaceLocale: string
{
    case French = 'fr';
    case English = 'en';
    case Spanish = 'es';
    case Catalan = 'ca';

    public function label(): string
    {
        return match ($this) {
            self::French => 'Français',
            self::English => 'English',
            self::Spanish => 'Español',
            self::Catalan => 'Català',
        };
    }

    public static function current(): self
    {
        return self::tryFrom(app()->getLocale()) ?? self::French;
    }
}
