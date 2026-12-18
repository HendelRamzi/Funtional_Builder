<?php

namespace App\Providers\Filament;

use Filament\AvatarProviders\Contracts\AvatarProvider;
use Filament\Facades\Filament;
use Illuminate\Database\Eloquent\Model;

final class LocalAvatarProvider implements AvatarProvider
{
    public function get(Model $record): string
    {
        $parts = preg_split('/\s+/u', trim(Filament::getNameForDefaultAvatar($record)), flags: PREG_SPLIT_NO_EMPTY) ?: [];
        $initials = e(implode('', array_map(
            fn (string $part): string => mb_strtoupper(mb_substr($part, 0, 1)),
            array_slice($parts, 0, 2),
        )));
        $svg = '<svg xmlns="http://www.w3.org/2000/svg" width="64" height="64">'
            .'<rect width="64" height="64" rx="32" fill="#19212d"/>'
            .'<text x="32" y="33" fill="white" text-anchor="middle" dominant-baseline="middle" font-family="sans-serif" font-size="24">'
            .$initials.'</text></svg>';

        return 'data:image/svg+xml;base64,'.base64_encode($svg);
    }
}
