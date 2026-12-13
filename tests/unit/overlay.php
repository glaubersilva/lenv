<?php
// An existing app with its own .lando.yml: Lenv writes its additions to .lando.local.yml, which
// Lando reads after it, and never touches the team's file. lenv rebuild and lenv update follow
// the team's file, except for what you override on purpose. --replace-lando-file is the
// exception, and stops when the team's file changed in git since.

/**
 * The givewp-gateway-server .lando.yml: four-space indents, nginx, its own MailHog `mail`
 * service, an extra database and its own tooling.
 */
const GATEWAY_LANDO = <<<'YAML'
name: givewp-gateway-server
recipe: laravel
config:
    via: nginx
    webroot: public
    php: '8.0'
    database: mysql:8.0
    xdebug: true
    composer_version: '2.0.11'
proxy:
    appserver_nginx:
        - give-gateway.local.test
services:
    mail:
        type: mailhog
    database:
        portforward: 3322

    # Set DB_HOST=database_testing in .env.testing
    database_testing:
        type: mysql:8.0

tooling:
    test:
        service: appserver
        description: run phpunit tests
        cmd: php vendor/bin/phpunit

YAML;

function gateway_app(string $cwd, string $lando = GATEWAY_LANDO): string
{
    return existing_laravel_app($cwd, 'app', [
        '.lando.yml'    => $lando,
        'composer.json' => json_encode(['require' => ['php' => '^7.3|^8.0', 'laravel/framework' => '^8.40']]),
    ]);
}

function overlay_of(string $dir): string
{
    return file_get_contents($dir . '/.lando.local.yml');
}

/**
 * The child keys of a top-level section of a Landofile, in the order written.
 */
function section_keys(string $yaml, string $section): array
{
    return array_keys(lando_section($yaml, $section));
}

/**
 * A git repository in $dir with every file committed.
 */
function git_commit_all(string $dir, string $message = 'commit'): void
{
    $git = 'git -C ' . escapeshellarg($dir) . ' -c user.name=test -c user.email=test@example.com -c commit.gpgsign=false';
    if (!is_dir($dir . '/.git')) {
        exec($git . ' init -q');
    }
    exec($git . ' add -A && ' . $git . ' commit -q -m ' . escapeshellarg($message));
}

test('overlay: an app with its own .lando.yml gets .lando.local.yml, and the team\'s file is not touched', function () {
    $cwd = scratch_dir();
    $dir = gateway_app($cwd);

    $result = new_existing($cwd);

    assert_same(0, $result['exit'], $result['output']);
    assert_same(GATEWAY_LANDO, file_get_contents($dir . '/.lando.yml'));
    assert_true(!file_exists($dir . '/.lando/original.lando.yml'), 'no copy: the team\'s file stays where it is');
    $overlay = overlay_of($dir);
    assert_contains("name: legacy\n# lenv-type: laravel\n# lenv-existing: yes\n", $overlay);
    assert_not_contains('recipe:', $overlay);
    assert_contains("  appserver_nginx:\n    - legacy.lndo.site\n", $overlay);
    assert_contains('.lando/compose.vite.yml', $overlay);
    assert_contains('laravel-setup:', $overlay);
});

test('overlay: the team\'s settings stay the team\'s: no config line repeats or changes them', function () {
    $cwd = scratch_dir();
    $dir = gateway_app($cwd);

    new_existing($cwd);
    $overlay = overlay_of($dir);

    assert_same([], section_keys($overlay, 'config'));
    assert_contains("# lenv-php: 8.0\n# lenv-database: mysql:8.0\n", $overlay);
    assert_contains("# lenv-webserver: nginx\n", $overlay);
    assert_contains("# lenv-xdebug: debug\n", $overlay);
});

test('overlay: what the team\'s file does not set is added, and only that', function () {
    $cwd = scratch_dir();
    $dir = gateway_app($cwd, "name: gateway\nrecipe: laravel\nconfig:\n  php: '8.0'\n");

    new_existing($cwd, ['--redis=yes']);
    $config = lando_section(overlay_of($dir), 'config');

    assert_same(['webroot', 'via', 'database', 'cache', 'xdebug'], array_keys($config));
    assert_same('redis', $config['cache']);
});

