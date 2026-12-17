<?php

namespace App\Http\Controllers;

use App\Http\InterfaceLocale;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

final class UpdateInterfaceLocale
{
    public function __invoke(Request $request): RedirectResponse
    {
        $locale = $request->validate(['locale' => ['required', Rule::enum(InterfaceLocale::class)]])['locale'];
        $request->user()->forceFill(['preferred_locale' => $locale])->save();
        $request->session()->put('interface_locale', $locale);

        return back();
    }
}
