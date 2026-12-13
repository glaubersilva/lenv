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
        ['php' => '8.3', 'database' => 'mysql:8.0', 'webserver' => 'apache'],
        ['php' => '8.3', 'database' => 'mariadb:11.4', 'webserver' => 'nginx'],
        ['php' => '8.3', 'database' => 'mysql:8.0', 'webserver' => 'frankenphp'],
    ],

    'expected_files' => fn (E2eContext $ctx) => array_merge(
        ['.lando.yml', '.lando/php.ini', '.lando/xdebug-on.sh', 'README.md', 'docs/troubleshooting.md', 'lenv-phpinfo.php'],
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

    'db_tool' => fn (E2eContext $ctx) => [
        'tool'      => 'phpmyadmin',
        'subdomain' => 'phpmyadmin',
        'user'      => 'admin',
        'password'  => 'admin',
        'database'  => 'wordpress',
    ],

    'status_lines' => fn (E2eContext $ctx) => [
        'PHP:         ' . $ctx->case['php'],
        'Database:    ' . $ctx->case['database'],
        'Webserver:   ' . $ctx->case['webserver'],
    ],

    'update_change' => fn (E2eContext $ctx) => ['args' => ['--xdebug=debug'], 'status' => 'configured:  debug'],
];
