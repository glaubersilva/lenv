<?php
// Lenv php-react example: the page of the example screen. Add ->middleware('auth') once the app
// has a login (Fortify, or Socialite for GitHub).
Route::get('/example', function () {
    return view('screens.example', [
        'initial' => [
            'appName' => config('app.name'),
            'apiUrl'  => url('/api/example'),
        ],
    ]);
});
