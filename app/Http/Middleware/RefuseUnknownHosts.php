<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Answers only to the host names the application is known by.
 *
 * Without it the API answers whatever the Host header says, and that is what
 * a DNS rebinding attack needs. A page on evil.example points its own name at
 * 127.0.0.1, and from then on its requests to "evil.example:8000" arrive here.
 * For the browser they are same-origin requests, so CORS (config/cors.php)
 * has no say and the page reads every answer. The browser still sends the
 * page's own name in the Host header, and that is where it is caught.
 *
 * Laravel ships TrustHosts for this, but that middleware switches itself off
 * in the "local" environment and in tests, which is where this demo runs.
 */
final class RefuseUnknownHosts
{
    /**
     * Names of "this machine". Always known: a page on another site cannot
     * make a browser send one of them as the Host of a request it reads.
     */
    private const LOOPBACK = ['localhost', '127.0.0.1', '[::1]'];

    public function handle(Request $request, Closure $next): Response
    {
        // getHost() is the Host header without the port, in lower case.
        if (! in_array($request->getHost(), $this->knownHosts(), true)) {
            return response()->json([
                'message' => 'Unknown host name. The API answers to localhost, 127.0.0.1 and the host of APP_URL.',
            ], 400);
        }

        return $next($request);
    }

    /**
     * @return list<string>
     */
    private function knownHosts(): array
    {
        $own = parse_url((string) config('app.url'), PHP_URL_HOST);

        return is_string($own) ? [...self::LOOPBACK, strtolower($own)] : self::LOOPBACK;
    }
}
