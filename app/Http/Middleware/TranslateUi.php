<?php

namespace App\Http\Middleware;

use App\Support\UiTranslator;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** In Kiswahili mode, translates the HTML of module pages on the way out. Files, PDFs and JSON are left alone. */
class TranslateUi
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        if (app()->getLocale() !== 'sw'
            || $response instanceof StreamedResponse || $response instanceof BinaryFileResponse
            || $response->isRedirection()
            || ! str_contains((string) $response->headers->get('Content-Type'), 'text/html')) {
            return $response;
        }

        $html = $response->getContent();
        if (is_string($html) && $html !== '') {
            $response->setContent(UiTranslator::translateHtml($html));
        }

        return $response;
    }
}
