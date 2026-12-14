<?php

namespace App\Http\Middleware;

use Closure;
use Fruitcake\Cors\CorsService;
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
    public function __construct(private readonly CorsService $cors) {}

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
            return ! $this->isOwnOrigin($origin, $request) && ! $this->mayRead($request);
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
     * An origin that may read may also write. The question goes to the very
     * service that answers CORS for Laravel (HandleCors), so both read the
     * list the same way: an exact origin, "https://*.example.com", a pattern.
     *
     * APP_URL is deliberately not consulted. It keeps its value when APP_PORT
     * moves the API, and would then vouch for whatever else runs at the old
     * address. Behind a proxy that ends TLS the request arrives as http while
     * the page's origin is https: either trust the proxy, so that the request
     * shows its public address, or list that origin in CORS_ALLOWED_ORIGINS.
     */
    private function mayRead(Request $request): bool
    {
        $this->cors->setOptions(config()->array('cors'));

        return $this->cors->isOriginAllowed($request);
    }
}
