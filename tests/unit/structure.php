<?php
// The organization by environment: common code knows no environment, choices are saved in the
// .lando.yml, a project in the old format keeps working, and a new environment folder is all it
// takes to add a type.

test('structure: commands/ and lib/ never name an environment', function () {
    $files = array_merge(glob(LENV_ROOT . '/commands/*.php'), glob(LENV_ROOT . '/lib/*.php'));
    assert_true(count($files) > 5, 'expected the command and lib files');

    foreach ($files as $file) {
        $content = file_get_contents($file);
        // The environments by name, and what only one of them has (its webservers).
        foreach (['wordpress', 'wp-', 'laravel', 'frankenphp', 'litespeed'] as $word) {
            if (stripos($content, $word) !== false) {
                fail(basename(dirname($file)) . '/' . basename($file) . " mentions '{$word}'");
            }
        }
    }
});

test('structure: lenv new saves the type and every answer as # lenv- comments after the name', function () {
    $cwd = scratch_dir();
    run_lenv(['new', '--name=saved', '--php=8.1', '--webserver=nginx', '--xdebug=debug', '--yes'], $cwd);
    $lando = file_get_contents($cwd . '/saved.lndo.site/.lando.yml');

    assert_contains(
        "name: saved\n# lenv-type: wordpress\n# lenv-php: 8.1\n# lenv-database: mysql:8.0\n# lenv-db-tool: adminer\n# lenv-webserver: nginx\n# lenv-redis: no\n# lenv-xdebug: debug\n",
        $lando
    );
});

test('structure: the saved comments win over the recipe config when reading a project back', function () {
    $lando  = "name: x\n# lenv-type: wordpress\n# lenv-php: 8.0\n# lenv-database: mariadb:10.6\n# lenv-db-tool: adminer\n# lenv-webserver: nginx\n# lenv-xdebug: off\nconfig:\n  php: '8.3'\n  via: apache\n";
    $values = read_project_values($lando);

    assert_same(['type' => 'wordpress', 'name' => 'x', 'php' => '8.0', 'database' => 'mariadb:10.6', 'db-tool' => 'adminer', 'webserver' => 'nginx', 'redis' => 'no', 'xdebug' => 'off'], $values);
});

/**
 * A project folder in the format Lenv wrote before the reorganization, copied from a fixture.
 */
function legacy_project(string $cwd, string $fixture): string
{
    $dir = $cwd . '/legacy.lndo.site';
    foreach (read_tree(FIXTURE_DIR . "/{$fixture}/files") as $path => $content) {
        if (!is_dir(dirname($dir . '/' . $path))) {
            mkdir(dirname($dir . '/' . $path), 0755, true);
        }
        file_put_contents($dir . '/' . $path, str_replace(FIXTURE_DIR_MARKER, $dir, $content));
    }

    return $dir;
}

test('structure: lenv status reads a project in the old format', function () {
    $cwd = scratch_dir();
    legacy_project($cwd, 'nginx');

    $result = run_lenv(['status', 'legacy.lndo.site'], $cwd);

    assert_same(0, $result['exit'], $result['output']);
    assert_contains('Type:        WordPress', $result['output']);
    assert_contains('PHP:         8.2', $result['output']);
    assert_contains('Database:    mariadb:11.4', $result['output']);
    assert_contains('Webserver:   nginx', $result['output']);
    assert_contains('configured:  debug', $result['output']);
});

test('structure: lenv update on a project in the old format keeps its choices and saves them', function () {
    $cwd = scratch_dir();
    $dir = legacy_project($cwd, 'frankenphp');

    $result = run_lenv(['update', 'legacy.lndo.site', '--php=8.3', '--yes'], $cwd);

    assert_same(0, $result['exit'], $result['output']);
    $values = read_project_values(file_get_contents($dir . '/.lando.yml'));
    assert_same(['type' => 'wordpress', 'name' => 'fx-frankenphp', 'php' => '8.3', 'database' => 'mariadb:10.6', 'db-tool' => 'phpmyadmin', 'webserver' => 'frankenphp', 'redis' => 'no', 'xdebug' => 'debug'], $values);
    assert_contains('# lenv-type: wordpress', file_get_contents($dir . '/.lando.yml'));
});

