<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Symfony\Component\HttpFoundation\Response;

/** Always answer in JSON, in the language of Accept-Language, else the member's own, else Hindi. */
class PrepareApiRequest
{
    public function handle(Request $request, Closure $next): Response
    {
        $header = substr((string) $request->header('Accept-Language'), 0, 2);
        $request->headers->set('Accept', 'application/json');

        $locale = in_array($header, SetLocale::SUPPORTED, true) ? $header : $request->user('sanctum')?->language;
        if (! in_array($locale, SetLocale::SUPPORTED, true)) {
            $locale = 'hi';
        }
        app()->setLocale($locale);
        Carbon::setLocale($locale);

        return $next($request);
    }
}
