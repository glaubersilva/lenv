<?php
// End-to-end checks of the WordPress environment, used by tests/e2e.php. The options and the
// rules between them come from environment.php.

return [
    // Values never combined: LiteSpeed fails on Lando 3.26 (see the README).
    'exclude' => ['webserver' => ['litespeed']],

    // Questions left at their default instead of multiplied: Xdebug is checked once per
    // webserver by the xdebug step.
    'fixed' => ['xdebug'],

    'smoke' => [
        ['php' => '8.3', 'database' => 'mysql:8.0', 'db-tool' => 'adminer', 'webserver' => 'apache', 'redis' => 'no'],
        ['php' => '8.3', 'database' => 'mariadb:11.4', 'db-tool' => 'phpmyadmin', 'webserver' => 'nginx', 'redis' => 'no'],
        ['php' => '8.3', 'database' => 'mysql:8.0', 'db-tool' => 'none', 'webserver' => 'frankenphp', 'redis' => 'no'],
        ['php' => '8.3', 'database' => 'mysql:8.0', 'db-tool' => 'adminer', 'webserver' => 'apache', 'redis' => 'yes'],
    ],

    // A project written by Lenv before Mailpit and the database tool choice (tests/fixtures/apache):
    // lenv rebuild keeps phpMyAdmin, then lenv update switches it to Adminer.
    'migrations' => [
        ['migrate-from' => 'apache', 'expect-db-tool' => 'phpmyadmin', 'update-to' => 'adminer'],
    ],

    // What the older Lenv wrote in the project root: lenv rebuild must leave it untouched.
    'migration_kept_files' => ['README.md', 'docs/environment.md', 'docs/troubleshooting.md', 'docs/xdebug.md'],

    'expected_files' => fn (E2eContext $ctx) => array_merge(
        ['.lando.yml', '.lando/php.ini', '.lando/xdebug-on.sh', '.lando/README.md', '.lando/docs/troubleshooting.md', 'lenv-phpinfo.php'],
        $ctx->case['webserver'] === 'frankenphp' ? ['docker/frankenphp/Dockerfile'] : []
    ),

    'install' => fn (E2eContext $ctx) => e2e_lando($ctx, 'wp-install', 900),

    'check_site' => function (E2eContext $ctx): void {
        $url = 'https://' . $ctx->host();
        // FrankenPHP answers 404 for a few seconds after start.
        e2e_wait(120, function () use ($url) {
            $home = http_request($url . '/');
            if ($home['status'] !== 200) {
                throw new E2eFailure("{$url}/ returned {$home['status']} {$home['error']}");
            }
            return true;
        }, "{$url}/ to answer 200 over valid HTTPS");

        $login = http_request($url . '/wp-login.php');
        if ($login['status'] !== 200 || !str_contains($login['body'], 'user_login')) {
            throw new E2eFailure("{$url}/wp-login.php returned {$login['status']} without the login form");
        }

        // The HTTPS snippet of wp-config.php (.lando/install-wp-config-https.php): without it
        // WordPress sees plain HTTP behind the proxy and links its styles and scripts over http://.
        if (!str_contains($login['body'], "https://{$ctx->host()}/wp-") || str_contains($login['body'], "http://{$ctx->host()}/")) {
            throw new E2eFailure("{$url}/wp-login.php links assets over http://: the wp-config HTTPS snippet is not working");
        }

        e2e_check_diagnostic_pages($ctx);
    },

    'send_email' => function (E2eContext $ctx, string $subject): void {
        $php = sprintf('wp_mail("e2e@example.com", "%s", "Sent by tests/e2e.php");', $subject);
        e2e_lando($ctx, 'wp eval ' . escapeshellarg($php), 180);
    },

    // WordPress's own mail: the password reset email of the admin user.
    'extra_email_checks' => [
        function (E2eContext $ctx): void {
            e2e_lando($ctx, 'wp eval ' . escapeshellarg('retrieve_password("admin");'), 180);
            e2e_wait(60, fn () => e2e_mail_has($ctx, 'Password Reset'), 'the password reset email in the mail catcher');
        },
    ],

    'extra_steps' => [
        // `lando composer` runs as the app user: what it writes in the project belongs to the host
        // user, and an empty GITHUB_TOKEN does not make a download from GitHub fail with "Bad
        // credentials". FrankenPHP's appserver runs as root, so it is left out.
        'composer' => function (E2eContext $ctx): ?bool {
            if ($ctx->case['webserver'] === 'frankenphp') {
                return false;
            }
            $dir = $ctx->dir . '/composer-probe';
            mkdir($dir);
            // psr/log 1 installs on every PHP the environment offers. Versions 2 and 3 need PHP 8.
            file_put_contents($dir . '/composer.json', json_encode(['require' => ['psr/log' => '^1.1']]));
            try {
                e2e_lando($ctx, 'composer install --no-interaction --working-dir=composer-probe', 300);
                $owner = fileowner($dir . '/vendor');
                if ($owner !== getmyuid()) {
                    throw new E2eFailure('lando composer wrote vendor/ as uid ' . var_export($owner, true) . ', not as the host user (uid ' . getmyuid() . ')');
                }
            } finally {
                exec('rm -rf ' . escapeshellarg($dir));
            }

            return null;
        },
        // With Redis, `lando wp-install` has already run redis-enable: the object cache drop-in is
        // connected, and a value cached by one wp-cli process is read by the next (only a
        // persistent cache does that) and is in Redis.
        'redis' => function (E2eContext $ctx): ?bool {
            if (($ctx->case['redis'] ?? 'no') !== 'yes') {
                return false;
            }
            $status = e2e_lando($ctx, 'wp redis status', 180);
            if (!str_contains($status, 'Connected')) {
                throw new E2eFailure("the Redis object cache is not connected:\n{$status}");
            }

            e2e_lando($ctx, 'wp cache set lenv-e2e-key cached', 180);
            $value = e2e_lando($ctx, 'wp cache get lenv-e2e-key', 180);
            if (!str_contains($value, 'cached')) {
                throw new E2eFailure("a value cached by one wp-cli process is not there for the next:\n{$value}");
            }

            // lando ssh runs the command on this service without a shell, and parses quotes
            // itself: wrap it in sh -c, with double quotes inside.
            $keys = e2e_lando($ctx, 'ssh -s cache -c "sh -c \'redis-cli --scan --pattern \\"*lenv-e2e-key*\\"\'"', 120);
            if (!str_contains($keys, 'lenv-e2e-key')) {
                throw new E2eFailure("the cached value is not in Redis:\n{$keys}");
            }

            // A second `lando wp-install` rewrites wp-config.php while the drop-in is in place.
            // WordPress must still load, with Redis connected.
            e2e_lando($ctx, 'wp-install', 600);
            $status = e2e_lando($ctx, 'wp redis status', 180);
            if (!str_contains($status, 'Connected')) {
                throw new E2eFailure("after a second lando wp-install the Redis object cache is not connected:\n{$status}");
            }

            return null;
        },
    ],

    'db_tool' => fn (E2eContext $ctx, ?string $tool = null) => [
        'tool'     => $tool ?? $ctx->case['db-tool'],
        'driver'   => 'server',
        'user'     => 'admin',
        'password' => 'admin',
        'database' => 'wordpress',
        'expect'   => 'wp_options',
    ],

    'status_lines' => fn (E2eContext $ctx) => [
        'PHP:         ' . $ctx->case['php'],
        'Database:    ' . $ctx->case['database'],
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