foreach (array_keys(fixture_cases()) as $fixture) {
    test("structure: lenv rebuild on the old-format {$fixture} project writes what lenv new writes today", function () use ($fixture) {
        $cwd = scratch_dir();
        $dir = legacy_project($cwd, $fixture);
        // What rebuild does not write: the diagnostic pages. .lando/docs/xdebug.md holds each
        // folder's own path.
        $result = run_lenv(['rebuild', 'legacy.lndo.site', '--yes'], $cwd);

        assert_same(0, $result['exit'], $result['output']);

        // The same choices through lenv new, in another folder.
        $values = read_project_values(file_get_contents($dir . '/.lando.yml'));
        $fresh  = scratch_dir();
        $args   = ['new', '--name=' . $values['name'], '--folder=fresh', '--yes'];
        foreach (array_diff_key($values, ['type' => 1, 'name' => 1]) as $key => $value) {
            $args[] = "--{$key}={$value}";
        }
        run_lenv($args, $fresh);

        foreach (['.lando.yml', '.lando/php.ini', '.lando/ensure-db-creds.sh', '.lando/README.md', '.lando/docs/environment.md', '.lando/docs/troubleshooting.md'] as $file) {
            assert_same(file_get_contents($fresh . '/fresh/' . $file), file_get_contents($dir . '/' . $file), $file);
        }
    });
}

/**
 * A copy of Lenv in a scratch folder with one more environment, to see the common code pick it up.
 */
function lenv_copy_with_extra_environment(): string
{
    $copy = scratch_dir() . '/lenv';
    mkdir($copy);
    foreach (['lenv', 'lib', 'commands', 'environments', 'shared'] as $item) {
        shell_exec('cp -r ' . escapeshellarg(LENV_ROOT . '/' . $item) . ' ' . escapeshellarg($copy . '/'));
    }

    mkdir($copy . '/environments/sample/templates', 0755, true);
    file_put_contents($copy . '/environments/sample/templates/.lando.yml', "name: __PROJECT_NAME__\nrecipe: lamp\n");
    file_put_contents($copy . '/environments/sample/environment.php', <<<'PHP'
<?php
return [
    'name'      => 'sample',
    'label'     => 'Sample',
    'questions' => fn (array $answers) => [
        'colour' => ['label' => 'Colour', 'invalid' => 'colour', 'summary' => 'Colour', 'options' => ['red', 'blue'], 'default' => 'red'],
        'size'   => ['label' => 'Size', 'invalid' => 'size', 'summary' => 'Size', 'options' => ['large'], 'default' => 'large'],
    ],
    'template'   => fn (array $v) => __DIR__ . '/templates/.lando.yml',
    'fragments'  => fn (array $v) => [],
    'files'      => fn (array $v) => [],
    'urls'       => fn (array $v) => ['Site' => "https://{$v['name']}.lndo.site"],
    'next_steps' => ['lando sample-install'],
];
PHP);

    return $copy;
}

function run_lenv_copy(string $copy, array $args, string $cwd, string $stdin = ''): array
{
    return run_lenv($args, $cwd, $stdin, ['lenv' => $copy . '/lenv']);
}

test('structure: with a second environment folder, lenv new asks the type first, default first', function () {
    $copy   = lenv_copy_with_extra_environment();
    $cwd    = scratch_dir();
    $result = run_lenv_copy($copy, ['new'], $cwd, "sample\nsmp\n\nblue\ny\n");

    assert_same(0, $result['exit'], $result['output']);
    assert_contains('Options: wordpress (WordPress), ', $result['output']);
    assert_contains('sample (Sample)', $result['output']);
    assert_contains('Project type [wordpress]:', $result['output']);
    assert_contains('lando sample-install', $result['output']);
    assert_contains("# lenv-type: sample\n# lenv-colour: blue\n# lenv-size: large\n", file_get_contents($cwd . '/smp.lndo.site/.lando.yml'));
});

test('structure: a question with a single option answers itself and still shows in the summary', function () {
    $copy   = lenv_copy_with_extra_environment();
    $result = run_lenv_copy($copy, ['new', '--type=sample'], scratch_dir(), "one\n\n\ny\n");

    assert_same(0, $result['exit'], $result['output']);
    assert_not_contains('Size [large]:', $result['output']);
    assert_contains('Colour [red]:', $result['output']);
    assert_contains('│  Size:       large', $result['output']);
});

test('structure: a single-option question still refuses another value given as an option', function () {
    $copy   = lenv_copy_with_extra_environment();
    $result = run_lenv_copy($copy, ['new', '--type=sample', '--name=s', '--size=small', '--yes'], scratch_dir());

    assert_same(1, $result['exit']);
    assert_contains('Invalid size. Choose from: large', $result['output']);
});

