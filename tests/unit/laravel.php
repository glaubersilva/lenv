<?php
// The Laravel PHP environment.

function new_laravel(array $options = [], string $name = 'lara'): array
{
    $cwd    = scratch_dir();
    $result = run_lenv(array_merge(['new', '--type=laravel', "--name={$name}", '--yes'], $options), $cwd);
    assert_same(0, $result['exit'], $result['output']);

    return [$cwd, $cwd . "/{$name}.lndo.site", $result['output']];
}

test('laravel: lenv new asks the project type first, WordPress by default, now that there are two environments', function () {
    $result = run_lenv(['new'], scratch_dir(), "\n\n");

    assert_contains('Options: wordpress (WordPress), laravel (Laravel PHP)', $result['output']);
    assert_contains('Project type [wordpress]:', $result['output']);
});

test('laravel: the template is the tested recipe file: PHP 8.3, Apache, Postgres 16, Node for Vite', function () {
    [, $dir] = new_laravel();
    $lando   = file_get_contents($dir . '/.lando.yml');

    assert_contains("name: lara\n# lenv-type: laravel\n", $lando);
    assert_contains("recipe: laravel\n", $lando);
    assert_contains("  webroot: public\n  php: '8.3'\n  via: apache\n  database: postgres:16\n", $lando);
    assert_contains('https://deb.nodesource.com/setup_24.x', $lando);
    assert_contains("LARAVEL_SAIL: '1'", $lando);
    // The Vite port comes from a Compose file: Lando copies appserver overrides to
    // appserver_nginx, and two containers cannot both publish 5173.
    assert_contains("compose:\n  - .lando/compose.vite.yml\n", $lando);
    assert_not_contains('5173:5173', $lando);
    assert_contains("services:\n  appserver:\n    ports:\n      - '5173:5173'\n", file_get_contents($dir . '/.lando/compose.vite.yml'));
    assert_contains('PHP_IDE_CONFIG: "serverName=lara"', $lando);
    assert_contains("  laravel-install:\n    service: appserver\n", $lando);
    assert_contains("  mail:\n    type: mailpit\n", $lando);
    assert_contains("  adminer:\n    - db.lara.lndo.site:8080\n", $lando);
});

test('laravel: the install script carries the database values of the environment', function () {
    [, $dir] = new_laravel();
    // The .env lines live in laravel-env.sh, which laravel-install.sh and laravel-setup.sh share.
    $script  = file_get_contents($dir . '/.lando/laravel-install.sh') . file_get_contents($dir . '/.lando/laravel-env.sh');

    assert_contains('--database=pgsql "$@"', $script);
    // Lenv's own database, used when LANDO_INFO does not describe the database Lando runs.
    assert_contains('LENV_DB_PORT=5432', $script);
    assert_contains('LENV_DB_USERNAME=postgres', $script);
    assert_contains('LENV_DB_PASSWORD=""', $script);
    assert_contains('set_env MAIL_HOST mail', $script);
    assert_contains('set_env APP_URL "https://lara.lndo.site"', $script);
    assert_not_contains('__', $script);
});

test('laravel: the project gets the shared PHP files and the Lenv README, without WordPress files', function () {
    [, $dir] = new_laravel();

    foreach (['.lando/php.ini', '.lando/xdebug-on.sh', '.lando/xdebug-off.sh', '.lando/README.md', '.lando/docs/troubleshooting.md', '.lando/docs/xdebug.md'] as $file) {
        assert_true(is_file($dir . '/' . $file), "{$file} should exist");
    }
    foreach (['lenv-phpinfo.php', 'lenv-xdebuginfo.php', '.lando/ensure-db-creds.sh', 'README.md', 'docs'] as $file) {
        assert_true(!file_exists($dir . '/' . $file), "{$file} should not exist");
    }
});

test('laravel: the database, PHP and webserver options', function () {
    $questions = environment_questions(load_environment('laravel'));

    assert_same(['8.3', '8.4'], $questions['php']['options']);
    assert_same(['postgres:16', 'mysql:8.0', 'mariadb:11.4'], $questions['database']['options']);
    assert_same(['apache', 'nginx'], $questions['webserver']['options']);
    assert_same('8.3', $questions['php']['default']);
    assert_same('postgres:16', $questions['database']['default']);
    assert_same('apache', $questions['webserver']['default']);
});

foreach (['mysql:8.0' => 'mysql', 'mariadb:11.4' => 'mariadb'] as $database => $connection) {
    test("laravel: with {$database}, the install script uses the recipe's laravel/laravel credentials", function () use ($database, $connection) {
        [, $dir] = new_laravel(["--database={$database}"]);
        $script  = file_get_contents($dir . '/.lando/laravel-install.sh') . file_get_contents($dir . '/.lando/laravel-env.sh');

        assert_contains("--database={$connection} \"\$@\"", $script);
        assert_contains('LENV_DB_PORT=3306', $script);
        assert_contains('LENV_DB_USERNAME=laravel', $script);
        assert_contains('LENV_DB_PASSWORD="laravel"', $script);
        assert_same(['adminer', 'phpmyadmin', 'none'], db_tool_options($database));
    });
}

