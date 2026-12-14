<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Refuses a request that changes something when a web page from another
 * origin sent it.
 *
 * CORS (config/cors.php) cannot do this. CORS only decides whether a page may
 * READ an answer, and it is the browser that enforces it. Some requests a page
 * may send without asking first, and by the time the browser hides the answer
 * the server has already done the work:
 *
 *  - an HTML form with method="POST" and a field _method=DELETE, which Laravel
 *    routes as a DELETE;
 *  - fetch() with "Content-Type: text/plain; x=/json". For the browser that is
 *    plain text and needs no preflight. For Laravel it is JSON, because it
 *    looks for "/json" anywhere in the header.
 *
 * The API has no authentication, so nothing else stood between such a page
 * and the data behind http://localhost:8000.
 *
 * Browsers say where a request comes from (Origin, Sec-Fetch-Site), and a page
 * cannot set or remove those headers. curl, Postman and other servers send
 * neither and are let through: they can reach the API anyway, and they are not
 * what this guards against.
 *
 * A page the API serves itself is not foreign, at whatever address it was
 * opened: http://127.0.0.1:8000, or another port when APP_PORT moves it.
 */
final class RefuseCrossOriginWrites
{
    public function handle(Request $request, Closure $next): Response
    {
        // isMethodSafe() sees the method after _method was applied, which is
        // the one the router acts on.
        if (! $request->isMethodSafe() && $this->comesFromAForeignPage($request)) {
            // Not abort(): with APP_DEBUG on that would add a stack trace.
            return response()->json(['message' => 'Requests from this origin may not change anything.'], 403);
        }

        return $next($request);
    }

    private function comesFromAForeignPage(Request $request): bool
    {
        $origin = $request->headers->get('Origin');

        if ($origin !== null) {
            return ! $this->isOwnOrigin($origin, $request) && ! $this->isAllowed($origin);
        }

        // No Origin header. Browsers still label the request: "same-origin",
        // "same-site", "cross-site", or "none" for an address typed by hand.
        // A client that is not a browser sends no label at all.
        return in_array($request->headers->get('Sec-Fetch-Site'), ['cross-site', 'same-site'], true);
    }

    /**
     * The page comes from the address this very request was sent to: same
     * scheme, host and port. Comparing with the Host header is safe only
     * because RefuseUnknownHosts has already turned away every host name the
     * application does not know. Otherwise a page on evil.example, re-pointed
     * at 127.0.0.1, would pass: its Origin and its Host are both evil.example.
     */
    private function isOwnOrigin(string $origin, Request $request): bool
    {
        return $origin === $request->getSchemeAndHttpHost();
    }

    /**
     * The same list CORS uses, so that an origin that may read may also write,
     * plus the origin in APP_URL. Behind a proxy that ends TLS the request
     * arrives as http while the page's origin is https, and only APP_URL
     * knows the public address.
     */
    private function isAllowed(string $origin): bool
    {
        /** @var list<string> $allowed */
        $allowed = config('cors.allowed_origins', []);

        if (in_array('*', $allowed, true) || in_array($origin, $allowed, true) || $origin === $this->ownOrigin()) {
            return true;
        }

        /** @var list<string> $patterns */
        $patterns = config('cors.allowed_origins_patterns', []);

        foreach ($patterns as $pattern) {
            if (preg_match($pattern, $origin) === 1) {
                return true;
            }
        }

        return false;
    }

    /**
     * APP_URL without a path: "http://localhost:8000/" gives "http://localhost:8000".
     */
    private function ownOrigin(): ?string
    {
        $url = parse_url((string) config('app.url'));

        if (! isset($url['scheme'], $url['host'])) {
            return null;
        }

        return $url['scheme'].'://'.$url['host'].(isset($url['port']) ? ':'.$url['port'] : '');
    }
}