test('structure: an option the chosen environment does not ask is rejected', function () {
    $copy   = lenv_copy_with_extra_environment();
    $result = run_lenv_copy($copy, ['new', '--type=sample', '--name=s', '--webserver=nginx', '--yes'], scratch_dir());

    assert_same(1, $result['exit']);
    assert_contains('Option --webserver does not apply to Sample projects.', $result['output']);
});

test('structure: lenv xdebug refuses an environment that does not declare it', function () {
    $copy = lenv_copy_with_extra_environment();
    $cwd  = scratch_dir();
    run_lenv_copy($copy, ['new', '--type=sample', '--name=s', '--yes'], $cwd);

    $result = run_lenv_copy($copy, ['xdebug', 'status', 's.lndo.site'], $cwd);

    assert_same(1, $result['exit']);
    assert_contains('not available for Sample projects', $result['output']);
});

test('structure: the Docker Compose project name drops dashes, dots and underscores like Lando does', function () {
    assert_same('mysite', lando_compose_project('mysite'));
    assert_same('localmysite', lando_compose_project('local.my-site'));
    assert_same('lenve2e12', lando_compose_project('lenv-e2e-12'));
});

test('structure: the Lando certificates of an app are the ones of its Compose project, and no other', function () {
    $home = scratch_dir();
    mkdir($home . '/.lando/certs', 0755, true);
    foreach (['appserver.lenve2e99.crt', 'mail.lenve2e99.key', 'appserver.lenve2e9.crt', 'appserver.give.crt', 'LandoCA.crt'] as $file) {
        touch($home . '/.lando/certs/' . $file);
    }

    $realHome = getenv('HOME');
    putenv('HOME=' . $home);
    try {
        $found = array_map('basename', lando_cert_files('lenv-e2e-99'));
    } finally {
        putenv('HOME=' . $realHome);
    }

    sort($found);
    assert_same(['appserver.lenve2e99.crt', 'mail.lenve2e99.key'], $found);
});

test('structure: messages point at the guides where a project has them, in .lando/docs/', function () {
    foreach (array_merge(glob(LENV_ROOT . '/commands/*.php'), glob(LENV_ROOT . '/lib/*.php')) as $file) {
        if (preg_match('#(?<!\.lando/)docs/troubleshooting\.md#', file_get_contents($file))) {
            fail(basename(dirname($file)) . '/' . basename($file) . ' points at docs/troubleshooting.md, which moved to .lando/docs/');
        }
    }
});

test('structure: every variable a Landofile reads from the shell has a default, so Docker Compose does not warn when it is unset', function () {
    $landofiles = array_merge(glob(LENV_ROOT . '/environments/*/templates/.lando*.yml'), glob(LENV_ROOT . '/shared/fragments/*.yml'));
    assert_true($landofiles !== [], 'the Landofile templates are found');

    foreach ($landofiles as $file) {
        preg_match_all('/\$\{([A-Za-z_][A-Za-z0-9_]*)\}/', file_get_contents($file), $bare);
        assert_same([], $bare[0], substr($file, strlen(LENV_ROOT) + 1) . ' reads a variable with no default; write ${NAME:-} instead');
    }
});

test('structure: the Xdebug guide explains the Xdebug lines printed on every command, and the troubleshooting guide points to it', function () {
    $xdebug  = file_get_contents(LENV_ROOT . '/shared/php/docs/xdebug.md');
    $trouble = file_get_contents(LENV_ROOT . '/shared/templates/docs/troubleshooting.md');

    assert_contains("File '/tmp/xdebug.log' could not be opened", $xdebug);
    assert_contains('Time-out connecting to debugging client', $xdebug);
    assert_contains('chmod 666 /tmp/xdebug.log', $xdebug);
    assert_contains('lenv xdebug off', $xdebug);
    assert_contains('xdebug.md#', $trouble);
});

test('structure: the project php.ini sets memory_limit itself, so PHP started without Lando\'s variables does not warn', function () {
    // Lando writes memory_limit = ${PHP_MEMORY_LIMIT}; php artisan serve starts PHP without that
    // variable and got "Failed to set memory limit to 0 bytes".
    foreach (['wordpress' => ['--name=memwp'], 'laravel' => ['--type=laravel', '--name=memlv']] as $type => $options) {
        $cwd = scratch_dir();
        run_lenv(array_merge(['new'], $options, ['--yes']), $cwd);
        $dir = glob($cwd . '/*.lndo.site')[0];
        assert_contains("\nmemory_limit = -1\n", file_get_contents($dir . '/.lando/php.ini'), "{$type}: .lando/php.ini");
    }
});