test('overlay: a service the app already has is kept, and its Lenv address points at it', function () {
    $cwd = scratch_dir();
    $dir = gateway_app($cwd);

    $result  = new_existing($cwd);
    $overlay = overlay_of($dir);

    assert_same(['appserver', 'adminer'], section_keys($overlay, 'services'));
    assert_contains("  mail:\n    - mail.legacy.lndo.site\n", $overlay);
    assert_contains('mail', substr($result['output'], strpos($result['output'], 'Kept from the app')));
});

test('overlay: tooling the app already has stays the app\'s', function () {
    $cwd = scratch_dir();
    $dir = gateway_app($cwd, str_replace("tooling:\n", "tooling:\n    npm:\n        service: node\n", GATEWAY_LANDO));

    $result = new_existing($cwd);

    assert_same(0, $result['exit'], $result['output']);
    assert_true(!in_array('npm', section_keys(overlay_of($dir), 'tooling'), true), 'the app\'s npm stays');
    assert_true(in_array('npx', section_keys(overlay_of($dir), 'tooling'), true), 'Lenv still adds npx');
});

test('overlay: lenv new lists what .lando.local.yml adds and keeps .lando.local.yml out of git', function () {
    $cwd = scratch_dir();
    gateway_app($cwd);

    $result = new_existing($cwd);
    $output = $result['output'];

    assert_contains('.lando.local.yml adds to the app\'s .lando.yml', $output);
    assert_contains('legacy.lndo.site', $output);
    assert_contains('laravel-setup', $output);
    assert_contains("printf '.lando.local.yml\\n.lando/\\npublic/lenv-phpinfo.php\\npublic/lenv-xdebuginfo.php\\n' >> .git/info/exclude", $output);
    assert_not_contains('git restore .lando.yml', $output);
});

test('overlay: an app that already has a .lando.local.yml is refused, and the file is left alone', function () {
    $cwd = scratch_dir();
    $dir = gateway_app($cwd);
    file_put_contents($dir . '/.lando.local.yml', "services:\n  appserver:\n    xdebug: true\n");

    $result = new_existing($cwd);

    assert_same(1, $result['exit'], $result['output']);
    assert_contains('.lando.local.yml', $result['output']);
    assert_same("services:\n  appserver:\n    xdebug: true\n", file_get_contents($dir . '/.lando.local.yml'));
    assert_true(!is_dir($dir . '/.lando'), 'nothing written');
});

test('overlay: a team file without the laravel, lamp or lemp recipe is refused, and says what to do', function () {
    foreach (["name: app\nrecipe: drupal10\n", "name: app\nservices:\n  web:\n    type: php:8.2\n"] as $team) {
        $cwd = scratch_dir();
        $dir = gateway_app($cwd, $team);

        $result = new_existing($cwd);

        assert_same(1, $result['exit'], $result['output']);
        assert_contains('recipe', $result['output']);
        assert_contains('--replace-lando-file', $result['output']);
        assert_true(!file_exists($dir . '/.lando.local.yml'), 'nothing written');
    }

    $cwd = scratch_dir();
    gateway_app($cwd, "name: app\nrecipe: lemp\nconfig:\n  php: '8.1'\n");
    assert_same(0, new_existing($cwd)['exit']);
});

test('overlay: an option that differs from the team\'s file is a local override, and lenv new says so', function () {
    $cwd = scratch_dir();
    $dir = gateway_app($cwd);

    $result  = new_existing($cwd, ['--php=8.1']);
    $overlay = overlay_of($dir);

    assert_same(['php' => '8.1'], lando_section($overlay, 'config'));
    assert_contains("config:\n  php: '8.1'\n\nproxy:", $overlay);
    assert_contains("# lenv-overrides: php\n", $overlay);
    assert_contains('local override', $result['output']);
    assert_contains('8.0', $result['output']);
});

test('overlay: lenv status, update and rebuild find the project in .lando.local.yml and never touch .lando.yml', function () {
    $cwd = scratch_dir();
    $dir = gateway_app($cwd);
    new_existing($cwd);

    $status = run_lenv(['status'], $dir);
    assert_same(0, $status['exit'], $status['output']);
    assert_contains('legacy', $status['output']);

    assert_same(0, run_lenv(['update', '--redis=yes', '--yes'], $dir)['exit']);
    $rebuild = run_lenv(['rebuild', '--yes'], $dir);
    assert_same(0, $rebuild['exit'], $rebuild['output']);
    assert_contains('.lando.local.yml', $rebuild['output']);

    assert_same(GATEWAY_LANDO, file_get_contents($dir . '/.lando.yml'));
    assert_contains("# lenv-redis: yes\n", overlay_of($dir));
});

