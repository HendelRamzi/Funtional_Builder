<?php

namespace App\Http\Middleware;

use App\Http\InterfaceLocale;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class SetInterfaceLocale
{
    public function handle(Request $request, Closure $next): Response
    {
        $locale = $request->user()?->preferredLocale()
            ?? $request->session()->get('interface_locale', InterfaceLocale::French->value);

        app()->setLocale((InterfaceLocale::tryFrom($locale) ?? InterfaceLocale::French)->value);

        return $next($request);
    }
}
