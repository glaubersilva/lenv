<?php
// End-to-end checks of the Laravel PHP environment, used by tests/e2e.php. The options and the
// rules between them come from environment.php.

// How the app draws its screens, from the laravel-install options of the run: a --ui choice, or
// `kit` when a starter kit (with its login screens) is installed.
$screens = function (E2eContext $ctx): string {
    $args = $ctx->installerArgs ?? '--react --phpunit --npm --no-boost';
    if (preg_match('/--ui=(\S+)/', $args, $m) && !in_array($m[1], ['inertia-react', 'inertia-vue', 'inertia-svelte', 'livewire'], true)) {
        return $m[1];
    }

    return 'kit';
};

return [
    // Questions left at their default instead of multiplied: Xdebug is checked once per
    // webserver by the xdebug step.
    // The Vite port is one per machine; the cases run one at a time on the default. Node has a
    // single option for a new app (the others are legacy, for existing apps).
    'fixed' => ['xdebug', 'vite-port', 'node'],

    'smoke' => [
        ['php' => '8.3', 'database' => 'postgres:16', 'db-tool' => 'adminer', 'webserver' => 'apache', 'redis' => 'no', 'reverb' => 'no'],
        ['php' => '8.3', 'database' => 'postgres:16', 'db-tool' => 'pgadmin', 'webserver' => 'apache', 'redis' => 'no', 'reverb' => 'no'],
        ['php' => '8.3', 'database' => 'mysql:8.0', 'db-tool' => 'phpmyadmin', 'webserver' => 'nginx', 'redis' => 'no', 'reverb' => 'no'],
    ],

    'expected_files' => fn (E2eContext $ctx) => ['.lando.yml', '.lando/laravel-install.sh', '.lando/php.ini', '.lando/README.md'],

    // The app's choices belong to the Laravel installer; tests/e2e.php --installer-args="..." changes them.
    'install' => fn (E2eContext $ctx) => e2e_lando($ctx, 'laravel-install ' . ($ctx->installerArgs ?? '--react --phpunit --npm --no-boost'), 1800),

    'check_site' => function (E2eContext $ctx) use ($screens): void {
        $url = 'https://' . $ctx->host();
        e2e_wait(120, function () use ($url) {
            $home = http_request($url . '/');
            if ($home['status'] !== 200) {
                throw new E2eFailure("{$url}/ returned {$home['status']} {$home['error']}");
            }
            return true;
        }, "{$url}/ to answer 200 over valid HTTPS");

        // A route other than the home page: the webserver hands it to Laravel (nginx rewrites).
        $health = http_request($url . '/up');
        if ($health['status'] !== 200) {
            throw new E2eFailure("{$url}/up returned {$health['status']}");
        }

        // The starter kits bring the login screens.
        if ($screens($ctx) === 'kit') {
            $location = http_request($url . '/dashboard', ['follow' => true])['url'];
            if (!str_ends_with($location, '/login')) {
                throw new E2eFailure("{$url}/dashboard did not redirect to the login (ended at {$location})");
            }
            $login = http_request($url . '/login');
            if ($login['status'] !== 200) {
                throw new E2eFailure("{$url}/login returned {$login['status']}");
            }
        }

        // Copied into public/ by laravel-install.
        e2e_check_diagnostic_pages($ctx);

        e2e_lando($ctx, 'artisan test', 600);
    },

    'send_email' => function (E2eContext $ctx, string $subject): void {
        $php = sprintf(
            "Illuminate\\Support\\Facades\\Mail::raw('Sent by tests/e2e.php', function (\$m) { \$m->to('e2e@example.com')->subject('%s'); });",
            $subject
        );
        e2e_lando($ctx, 'artisan tinker --execute=' . escapeshellarg($php), 180);
    },

    // With Redis, a value cached by the app shows up in Redis and a queued job runs. The Vite dev
    // server is reached from the host, and the page points at it.
    'extra_steps' => [
        // php-react: the example page mounts React, which reads the API with the session.
        // spa: the API answers another origin, the token login works, and the frontend builds.
        // With Chrome on the machine, the screen is also rendered as a browser would.
        'screens' => function (E2eContext $ctx) use ($screens): ?bool {
            $url = 'https://' . $ctx->host();

            if ($screens($ctx) === 'php-react') {
                $page = http_request($url . '/example');
                if ($page['status'] !== 200 || !str_contains($page['body'], 'id="lenv-example"') || !preg_match('#/build/assets/example-[^"]+\.js#', $page['body'])) {
                    throw new E2eFailure("{$url}/example is not the React page with its built bundle (status {$page['status']})");
                }
                $api = json_decode(http_request($url . '/api/example', ['headers' => ['Accept: application/json']])['body'], true);
                if (($api['message'] ?? '') !== 'Hello from the Laravel API') {
                    throw new E2eFailure("{$url}/api/example did not answer the example JSON");
                }
                $dom = browser_dom($url . '/example');
                if ($dom !== null && !str_contains($dom, 'data-testid="message">Hello from the Laravel API')) {
                    throw new E2eFailure("Chrome does not show the API message on {$url}/example:\n" . substr($dom, 0, 500));
                }

                // The second door: API keys limited by abilities, on the same API.
                $private = fn (?string $key) => http_request($url . '/api/example/private', [
                    'headers' => array_merge(['Accept: application/json'], $key ? ["Authorization: Bearer {$key}"] : []),
                ]);
                $newKey = fn (string $ability) => trim((string) array_slice(explode("\n", trim(e2e_lando($ctx, 'artisan example:api-key test@example.com --ability=' . $ability, 180))), -1)[0]);

                $allowed = $private($newKey('example:read'));
                $json    = json_decode($allowed['body'], true);
                if ($allowed['status'] !== 200 || ($json['via'] ?? '') !== 'api key') {
                    throw new E2eFailure("an API key with example:read got {$allowed['status']} on /api/example/private: " . substr($allowed['body'], 0, 200));
                }
                $refused = $private($newKey('releases:read'))['status'];
                if ($refused !== 403) {
                    throw new E2eFailure("an API key without example:read got {$refused}, not 403");
                }
                $anonymous = $private(null)['status'];
                if ($anonymous !== 401) {
                    throw new E2eFailure("/api/example/private without a session or a key answered {$anonymous}, not 401");
                }

                // The session door, through the app's own test of both doors.
                $doors = preg_replace('/\e\[[0-9;]*m/', '', e2e_lando($ctx, 'artisan test --filter=ExampleApiTest', 300));
                if (!preg_match('/\b4 passed\b/', $doors)) {
                    throw new E2eFailure("tests/Feature/ExampleApiTest.php did not pass its 4 tests:\n" . e2e_tail($doors));
                }

                return null;
            }

            if ($screens($ctx) === 'spa') {
                $example = http_request($url . '/api/example', ['headers' => ['Accept: application/json', 'Origin: http://localhost:5173']]);
                if (($example['headers']['access-control-allow-origin'] ?? '') === '') {
                    throw new E2eFailure("{$url}/api/example has no CORS header for http://localhost:5173");
                }

                $login = json_decode(http_request($url . '/api/login', [
                    'headers' => ['Accept: application/json', 'Content-Type: application/json'],
                    'post'    => json_encode(['email' => 'test@example.com', 'password' => 'password']),
                ])['body'], true);
                $token = $login['token'] ?? '';
                if ($token === '') {
                    throw new E2eFailure("POST {$url}/api/login gave no token for the test user");
                }
                $user = json_decode(http_request($url . '/api/user', ['headers' => ['Accept: application/json', "Authorization: Bearer {$token}"]])['body'], true);
                if (($user['email'] ?? '') !== 'test@example.com') {
                    throw new E2eFailure("GET {$url}/api/user with the token did not answer the test user");
                }
                $anonymous = http_request($url . '/api/user', ['headers' => ['Accept: application/json']]);
                if ($anonymous['status'] !== 401) {
                    throw new E2eFailure("GET {$url}/api/user without a token answered {$anonymous['status']}, not 401");
                }
                if (!is_file($ctx->dir . '/frontend/dist/index.html')) {
                    throw new E2eFailure('frontend/dist/index.html is missing: the React app did not build');
                }

                return null;
            }

            return false;
        },
        'redis' => function (E2eContext $ctx): ?bool {
            if (($ctx->case['redis'] ?? 'no') !== 'yes') {
                return false;
            }
            e2e_lando($ctx, 'artisan tinker --execute=' . escapeshellarg("Illuminate\\Support\\Facades\\Cache::put('lenv-e2e-key', 'cached', 600);"), 180);
            // Laravel keeps the cache in Redis database 1 (REDIS_CACHE_DB); scan the first two.
            // lando ssh runs the command on this service without a shell, and parses quotes itself:
            // wrap it in sh -c, with double quotes inside.
            $keys = e2e_lando($ctx, 'ssh -s cache -c "sh -c \'redis-cli -n 0 --scan --pattern \\"*lenv-e2e-key*\\"; redis-cli -n 1 --scan --pattern \\"*lenv-e2e-key*\\"\'"', 120);
            if (!str_contains($keys, 'lenv-e2e-key')) {
                throw new E2eFailure("the cached value is not in Redis:\n{$keys}");
            }

            // A queued job with a visible effect: cache:clear, queued on Redis, run by one worker
            // pass, empties the cache.
            e2e_lando($ctx, 'artisan tinker --execute=' . escapeshellarg("Illuminate\\Support\\Facades\\Artisan::queue('cache:clear');"), 180);
            e2e_lando($ctx, 'artisan queue:work --once --stop-when-empty', 180);
            $left = e2e_lando($ctx, 'artisan tinker --execute=' . escapeshellarg("var_export(Illuminate\\Support\\Facades\\Cache::has('lenv-e2e-key'));"), 180);
            if (!str_contains($left, 'false')) {
                throw new E2eFailure("the queued job did not run (the cache still has the key):\n{$left}");
            }

            return null;
        },
        'vite' => function (E2eContext $ctx) use ($screens): void {
            // spa: the dev server is the frontend's, and the React app reads the API from it.
            if ($screens($ctx) === 'spa') {
                $vite = e2e_background($ctx, 'lando npm run dev', $ctx->dir . '/frontend');
                try {
                    e2e_wait(120, fn () => str_contains(http_request('http://localhost:5173/')['body'], 'id="root"'), 'the frontend on http://localhost:5173');
                    $dom = browser_dom('http://localhost:5173/');
                    if ($dom !== null && !str_contains($dom, 'data-testid="message">Hello from the Laravel API')) {
                        throw new E2eFailure("Chrome does not show the API message on http://localhost:5173/:\n" . substr($dom, 0, 500));
                    }
                } finally {
                    e2e_exec($ctx, 'lando ssh -s appserver -c ' . escapeshellarg('pkill -f vite; true'), $ctx->dir, 120);
                    e2e_stop_background($vite);
                }
                return;
            }

            $vite = e2e_background($ctx, 'lando npm run dev', $ctx->dir);
            try {
                e2e_wait(120, fn () => http_request('http://localhost:5173/@vite/client')['status'] === 200, 'Vite on http://localhost:5173');
                $page = http_request('https://' . $ctx->host() . ($screens($ctx) === 'php-react' ? '/example' : '/'));
                if (!str_contains($page['body'], 'localhost:5173')) {
                    throw new E2eFailure('the page does not load its scripts from the Vite dev server');
                }
            } finally {
                e2e_exec($ctx, 'lando ssh -s appserver -c ' . escapeshellarg('pkill -f vite; rm -f /app/public/hot; true'), $ctx->dir, 120);
                e2e_stop_background($vite);
            }
        },
        // With Reverb: `lando reverb` starts the server, and a WebSocket handshake through the
        // Lando proxy (wss://reverb.<name>.lndo.site) gets Reverb's connection_established.
        'reverb' => function (E2eContext $ctx): ?bool {
            if (($ctx->case['reverb'] ?? 'no') !== 'yes') {
                return false;
            }
            preg_match('/^REVERB_APP_KEY=(.+)$/m', (string) file_get_contents($ctx->dir . '/.env'), $m);
            $key = trim($m[1] ?? '', "\"' ");
            if ($key === '') {
                throw new E2eFailure('REVERB_APP_KEY is not in .env: laravel-install did not install broadcasting');
            }

            $reverb = e2e_background($ctx, 'lando reverb', $ctx->dir);
            try {
                $host = $ctx->host('reverb');
                e2e_wait(90, fn () => str_contains(websocket_hello($host, "/app/{$key}?protocol=7&client=js&version=8.4.0&flash=false"), 'connection_established'), "Reverb to answer a WebSocket on wss://{$host}");
            } finally {
                e2e_exec($ctx, 'lando ssh -s appserver -c ' . escapeshellarg('pkill -f reverb:start; true'), $ctx->dir, 120);
                e2e_stop_background($reverb);
            }

            return null;
        },
    ],

    'db_tool' => fn (E2eContext $ctx, ?string $tool = null) => [
        'tool'        => $tool ?? $ctx->case['db-tool'],
        'database'    => 'laravel',
        'expect'      => 'migrations',
        'server_name' => $ctx->name,
    ] + (str_starts_with($ctx->case['database'], 'postgres')
        // The Lando Postgres accepts any password; Adminer's Password plugin takes "lenv".
        ? ['driver' => 'pgsql', 'user' => 'postgres', 'password' => 'lenv']
        : ['driver' => 'server', 'user' => 'laravel', 'password' => 'laravel']),

    'status_lines' => fn (E2eContext $ctx) => [
        'Type:        Laravel PHP',
        'PHP:         ' . $ctx->case['php'],
        'Database:    ' . $ctx->case['database'],
        'DB tool:     ' . $ctx->case['db-tool'],
        'Webserver:   ' . $ctx->case['webserver'],
    ],

    // Switch to the next database tool the database offers.
    'update_change' => function (E2eContext $ctx): array {
        $options = db_tool_options($ctx->case['database']);
        $next    = $options[(array_search($ctx->case['db-tool'], $options, true) + 1) % count($options)];

        return [
            'args'    => ["--db-tool={$next}"],
            'status'  => 'DB tool:     ' . $next,
            'db_tool' => ($ctx->spec['db_tool'])($ctx, $next),
        ];
    },
];