test('overlay: lenv update to a value the team\'s file sets otherwise warns it is a local override; back to it, the override goes', function () {
    $cwd = scratch_dir();
    $dir = gateway_app($cwd);
    new_existing($cwd);

    $update = run_lenv(['update', '--php=8.2', '--yes'], $dir);
    assert_contains('local override', $update['output']);
    assert_same(['php' => '8.2'], lando_section(overlay_of($dir), 'config'));

    run_lenv(['update', '--php=8.0', '--yes'], $dir);
    assert_same([], lando_section(overlay_of($dir), 'config'));
    assert_not_contains('# lenv-overrides', overlay_of($dir));
});

test('overlay: after a git pull that changes the team\'s file, lenv rebuild follows it, but keeps an override', function () {
    $cwd = scratch_dir();
    $dir = gateway_app($cwd);
    new_existing($cwd, ['--database=mysql:5.7']);

    // The team moves to PHP 8.1 and MariaDB.
    file_put_contents($dir . '/.lando.yml', str_replace(["php: '8.0'", 'database: mysql:8.0'], ["php: '8.1'", 'database: mariadb:10.6'], GATEWAY_LANDO));
    $rebuild = run_lenv(['rebuild', '--yes'], $dir);
    $overlay = overlay_of($dir);

    assert_same(0, $rebuild['exit'], $rebuild['output']);
    assert_contains("# lenv-php: 8.1\n", $overlay);
    assert_contains('PHP', $rebuild['output']);
    assert_contains('8.1', $rebuild['output']);
    assert_same(['database' => 'mysql:5.7'], lando_section($overlay, 'config'));
    assert_contains("# lenv-database: mysql:5.7\n", $overlay);
});

test('overlay: lenv remove takes .lando.local.yml and Lenv\'s .lando/ files away, and keeps the team\'s .lando.yml and the app', function () {
    $cwd = scratch_dir();
    $dir = gateway_app($cwd);
    $bin = fake_bin(['lando']);
    run_lenv(['new', '--type=laravel', '--existing', '--folder=app', '--name=legacy', '--yes'], $cwd, '', ['bin' => $bin]);

    $result = run_lenv(['remove', 'app', '--yes'], $cwd, '', ['bin' => $bin]);

    assert_same(0, $result['exit'], $result['output']);
    assert_contains('.lando.local.yml', $result['output']);
    assert_same(GATEWAY_LANDO, file_get_contents($dir . '/.lando.yml'));
    assert_true(!file_exists($dir . '/.lando.local.yml') && !file_exists($dir . '/.lando'), 'Lenv\'s files are gone');
    assert_true(is_file($dir . '/artisan'), 'the app stays');
});

test('replace: lenv rebuild stops when the team\'s .lando.yml changed in git since Lenv replaced it', function () {
    $cwd = scratch_dir();
    $dir = gateway_app($cwd);
    git_commit_all($dir, 'the team\'s app');
    new_existing($cwd, ['--replace-lando-file']);
    $lenvFile = file_get_contents($dir . '/.lando.yml');

    // A pull brings a new .lando.yml; Lenv's file is put back over it.
    $changed = str_replace("php: '8.0'", "php: '8.1'", GATEWAY_LANDO);
    file_put_contents($dir . '/.lando.yml', $changed);
    git_commit_all($dir, 'PHP 8.1');
    file_put_contents($dir . '/.lando.yml', $lenvFile);

    foreach ([['rebuild', '--yes'], ['update', '--redis=yes', '--yes']] as $args) {
        $refused = run_lenv($args, $dir);
        assert_same(1, $refused['exit'], $refused['output']);
        assert_contains('changed in git', $refused['output']);
        assert_contains('git show HEAD:.lando.yml > .lando/original.lando.yml', $refused['output']);
        assert_same($lenvFile, file_get_contents($dir . '/.lando.yml'));
    }

    // Answering yes on the terminal (not --yes) goes on, and refreshes the copy.
    $accepted = run_lenv(['rebuild', '--yes'], $dir, "y\n");
    assert_same(0, $accepted['exit'], $accepted['output']);
    assert_same($changed, file_get_contents($dir . '/.lando/original.lando.yml'));
    assert_same(0, run_lenv(['rebuild', '--yes'], $dir)['exit']);
});