test('laravel: with nginx the site hostname goes to appserver_nginx', function () {
    [, $dir] = new_laravel(['--webserver=nginx']);

    assert_contains("proxy:\n  appserver_nginx:\n    - lara.lndo.site\n", file_get_contents($dir . '/.lando.yml'));
    assert_contains("  via: nginx\n", file_get_contents($dir . '/.lando.yml'));
});

test('laravel: PostgreSQL offers Adminer, pgAdmin or none', function () {
    assert_same(['adminer', 'pgadmin', 'none'], db_tool_options('postgres:16'));
});

test('laravel: pgAdmin answers on db.<name> with the database registered from .lando/pgadmin-servers.json', function () {
    [, $dir] = new_laravel(['--db-tool=pgadmin']);
    $lando   = file_get_contents($dir . '/.lando.yml');
    $servers = json_decode(file_get_contents($dir . '/.lando/pgadmin-servers.json'), true);

    assert_contains("  pgadmin:\n    - db.lara.lndo.site:80\n", $lando);
    assert_contains('./.lando/pgadmin-servers.json:/lenv/pgadmin-servers.json', $lando);
    assert_same('lara', $servers['Servers']['1']['Name']);
    assert_same('database', $servers['Servers']['1']['Host']);
});

test('laravel: options the environment does not offer are refused', function () {
    $result = run_lenv(['new', '--type=laravel', '--name=x', '--webserver=frankenphp', '--yes'], scratch_dir());

    assert_same(1, $result['exit']);
    assert_contains('Invalid webserver. Choose from: apache, nginx', $result['output']);
});

test('laravel: lenv status, update and rebuild work on a Laravel project', function () {
    [$cwd, $dir] = new_laravel();

    $status = run_lenv(['status', 'lara.lndo.site'], $cwd)['output'];
    assert_contains('Type:        Laravel PHP', $status);
    assert_contains('DB tool:     adminer', $status);

    $update = run_lenv(['update', 'lara.lndo.site', '--db-tool=pgadmin', '--yes'], $cwd);
    assert_same(0, $update['exit'], $update['output']);
    assert_contains('# lenv-db-tool: pgadmin', file_get_contents($dir . '/.lando.yml'));

    $rebuild = run_lenv(['rebuild', 'lara.lndo.site', '--yes'], $cwd);
    assert_same(0, $rebuild['exit'], $rebuild['output']);
    assert_contains('# lenv-type: laravel', file_get_contents($dir . '/.lando.yml'));
});

test('laravel: lenv update does not change the project type', function () {
    [$cwd] = new_laravel();

    $result = run_lenv(['update', 'lara.lndo.site', '--type=wordpress', '--yes'], $cwd);

    assert_same(1, $result['exit']);
    assert_contains('Unknown option: --type', $result['output']);
});

test('snapshot: lenv new --type=laravel writes the laravel snapshot', function () {
    $cwd    = scratch_dir();
    $result = run_lenv(['new', '--type=laravel', '--name=fx-laravel', '--db-tool=pgadmin', '--xdebug=debug', '--yes'], $cwd);

    assert_same(0, $result['exit'], $result['output']);
    assert_matches_snapshot('laravel', $cwd . '/fx-laravel.lndo.site');
});

test('laravel: Adminer can log in to the Lando Postgres, which accepts any password, with the password lenv', function () {
    // Adminer refuses a server that accepts any password. Its Password plugin checks "lenv"
    // itself and connects without one; other passwords (admin/admin on MySQL) work as before.
    [, $dir] = new_laravel(['--db-tool=adminer']);

    assert_contains('./.lando/adminer-password.php:/var/www/html/plugins-enabled/lenv-password.php', file_get_contents($dir . '/.lando.yml'));
    assert_contains("new Adminer\\Password(password_hash('lenv', PASSWORD_DEFAULT))", file_get_contents($dir . '/.lando/adminer-password.php'));
});

test('laravel: nothing Lenv writes in a Laravel project sends the reader to WordPress commands or files', function () {
    [, $dir] = new_laravel();

    foreach (read_tree($dir) as $path => $content) {
        foreach (['wp-install', 'wp-json', 'wp-content', 'wp-login', 'ensure-db-creds', 'ensure-dev-extensions', 'ensure-wp-rewrites', 'uopz'] as $word) {
            assert_not_contains($word, $content, "{$path} mentions {$word}");
        }
    }
});

test('laravel: the WordPress project keeps its own troubleshooting sections, next to the common guide', function () {
    $cwd = scratch_dir();
    run_lenv(['new', '--name=wpdocs', '--yes'], $cwd);
    $docs = $cwd . '/wpdocs.lndo.site/.lando/docs';

    $own = file_get_contents($docs . '/troubleshooting-wordpress.md');
    foreach (['1045 Access denied', '/wp-json/', 'ext-uopz', 'function "die" not found', 'FrankenPHP'] as $section) {
        assert_contains($section, $own);
    }
    assert_contains('WSL2 and Docker', file_get_contents($docs . '/troubleshooting.md'));
    assert_not_contains('wp-json', file_get_contents($docs . '/troubleshooting.md'));
    assert_contains('docs/troubleshooting-wordpress.md', file_get_contents($cwd . '/wpdocs.lndo.site/.lando/README.md'));
    assert_contains('uopz.exit=1', file_get_contents($cwd . '/wpdocs.lndo.site/.lando/php.ini'));
});
