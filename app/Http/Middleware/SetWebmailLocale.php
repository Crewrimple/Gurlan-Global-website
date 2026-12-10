<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\App;
use Symfony\Component\HttpFoundation\Response;

/**
 * The webmail UI is available in ru / en / uz; the choice is remembered in the session.
 */
class SetWebmailLocale
{
    public const LOCALES = ['ru', 'en', 'uz'];

    /**
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $requested = (string) $request->query('lang', '');

        if (in_array($requested, self::LOCALES, true)) {
            $request->session()->put('webmail.locale', $requested);
        }

        $locale = (string) $request->session()->get('webmail.locale', 'ru');

        App::setLocale(in_array($locale, self::LOCALES, true) ? $locale : 'ru');

        return $next($request);
    }
}
