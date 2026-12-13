<?php
// lenv php-react example: the data of the example screen. The browser calls it with the session
// cookie (statefulApi in bootstrap/app.php); another client can call it with an API key.
Route::get('/example', function (Request $request) {
    return [
        'message' => 'Hello from the Laravel API',
        'user'    => $request->user()?->only('name', 'email'),
        'time'    => now()->toIso8601String(),
    ];
});

// lenv php-react example: one route, two doors. The screens come in with the session of the
// Laravel login; integrations, CLIs and agents come in with an API key (a Sanctum token) limited
// to some abilities. On a session request tokenCan() is always true, so what a person may do is
// up to the policies; an API key is limited by its abilities and by the policies.
// Create a key with: php artisan example:api-key <email> --ability=example:read
Route::get('/example/private', function (Request $request) {
    abort_unless($request->user()->tokenCan('example:read'), 403, 'This API key cannot read the example.');

    $token = $request->user()->currentAccessToken();

    return [
        'message'   => 'Private data from the Laravel API',
        'via'       => $token instanceof Laravel\Sanctum\TransientToken ? 'session' : 'api key',
        'abilities' => $token instanceof Laravel\Sanctum\TransientToken ? ['*'] : $token->abilities,
    ];
})->middleware('auth:sanctum');
