<?php
// The database tool becomes a choice: Adminer, phpMyAdmin, pgAdmin or none, always on db.<name>.

test('db tool: MySQL and MariaDB offer Adminer, phpMyAdmin or none', function () {
    foreach (['mysql:8.0', 'mysql:5.7', 'mariadb:11.4', 'mariadb:10.6'] as $database) {
        assert_same(['adminer', 'phpmyadmin', 'none'], db_tool_options($database), $database);
    }
});

test('db tool: phpMyAdmin is never offered for PostgreSQL', function () {
    assert_true(!in_array('phpmyadmin', db_tool_options('postgres:16'), true));
    assert_same('adminer', db_tool_options('postgres:16')[0]);
});

/**
 * The .lando.yml of a new WordPress project with these options.
 */
function new_lando(array $options): string
{
    $cwd    = scratch_dir();
    $result = run_lenv(array_merge(['new', '--name=db', '--yes'], $options), $cwd);
    assert_same(0, $result['exit'], $result['output']);

    return file_get_contents($cwd . '/db.lndo.site/.lando.yml');
}

test('db tool: a new project gets Adminer by default, on db.<name>', function () {
    $lando = new_lando([]);

    assert_contains("# lenv-db-tool: adminer\n", $lando);
    assert_contains("  adminer:\n    - db.db.lndo.site:8080\n", $lando);
    assert_contains("  adminer:\n    api: 3\n    type: lando\n", $lando);
    assert_contains('ADMINER_DEFAULT_SERVER: database', $lando);
    assert_not_contains('phpmyadmin', $lando);
});

test('db tool: phpMyAdmin, when chosen, also answers on db.<name>', function () {
    $lando = new_lando(['--db-tool=phpmyadmin']);

    assert_contains("  phpmyadmin:\n    - db.db.lndo.site:80\n", $lando);
    assert_contains("  phpmyadmin:\n    type: phpmyadmin\n    hosts:\n      - database\n", $lando);
    assert_not_contains('adminer', $lando);
});

foreach (['apache', 'frankenphp'] as $webserver) {
    test("db tool: with none, the {$webserver} .lando.yml has no database tool service nor address", function () use ($webserver) {
        $lando = new_lando(['--db-tool=none', "--webserver={$webserver}"]);

        assert_not_contains('adminer', $lando);
        assert_not_contains('phpmyadmin', $lando);
        assert_not_contains('db.db.lndo.site', $lando);
        assert_not_contains('# Database manager', $lando);
        // The mail service is still there, and the YAML sections still close properly.
        assert_contains("  mail:\n    type: mailpit\n", $lando);
        assert_true(!preg_match('/\n\n\n/', $lando), 'no triple blank line left behind');
    });
}

test('db tool: a WordPress project cannot pick pgAdmin', function () {
    $result = run_lenv(['new', '--name=pg', '--db-tool=pgadmin', '--yes'], scratch_dir());

    assert_same(1, $result['exit']);
    assert_contains('Invalid database tool. Choose from: adminer, phpmyadmin, none', $result['output']);
});

test('db tool: a .lando.yml without the saved choice keeps the phpMyAdmin it already has', function () {
    $values = read_project_values(file_get_contents(FIXTURE_DIR . '/apache/files/.lando.yml'));

    assert_same('phpmyadmin', $values['db-tool']);
});

test('db tool: lenv rebuild on an old project keeps phpMyAdmin, now on db.<name>, and says the address changes', function () {
    $cwd = scratch_dir();
    $dir = legacy_project($cwd, 'apache');

    $result = run_lenv(['rebuild', 'legacy.lndo.site', '--yes'], $cwd);

    assert_same(0, $result['exit'], $result['output']);
    $lando = file_get_contents($dir . '/.lando.yml');
    assert_contains("# lenv-db-tool: phpmyadmin\n", $lando);
    assert_contains("    type: phpmyadmin\n", $lando);
    assert_contains('http://phpmyadmin.fx-apache.lndo.site  (stops answering)', $result['output']);
    assert_contains('http://db.fx-apache.lndo.site  (new)', $result['output']);
});

test('db tool: each tool is its own Lando service, so a switch never reuses the other tool\'s home volume', function () {
    // Lando mounts a home volume per service at /var/www, where phpMyAdmin and Adminer keep
    // their code. Under one shared service name, a switch kept serving the previous tool.
    assert_contains("\n  adminer:\n", new_lando(['--db-tool=adminer']));
    assert_contains("\n  phpmyadmin:\n", new_lando(['--db-tool=phpmyadmin']));
});

test('db tool: lenv update switches phpMyAdmin to Adminer', function () {
    $cwd = scratch_dir();
    $dir = legacy_project($cwd, 'apache');

    $result = run_lenv(['update', 'legacy.lndo.site', '--db-tool=adminer', '--yes'], $cwd);

    assert_same(0, $result['exit'], $result['output']);
    assert_contains('DB tool:   phpmyadmin  →  adminer', $result['output']);
    assert_contains('adminer:', file_get_contents($dir . '/.lando.yml'));
});

test('db tool: the lenv new summary and lenv status show the tool and its address', function () {
    $cwd    = scratch_dir();
    $result = run_lenv(['new', '--name=st', '--db-tool=phpmyadmin', '--yes'], $cwd);

    assert_contains('│  DB tool:    phpmyadmin', $result['output']);
    assert_contains('│    phpMyAdmin: http://db.st.lndo.site', $result['output']);
    $status = run_lenv(['status', 'st.lndo.site'], $cwd)['output'];
    assert_contains('DB tool:     phpmyadmin', $status);
    assert_contains('phpMyAdmin:  http://db.st.lndo.site', $status);
});

test('db tool: with none, the summary shows no database tool address', function () {
    $result = run_lenv(['new', '--name=no', '--db-tool=none', '--yes'], scratch_dir());

    assert_contains('│  DB tool:    none', $result['output']);
    assert_not_contains('db.no.lndo.site', $result['output']);
});
