<?php
// End-to-end checks of the WordPress environment, used by tests/e2e.php.

return [
    'options' => [
        'php'       => ['8.3', '8.2', '8.1', '8.0', '7.4'],
        'database'  => ['mysql:8.0', 'mysql:5.7', 'mariadb:11.4', 'mariadb:10.6'],
        // LiteSpeed is left out: it fails on Lando 3.26 (see the README).
        'webserver' => ['apache', 'nginx', 'frankenphp'],
    ],

    'valid' => fn (array $case) => !($case['webserver'] === 'frankenphp' && $case['php'] === '7.4'),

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
