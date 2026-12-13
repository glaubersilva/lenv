<?php
// End-to-end checks of the Laravel PHP environment, used by tests/e2e.php. The options and the
// rules between them come from environment.php.

return [
    // Questions left at their default instead of multiplied: Xdebug is checked once per
    // webserver by the xdebug step.
    'fixed' => ['xdebug'],

    'smoke' => [
        ['php' => '8.3', 'database' => 'postgres:16', 'db-tool' => 'adminer', 'webserver' => 'apache'],
        ['php' => '8.3', 'database' => 'postgres:16', 'db-tool' => 'pgadmin', 'webserver' => 'apache'],
        ['php' => '8.3', 'database' => 'mysql:8.0', 'db-tool' => 'phpmyadmin', 'webserver' => 'nginx'],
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

    // The Vite dev server, reached from the host, and the page pointing at it.
    'extra_steps' => [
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
