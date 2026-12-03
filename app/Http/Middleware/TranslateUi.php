<?php

namespace App\Http\Middleware;

use App\Support\UiTranslator;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** In Kiswahili or Chinese mode, translates the HTML of the page on the way out. Files, PDFs and JSON are left alone. */
class TranslateUi
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);
        $locale = app()->getLocale();

        // Chinese covers the public site, the customer area and the admin console for now.
        // Finance, HR and Digital Marketing still need their own Chinese dictionary, so in
        // Chinese mode those screens stay in English instead of turning half-translated.
        if ($locale === 'zh' && $this->isModulePage($request)) {
            return $response;
        }

        if (! in_array($locale, ['sw', 'zh'], true)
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

    /** Finance, HR and Digital Marketing screens have separate dictionaries. */
    private function isModulePage(Request $request): bool
    {
        $path = trim($request->path(), '/');

        return str_starts_with($path, 'admin/finance')
            || $path === 'hr' || str_starts_with($path, 'hr/')
            || $path === 'digital' || str_starts_with($path, 'digital/');
    }
}
