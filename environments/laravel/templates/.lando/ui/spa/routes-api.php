<?php
// Lenv spa example: the API the React app in frontend/ talks to. The login gives a Sanctum token
// (like a JWT on a WordPress REST API); the app sends it as "Authorization: Bearer <token>".
// GET /api/user, from install:api, answers with the signed-in user.
Route::get('/example', function () {
    return [
        'message' => 'Hello from the Laravel API',
        'time'    => now()->toIso8601String(),
    ];
});

// At most 5 attempts a minute per address, as the starter kits' login: an example to copy should
// not take unlimited password guesses.
Route::post('/login', function (Request $request) {
    $credentials = $request->validate([
        'email'    => ['required', 'email'],
        'password' => ['required'],
    ]);

    $user = App\Models\User::where('email', $credentials['email'])->first();
    if (! $user || ! Illuminate\Support\Facades\Hash::check($credentials['password'], $user->password)) {
        return response()->json(['message' => 'These credentials do not match our records.'], 422);
    }

    return [
        'token' => $user->createToken('frontend')->plainTextToken,
        'user'  => $user->only('id', 'name', 'email'),
    ];
})->middleware('throttle:5,1');

Route::post('/logout', function (Request $request) {
    $request->user()->currentAccessToken()->delete();

    return response()->noContent();
})->middleware('auth:sanctum');