test('replace: without git, or with the team\'s file unchanged, lenv rebuild goes on', function () {
    $cwd = scratch_dir();
    $dir = gateway_app($cwd);
    new_existing($cwd, ['--replace-lando-file']);
    assert_same(0, run_lenv(['rebuild', '--yes'], $dir)['exit'], 'no repository');

    $cwd = scratch_dir();
    $dir = gateway_app($cwd);
    git_commit_all($dir);
    new_existing($cwd, ['--replace-lando-file']);
    assert_same(0, run_lenv(['rebuild', '--yes'], $dir)['exit'], 'unchanged');
});

test('overlay: an address of the team\'s file that does not resolve is explained, with the /etc/hosts line that makes it work', function () {
    $cwd = scratch_dir();
    gateway_app($cwd);

    $output = new_existing($cwd)['output'];

    // give-gateway.local.test is on the reserved .test domain: it never resolves without /etc/hosts.
    assert_contains('give-gateway.local.test', $output);
    assert_contains("127.0.0.1 give-gateway.local.test", $output);
    assert_contains('/etc/hosts', $output);
    assert_contains('https://legacy.lndo.site', substr($output, strpos($output, 'give-gateway.local.test')));
    assert_contains('.lando/docs/troubleshooting.md', substr($output, strpos($output, 'give-gateway.local.test')));
});

test('overlay: the troubleshooting guide written into every project explains an ENOTFOUND address', function () {
    $guide = file_get_contents(LENV_ROOT . '/shared/templates/docs/troubleshooting.md');

    assert_contains('ENOTFOUND', $guide);
    assert_contains('/etc/hosts', $guide);
});

test('overlay: a team address on lndo.site needs no explanation', function () {
    $cwd = scratch_dir();
    gateway_app($cwd, str_replace('give-gateway.local.test', 'gateway.lndo.site', GATEWAY_LANDO));

    assert_not_contains('/etc/hosts', new_existing($cwd)['output']);
});

test('overlay: a PHP or database of the team\'s file that Lenv does not offer stays the team\'s, and the notes say so', function () {
    $cwd = scratch_dir();
    $dir = gateway_app($cwd, str_replace(["php: '8.0'", 'database: mysql:8.0'], ["php: '7.2'", 'database: mysql:8.4'], GATEWAY_LANDO));

    $result  = new_existing($cwd);
    $overlay = overlay_of($dir);

    assert_same(0, $result['exit'], $result['output']);
    // The team's file sets both, so .lando.local.yml sets neither: Lando runs the team's.
    assert_same([], lando_section($overlay, 'config'));
    assert_not_contains('# lenv-overrides', $overlay);
    // The database engine is the team's (MySQL), so .env, the tool and the README match it.
    assert_contains("# lenv-database: mysql:8.0\n", $overlay);
    assert_contains('mysql:8.4', $result['output']);
    assert_contains("# lenv-php: 7.4\n", $overlay);
    assert_contains('still runs', $result['output']);
    assert_not_contains('require.php', $result['output']);

    // lenv rebuild keeps both as they are: nothing to follow, nothing overridden.
    $rebuild = run_lenv(['rebuild', '--yes'], $dir);
    assert_same(0, $rebuild['exit'], $rebuild['output']);
    assert_not_contains('changed since', $rebuild['output']);
    assert_same([], lando_section(overlay_of($dir), 'config'));
});

test('overlay: a database of the team\'s file maps to the closest one Lenv offers of the same engine', function () {
    $offered = ['php' => ['8.4', '8.3', '8.2', '8.1', '8.0', '7.4'], 'database' => ['postgres:16', 'mysql:8.0', 'mariadb:11.4', 'mysql:5.7', 'mariadb:10.6'], 'webserver' => ['apache', 'nginx'], 'node' => ['24']];
    foreach (['mysql' => 'mysql:8.0', 'mysql:8.4' => 'mysql:8.0', 'mysql:5.6' => 'mysql:5.7', 'postgres:15' => 'postgres:16', 'mariadb:10.11' => 'mariadb:10.6', 'mariadb:11.8' => 'mariadb:11.4'] as $team => $expected) {
        $values = laravel_team_values("config:\n  database: {$team}\n", $offered)['values'];
        assert_same($expected, $values['database'] ?? null, "database: {$team}");
    }
    assert_true(!isset(laravel_team_values("config:\n  database: mongo:7\n", $offered)['values']['database']), 'an engine Lenv does not know is left out');
});
