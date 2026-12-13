<?php
// End-to-end checks of the Laravel PHP environment, used by tests/e2e.php. The options and the
// rules between them come from environment.php.

return [
    // Questions left at their default instead of multiplied: Xdebug is checked once per
    // webserver by the xdebug step.
    'fixed' => ['xdebug'],

    'smoke' => [
        ['php' => '8.3', 'database' => 'postgres:16', 'db-tool' => 'adminer', 'webserver' => 'apache', 'redis' => 'no', 'reverb' => 'no'],
        ['php' => '8.3', 'database' => 'postgres:16', 'db-tool' => 'pgadmin', 'webserver' => 'apache', 'redis' => 'no', 'reverb' => 'no'],
        ['php' => '8.3', 'database' => 'mysql:8.0', 'db-tool' => 'phpmyadmin', 'webserver' => 'nginx', 'redis' => 'no', 'reverb' => 'no'],
    ],

    'expected_files' => fn (E2eContext $ctx) => ['.lando.yml', '.lando/laravel-install.sh', '.lando/php.ini', '.lando/README.md'],

    // The app's choices belong to the Laravel installer; tests/e2e.php --installer-args="..." changes them.
    'install' => fn (E2eContext $ctx) => e2e_lando($ctx, 'laravel-install ' . ($ctx->installerArgs ?? '--react --phpunit --npm --no-boost'), 1800),

    'check_site' => function (E2eContext $ctx): void {
        $url = 'https://' . $ctx->host();
        e2e_wait(120, function () use ($url) {
            $home = http_request($url . '/');
            if ($home['status'] !== 200) {
                throw new E2eFailure("{$url}/ returned {$home['status']} {$home['error']}");
            }
            return true;
        }, "{$url}/ to answer 200 over valid HTTPS");

        $dashboard = http_request($url . '/dashboard');
        if ($dashboard['status'] !== 302 || !str_contains($dashboard['body'] . $dashboard['url'], 'login')) {
            // The redirect target is in the Location header; curl reports it in the body for Laravel.
            $location = http_request($url . '/dashboard', ['follow' => true])['url'];
            if (!str_ends_with($location, '/login')) {
                throw new E2eFailure("{$url}/dashboard did not redirect to the login (status {$dashboard['status']}, ended at {$location})");
            }
        }

        // A route other than the home page: the webserver hands it to Laravel (nginx rewrites).
        $login = http_request($url . '/login');
        if ($login['status'] !== 200) {
            throw new E2eFailure("{$url}/login returned {$login['status']}");
        }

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
        'vite' => function (E2eContext $ctx): void {
            $vite = e2e_background($ctx, 'lando npm run dev', $ctx->dir);
            try {
                e2e_wait(120, fn () => http_request('http://localhost:5173/@vite/client')['status'] === 200, 'Vite on http://localhost:5173');
                $page = http_request('https://' . $ctx->host() . '/');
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
