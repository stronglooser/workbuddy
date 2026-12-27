<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Seiten der App gehören nicht in den Zwischenspeicher des Browsers.
 *
 * Safari legt eine Seite beim Zurückwischen sonst aus seinem Seitenspeicher wieder
 * hin. In der installierten App auf dem iPhone reagiert sie danach nicht mehr auf
 * Antippen, und sie zeigt den Stand von vor der letzten Änderung. Mit „no-store“
 * lädt Safari die Seite beim Zurückgehen neu.
 */
class KeepPagesOutOfBrowserCache
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        // Nur Seiten und Weiterleitungen, keine Dateien (PDF, Kalender-Abo).
        $type = (string) $response->headers->get('Content-Type', 'text/html');

        if ($response->isRedirection() || str_starts_with($type, 'text/html')) {
            $response->headers->set('Cache-Control', 'no-store, private');
        }

        return $response;
    }
}
