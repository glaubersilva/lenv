<?php
// Webserver-specific details of the WordPress templates that the end-to-end tests caught.

test('webservers: with nginx the site hostname is routed to appserver_nginx, the container that serves HTTP', function () {
    $cwd = scratch_dir();
    run_lenv(['new', '--name=ngx', '--webserver=nginx', '--yes'], $cwd);
    $lando = file_get_contents($cwd . '/ngx.lndo.site/.lando.yml');

    assert_contains("proxy:\n  appserver_nginx:\n    - ngx.lndo.site\n", $lando);
});

test('webservers: switching from nginx back to apache routes the hostname to appserver again', function () {
    $cwd = scratch_dir();
    run_lenv(['new', '--name=sw', '--webserver=nginx', '--yes'], $cwd);
    run_lenv(['update', 'sw.lndo.site', '--webserver=apache', '--yes'], $cwd);
    $lando = file_get_contents($cwd . '/sw.lndo.site/.lando.yml');

    assert_contains("proxy:\n  appserver:\n    - sw.lndo.site\n", $lando);
});

test('webservers: the FrankenPHP image has a MySQL client that works with MySQL 8 and Lando\'s self-signed TLS', function () {
    $cwd = scratch_dir();
    run_lenv(['new', '--name=fk', '--webserver=frankenphp', '--yes'], $cwd);
    $dockerfile = file_get_contents($cwd . '/fk.lndo.site/docker/frankenphp/Dockerfile');

    // ensure-db-creds.sh runs `mysql`; the connector brings caching_sha2_password.
    assert_contains('mariadb-client', $dockerfile);
    assert_contains('mariadb-connector-c', $dockerfile);
    assert_contains('skip-ssl', $dockerfile);
});

test('webservers: FrankenPHP needs PHP 8.2 or newer, the oldest FrankenPHP image there is', function () {
    // dunglas/frankenphp:1-php8.1-alpine and 1-php8.0-alpine do not exist; lando start failed.
    $result = run_lenv(['new', '--name=fk', '--webserver=frankenphp', '--php=8.1', '--yes'], scratch_dir());

    assert_same(1, $result['exit']);
    assert_contains('FrankenPHP requires PHP 8.2 or newer. Choose from: 8.3, 8.2', $result['output']);
});

test('webservers: the wp-config HTTPS script runs on PHP 7.4 (no PHP 8 functions) and is idempotent', function () {
    $script = file_get_contents(LENV_ROOT . '/environments/wordpress/templates/.lando/install-wp-config-https.php');
    foreach (['str_contains(', 'str_starts_with(', 'str_ends_with(', 'match (', '?->'] as $php8) {
        assert_not_contains($php8, $script, "PHP 8 only: {$php8}");
    }

    $dir = scratch_dir();
    file_put_contents($dir . '/wp-config.php', "<?php\ndefine('DB_NAME', 'wordpress');\n");
    $run = fn () => shell_exec(PHP_BINARY . ' -r ' . escapeshellarg(str_replace(["<?php", "'/app/wp-config.php'"], ['', var_export($dir . '/wp-config.php', true)], $script)) . ' 2>&1');
    $run();
    $run();
    $config = file_get_contents($dir . '/wp-config.php');

    // The snippet names the header twice; run twice, it must still be there once.
    assert_same(2, substr_count($config, 'HTTP_X_FORWARDED_PROTO'), "the snippet should be added once:\n{$config}");
});
