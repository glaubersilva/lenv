<?php
// lenv php-react example: the data of the example screen. The browser calls it with the session
// cookie (statefulApi in bootstrap/app.php); another client can call it with a Sanctum token.
// Add ->middleware('auth:sanctum') once the app has a login.
Route::get('/example', function (Request $request) {
    return [
        'message' => 'Hello from the Laravel API',
        'user'    => $request->user()?->only('name', 'email'),
        'time'    => now()->toIso8601String(),
    ];
});
