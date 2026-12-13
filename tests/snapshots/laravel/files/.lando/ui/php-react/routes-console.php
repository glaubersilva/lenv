<?php
// lenv php-react example: create an API key (a Sanctum token) for a user, limited to the given
// abilities. In the app, this becomes an "API keys" screen: create, show once, revoke.
Artisan::command('example:api-key {email} {--ability=*}', function (string $email) {
    $user = App\Models\User::where('email', $email)->firstOrFail();
    $abilities = $this->option('ability') ?: ['example:read'];

    $this->line($user->createToken('example', $abilities)->plainTextToken);
})->purpose('Create an API key for a user (lenv php-react example)');
