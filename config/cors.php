<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Cross-Origin Resource Sharing (CORS)
    |--------------------------------------------------------------------------
    |
    | Laravel's own default lets every origin in ("*"). This API has no
    | authentication, so with that default any web page open in a browser on
    | the same machine could read the data and change assignments through
    | http://localhost:8000.
    |
    | The task has no front end, so no origin is allowed unless it is listed.
    | curl, Postman and server-to-server calls are not affected: CORS is a rule
    | browsers apply to pages from another origin, not a rule for HTTP clients.
    |
    | A front end on its own origin is let in through the environment, with
    | several origins separated by commas:
    |
    |     CORS_ALLOWED_ORIGINS=https://app.example.com
    |
    | CORS decides who may read an answer. It does not stop a request that the
    | browser sends without asking first, such as a form post. Requests that
    | change something are checked against this same list on the server, in
    | App\Http\Middleware\RefuseCrossOriginWrites.
    |
    */

    'paths' => ['api/*'],

    'allowed_methods' => ['*'],

    'allowed_origins' => array_values(array_filter(array_map(
        trim(...),
        explode(',', (string) env('CORS_ALLOWED_ORIGINS', '')),
    ))),

    'allowed_origins_patterns' => [],

    'allowed_headers' => ['*'],

    'exposed_headers' => [],

    'max_age' => 0,

    'supports_credentials' => false,

];
