<?php
// An app that already exists: lenv new --existing writes Lenv's files into a cloned app, suggests
// the settings the app asks for, offers legacy versions only there, and lando laravel-setup
// prepares the app.

/**
 * A cloned Laravel app in $cwd/$folder: artisan, composer.json and the other files given.
 */
function existing_laravel_app(string $cwd, string $folder = 'app', array $files = []): string
{
    $dir   = $cwd . '/' . $folder;
    $files += [
        'artisan'       => "#!/usr/bin/env php\n<?php\n",
        'composer.json' => json_encode(['require' => ['php' => '^8.2', 'laravel/framework' => '^12.0']]),
        '.env.example'  => "APP_NAME=Laravel\nAPP_KEY=\nDB_CONNECTION=sqlite\n",
        'README.md'     => "# The team's app\n",
    ];
    foreach ($files as $path => $content) {
        if (!is_dir(dirname($dir . '/' . $path))) {
            mkdir(dirname($dir . '/' . $path), 0755, true);
        }
        file_put_contents($dir . '/' . $path, $content);
    }

    return $dir;
}

function new_existing(string $cwd, array $options = [], string $folder = 'app'): array
{
    return run_lenv(array_merge(['new', '--type=laravel', '--existing', "--folder={$folder}", '--name=legacy', '--yes'], $options), $cwd);
}

test('existing: lenv new --existing writes the Lenv files into the cloned app and leaves its files alone', function () {
    $cwd = scratch_dir();
    $dir = existing_laravel_app($cwd);

    $result = new_existing($cwd);

    assert_same(0, $result['exit'], $result['output']);
    assert_contains("# lenv-type: laravel\n# lenv-existing: yes\n", file_get_contents($dir . '/.lando.yml'));
    assert_true(is_file($dir . '/.lando/laravel-setup.sh'), 'the setup script for an existing app');
    assert_same("# The team's app\n", file_get_contents($dir . '/README.md'));
    assert_contains('lando laravel-setup', $result['output']);
    assert_not_contains('lando laravel-install', substr($result['output'], strpos($result['output'], 'Next steps')));
    assert_contains('.git/info/exclude', $result['output']);
});

test('existing: without --existing, a folder that exists is still refused', function () {
    $cwd = scratch_dir();
    existing_laravel_app($cwd);

    $result = run_lenv(['new', '--type=laravel', '--folder=app', '--name=legacy', '--yes'], $cwd);

    assert_same(1, $result['exit']);
    assert_contains('Folder already exists: app', $result['output']);
    assert_contains('--existing', $result['output']);
});

test('existing: a folder that is not a Laravel app is refused', function () {
    $cwd = scratch_dir();
    mkdir($cwd . '/app');

    $result = new_existing($cwd);

    assert_same(1, $result['exit']);
    assert_contains('artisan', $result['output']);
});

test('existing: a folder that does not exist is refused, and points at lenv new for a new app', function () {
    $result = new_existing(scratch_dir());

    assert_same(1, $result['exit']);
    assert_contains('Folder not found: app', $result['output']);
});

test('existing: --replace-lando-file replaces the app\'s own .lando.yml, and Lenv keeps a copy of it', function () {
    $cwd  = scratch_dir();
    $team = "name: gateway\nrecipe: laravel\nconfig:\n  php: '8.0'\n";
    $dir  = existing_laravel_app($cwd, 'app', ['.lando.yml' => $team]);

    $result = new_existing($cwd, ['--replace-lando-file']);
    assert_same(0, $result['exit'], $result['output']);
    assert_same($team, file_get_contents($dir . '/.lando/original.lando.yml'));
    assert_contains('# lenv-existing: yes', file_get_contents($dir . '/.lando.yml'));
    assert_contains('git restore .lando.yml', $result['output']);
});

test('existing: PHP, database, webserver and Node come from what the app asks for, and Lenv says where from', function () {
    $cwd = scratch_dir();
    $dir = existing_laravel_app($cwd, 'app', [
        'composer.json' => json_encode(['require' => ['php' => '^8.0', 'laravel/framework' => '^8.40'], 'config' => ['platform' => ['php' => '8.0.0']]]),
        '.env.example'  => "DB_CONNECTION=mysql\nCACHE_DRIVER=redis\n",
        '.nvmrc'        => "18.19.0\n",
    ]);

    $result = new_existing($cwd);
    $values = read_project_values(file_get_contents($dir . '/.lando.yml'));

    assert_same(0, $result['exit'], $result['output']);
    assert_same('8.0', $values['php']);
    assert_same('mysql:8.0', $values['database']);
    assert_same('18', $values['node']);
    assert_same('yes', $values['redis']);
    assert_contains('composer.json', $result['output']);
    assert_contains('.env.example', $result['output']);
    assert_contains('.nvmrc', $result['output']);
    assert_contains('https://deb.nodesource.com/setup_18.x', file_get_contents($dir . '/.lando.yml'));
});

test('existing: the settings of the team\'s .lando.yml are the first suggestion', function () {
    $cwd = scratch_dir();
    $dir = existing_laravel_app($cwd, 'app', [
        '.lando.yml'    => "name: gateway\nrecipe: laravel\nconfig:\n    via: nginx\n    webroot: public\n    php: '8.0'\n    database: mysql:5.7\n",
        'composer.json' => json_encode(['require' => ['php' => '^8.1']]),
    ]);

    new_existing($cwd, ['--replace-lando-file']);
    $values = read_project_values(file_get_contents($dir . '/.lando.yml'));

    assert_same(['8.0', 'mysql:5.7', 'nginx'], [$values['php'], $values['database'], $values['webserver']]);
});

test('existing: an option given on the command line wins over the suggestion', function () {
    $cwd = scratch_dir();
    $dir = existing_laravel_app($cwd, 'app', ['composer.json' => json_encode(['config' => ['platform' => ['php' => '8.0.0']]])]);

    new_existing($cwd, ['--php=8.1']);

    assert_same('8.1', read_project_values(file_get_contents($dir . '/.lando.yml'))['php']);
});

test('existing: a PHP the app needs that Lenv does not offer is said, and the closest one is used', function () {
    $cwd = scratch_dir();
    $dir = existing_laravel_app($cwd, 'app', ['composer.json' => json_encode(['require' => ['php' => '^7.2']])]);

    $result = new_existing($cwd);

    assert_same(0, $result['exit'], $result['output']);
    assert_same('7.4', read_project_values(file_get_contents($dir . '/.lando.yml'))['php']);
    assert_contains('7.2', $result['output']);
});

test('existing: legacy versions are offered only for an existing app', function () {
    foreach (['--php=8.0', '--database=mysql:5.7', '--node=18'] as $legacy) {
        $result = run_lenv(['new', '--type=laravel', '--name=fresh', $legacy, '--yes'], scratch_dir());
        assert_same(1, $result['exit'], "{$legacy} on a new app:\n" . $result['output']);
    }

    $cwd = scratch_dir();
    existing_laravel_app($cwd);
    $result = new_existing($cwd, ['--php=7.4', '--database=mariadb:10.6', '--node=20']);
    assert_same(0, $result['exit'], $result['output']);
});

test('existing: lenv update and lenv rebuild keep the app existing and its legacy choices', function () {
    $cwd = scratch_dir();
    $dir = existing_laravel_app($cwd);
    new_existing($cwd, ['--php=8.0']);

    $update = run_lenv(['update', 'app', '--php=7.4', '--yes'], $cwd);
    assert_same(0, $update['exit'], $update['output']);
    $rebuild = run_lenv(['rebuild', 'app', '--yes'], $cwd);
    assert_same(0, $rebuild['exit'], $rebuild['output']);

    $lando = file_get_contents($dir . '/.lando.yml');
    assert_contains("# lenv-existing: yes\n", $lando);
    assert_contains("# lenv-php: 7.4\n", $lando);
    assert_contains('App:', run_lenv(['status', 'app'], $cwd)['output']);
});

test('existing: WordPress does not take --existing', function () {
    $cwd = scratch_dir();
    mkdir($cwd . '/site');

    $result = run_lenv(['new', '--type=wordpress', '--existing', '--folder=site', '--name=site', '--yes'], $cwd);

    assert_same(1, $result['exit']);
    assert_contains('WordPress', $result['output']);
});

test('existing: a new Laravel project keeps Node 24 and the e2e combinations do not multiply', function () {
    [, $dir] = new_laravel();

    assert_contains("# lenv-node: 24\n", file_get_contents($dir . '/.lando.yml'));
    assert_contains('https://deb.nodesource.com/setup_24.x', file_get_contents($dir . '/.lando.yml'));
    foreach (e2e_all_combinations('laravel') as $combo) {
        assert_same('24', $combo['node'] ?? '24');
    }
});

/**
 * Run a project's .lando/laravel-setup.sh with $app as /app, and fake composer, php and npm.
 * Returns [exit code, output, the fake commands' calls].
 */
function run_laravel_setup(string $projectDir, string $app, bool $buildFails = false, ?array $landoInfo = null): array
{
    shell_exec('cp -r ' . escapeshellarg($projectDir . '/.lando') . ' ' . escapeshellarg($app . '/'));
    $bin = fake_bin(['composer', 'php']);
    // php -r runs for real (it reads LANDO_INFO); php artisan stays fake.
    file_put_contents($bin . '/php', str_replace("#!/bin/sh\n", "#!/bin/sh\n[ \"\$1\" = -r ] && exec " . escapeshellarg(PHP_BINARY) . " \"\$@\"\n", file_get_contents($bin . '/php')));
    // npm records NODE_OPTIONS too, and its build fails when asked.
    file_put_contents($bin . '/npm', "#!/bin/sh\necho \"npm \$* (NODE_OPTIONS=\$NODE_OPTIONS)\" >> \"\$(dirname \"\$0\")/calls.log\"\n"
        . ($buildFails ? "[ \"\$1\" = run ] && exit 1\n" : '') . "exit 0\n");
    chmod($bin . '/npm', 0755);

    $script = $app . '/setup.sh';
    file_put_contents($script, str_replace('/app', $app, file_get_contents($app . '/.lando/laravel-setup.sh')));
    $info = $landoInfo !== null ? 'LANDO_INFO=' . escapeshellarg(json_encode($landoInfo)) . ' ' : '';
    exec('cd / && ' . $info . 'PATH=' . escapeshellarg($bin . ':/usr/bin:/bin') . ' sh ' . escapeshellarg($script) . ' < /dev/null 2>&1', $output, $exit);

    return [$exit, implode("\n", $output), fake_bin_calls($bin)];
}

test('existing: lando laravel-setup installs the dependencies, points .env at Lando, migrates and lists the missing variables', function () {
    $cwd = scratch_dir();
    $dir = existing_laravel_app($cwd, 'app', [
        '.env.example'      => "APP_NAME=Gateway\nAPP_KEY=\nAPP_URL=http://localhost\nDB_CONNECTION=sqlite\n# DB_HOST=127.0.0.1\n# DB_PORT=3306\n# DB_DATABASE=laravel\n# DB_USERNAME=root\n# DB_PASSWORD=\nMAIL_HOST=127.0.0.1\nCACHE_DRIVER=file\n",
        'config/square.php' => "<?php return ['id' => env('SQUARE_TEST_CLIENT_ID'), 'debug' => env('APP_DEBUG', false)];\n",
        // Laravel's own config files read optional variables with no default: not the team's keys.
        'config/cache.php'  => "<?php return ['endpoint' => env('DYNAMODB_ENDPOINT')];\n",
        'config/services.php' => "<?php return ['github' => ['client_id' => env('GITHUB_CLIENT_ID')]];\n",
        'package.json'      => json_encode(['scripts' => ['build' => 'vite build']]),
        'package-lock.json' => '{}',
    ]);
    new_existing($cwd, ['--database=mysql:8.0']);
    $app = scratch_dir();
    shell_exec('cp -r ' . escapeshellarg($dir) . '/. ' . escapeshellarg($app));

    [$exit, $output, $calls] = run_laravel_setup($dir, $app);

    assert_same(0, $exit, $output);
    assert_contains('composer install', $calls);
    assert_contains('php artisan key:generate', $calls);
    assert_contains('npm ci', $calls);
    assert_contains('npm run build', $calls);
    assert_contains('php artisan migrate --force', $calls);
    $env = file_get_contents($app . '/.env');
    foreach (['APP_NAME=Gateway', 'APP_URL=https://legacy.lndo.site', 'DB_CONNECTION=mysql', 'DB_HOST=database', 'DB_PORT=3306', 'DB_DATABASE=laravel', 'DB_USERNAME=laravel', 'DB_PASSWORD=laravel', 'MAIL_HOST=mail', 'MAIL_PORT=1025'] as $line) {
        assert_true((bool) preg_match('/^' . preg_quote($line, '/') . '$/m', $env), "{$line} should be a line of .env:\n{$env}");
    }
    assert_contains('SQUARE_TEST_CLIENT_ID', $output);
    assert_contains('GITHUB_CLIENT_ID', $output);
    assert_not_contains('DYNAMODB_ENDPOINT', $output);
    assert_not_contains('APP_DEBUG', substr($output, (int) strpos($output, 'SQUARE_TEST_CLIENT_ID') - 200));
});

test('existing: lando laravel-setup keeps the .env and the key that are already there, and a Mix build runs production', function () {
    $cwd = scratch_dir();
    $dir = existing_laravel_app($cwd, 'app', [
        '.env'         => "APP_KEY=base64:kept\nDB_HOST=127.0.0.1\nCUSTOM=mine\nCACHE_DRIVER=file\n",
        'package.json' => json_encode(['scripts' => ['production' => 'mix --production'], 'devDependencies' => ['laravel-mix' => '^6.0.6']]),
    ]);
    new_existing($cwd, ['--redis=yes']);
    $app = scratch_dir();
    shell_exec('cp -r ' . escapeshellarg($dir) . '/. ' . escapeshellarg($app));

    [$exit, $output, $calls] = run_laravel_setup($dir, $app);

    assert_same(0, $exit, $output);
    assert_not_contains('key:generate', $calls);
    // The app has no lock file, and setup must not add one to the app's repository.
    assert_contains('npm install --no-package-lock', $calls);
    // A Mix lock may pin a webpack older than 5.61, which Node 17 and newer refuse without this.
    assert_contains('npm run production (NODE_OPTIONS=--openssl-legacy-provider)', $calls);
    $env = file_get_contents($app . '/.env');
    assert_contains("APP_KEY=base64:kept\n", $env);
    assert_contains("CUSTOM=mine\n", $env);
    assert_contains("DB_HOST=database\n", $env);
    // An older app keeps its cache key name.
    assert_contains("CACHE_DRIVER=redis\n", $env);
    assert_not_contains('CACHE_STORE', $env);
});

// npm-shrinkwrap.json is a lock file too, and --no-package-lock makes npm ignore it: the app would
// get the newest versions its package.json allows, not the ones it pins.
test('existing: lando laravel-setup installs from an npm-shrinkwrap.json as it does from a package-lock.json', function () {
    $cwd = scratch_dir();
    $dir = existing_laravel_app($cwd, 'app', [
        'package.json'        => json_encode(['scripts' => ['build' => 'vite build']]),
        'npm-shrinkwrap.json' => '{}',
    ]);
    new_existing($cwd);
    $app = scratch_dir();
    shell_exec('cp -r ' . escapeshellarg($dir) . '/. ' . escapeshellarg($app));

    [$exit, $output, $calls] = run_laravel_setup($dir, $app);

    assert_same(0, $exit, $output);
    assert_contains('npm ci', $calls);
    assert_not_contains('npm install', $calls);
});

test('existing: lando laravel-setup refuses a folder without an app', function () {
    [, $dir] = new_laravel();
    $app     = scratch_dir();

    [$exit, $output] = run_laravel_setup($dir, $app);

    assert_same(1, $exit);
    assert_contains('lando laravel-install', $output);
});

test('existing: when the front end build fails, lando laravel-setup still migrates, then fails and says what to try', function () {
    $cwd = scratch_dir();
    $dir = existing_laravel_app($cwd, 'app', [
        'package.json'      => json_encode(['scripts' => ['build' => 'vite build']]),
        'package-lock.json' => '{}',
    ]);
    new_existing($cwd);
    $app = scratch_dir();
    shell_exec('cp -r ' . escapeshellarg($dir) . '/. ' . escapeshellarg($app));

    [$exit, $output, $calls] = run_laravel_setup($dir, $app, true);

    assert_same(1, $exit, $output);
    assert_contains('php artisan migrate --force', $calls);
    assert_true(strpos($calls, 'php artisan migrate') < strpos($calls, 'npm run build'), "the migrations run before the build:\n{$calls}");
    assert_contains('npm run build (NODE_OPTIONS=)', $calls);
    assert_contains('front end build failed', $output);
    assert_contains('lenv update --node=', $output);
});

test('existing: lenv remove takes away only what Lenv wrote, puts back the app\'s own .lando.yml and keeps the app', function () {
    $cwd  = scratch_dir();
    $team = "name: gateway\nrecipe: laravel\n";
    $dir  = existing_laravel_app($cwd, 'app', ['.lando.yml' => $team, '.lando/team-script.sh' => "echo team\n"]);
    $bin  = fake_bin(['lando']);
    run_lenv(['new', '--type=laravel', '--existing', '--replace-lando-file', '--folder=app', '--name=legacy', '--yes'], $cwd, '', ['bin' => $bin]);
    file_put_contents($dir . '/uncommitted.php', "<?php // work in progress\n");

    $result = run_lenv(['remove', 'app', '--yes'], $cwd, '', ['bin' => $bin]);

    assert_same(0, $result['exit'], $result['output']);
    assert_contains('lando destroy -y', fake_bin_calls($bin));
    foreach (['artisan', 'README.md', 'uncommitted.php', '.lando/team-script.sh'] as $file) {
        assert_true(is_file($dir . '/' . $file), "{$file} must stay");
    }
    assert_same($team, file_get_contents($dir . '/.lando.yml'));
    assert_true(!file_exists($dir . '/.lando/laravel-setup.sh') && !file_exists($dir . '/.lando/README.md'), "Lenv's files are gone");
    assert_true(!file_exists($dir . '/.lando/original.lando.yml'), 'the copy went back to .lando.yml');
    assert_contains('kept', $result['output']);
    assert_not_contains('delete the project folder', $result['output']);
});

test('existing: lenv remove on an app without its own Lando file leaves no Lenv file behind', function () {
    $cwd = scratch_dir();
    $dir = existing_laravel_app($cwd);
    $bin = fake_bin(['lando']);
    run_lenv(['new', '--type=laravel', '--existing', '--folder=app', '--name=legacy', '--yes'], $cwd, '', ['bin' => $bin]);

    $result = run_lenv(['remove', 'app', '--yes'], $cwd, '', ['bin' => $bin]);

    assert_same(0, $result['exit'], $result['output']);
    assert_true(is_file($dir . '/artisan'), 'the app stays');
    assert_true(!file_exists($dir . '/.lando.yml') && !file_exists($dir . '/.lando'), "no .lando.yml nor .lando/ left");
});

test('existing: without --folder, the clone is looked for at <name>.lndo.site, the folder of a new project', function () {
    $cwd = scratch_dir();
    $dir = existing_laravel_app($cwd, 'my-app.lndo.site');

    $result = run_lenv(['new', '--type=laravel', '--existing', '--name=my-app', '--yes'], $cwd);

    assert_same(0, $result['exit'], $result['output']);
    assert_true(is_file($dir . '/.lando.yml'), 'Lenv wrote into the clone at my-app.lndo.site');
    assert_same(['my-app.lndo.site'], array_values(array_diff(scandir($cwd), ['.', '..'])), 'no other folder was made');
});

test('existing: a clone that is not where Lenv looks is never moved; the message says how to point at it', function () {
    $cwd = scratch_dir();
    existing_laravel_app($cwd, 'givewp-gateway-server');

    $result = run_lenv(['new', '--type=laravel', '--existing', '--name=gateway', '--yes'], $cwd);

    assert_same(1, $result['exit']);
    assert_contains('Folder not found: gateway.lndo.site', $result['output']);
    assert_contains('--folder=', $result['output']);
    assert_contains('git clone', $result['output']);
    assert_true(is_dir($cwd . '/givewp-gateway-server') && !file_exists($cwd . '/gateway.lndo.site'), 'nothing moved, nothing made');
});

test('existing: from inside the clone, lenv new --existing adds Lenv to the current folder', function () {
    foreach (['myapp.lndo.site', 'givewp-gateway-server'] as $folder) {
        $cwd = scratch_dir();
        $dir = existing_laravel_app($cwd, $folder);

        $result = run_lenv(['new', '--type=laravel', '--existing', '--name=myapp', '--yes'], $dir);

        assert_same(0, $result['exit'], "{$folder}:\n" . $result['output']);
        assert_contains('# lenv-existing: yes', file_get_contents($dir . '/.lando.yml'));
        assert_true(!file_exists($dir . '/myapp.lndo.site'), 'no folder inside the clone');
        assert_contains('the current folder', $result['output']);
        assert_not_contains("  cd ", substr($result['output'], strpos($result['output'], 'Next steps')));
        assert_contains('App name:    myapp', run_lenv(['status'], $dir)['output']);
    }
});

test('existing: --folder=. names the current folder', function () {
    $cwd = scratch_dir();
    $dir = existing_laravel_app($cwd, 'some-clone');

    $result = run_lenv(['new', '--type=laravel', '--existing', '--folder=.', '--name=myapp', '--yes'], $dir);

    assert_same(0, $result['exit'], $result['output']);
    assert_true(is_file($dir . '/.lando.yml'), 'Lenv wrote into the current folder');
});

test('existing: --folder=. is refused for a new project', function () {
    $result = run_lenv(['new', '--type=laravel', '--folder=.', '--name=myapp', '--yes'], scratch_dir());

    assert_same(1, $result['exit']);
});

test('existing: inside the clone, the name comes from the folder, the folder is not asked, and the type is Laravel', function () {
    foreach (['myapp.lndo.site' => 'myapp', 'givewp-gateway-server' => 'givewp-gateway-server'] as $folder => $name) {
        $cwd = scratch_dir();
        $dir = existing_laravel_app($cwd, $folder);

        $result = run_lenv(['new', '--existing', '--yes'], $dir);

        assert_same(0, $result['exit'], "{$folder}:\n" . $result['output']);
        $values = read_project_values(file_get_contents($dir . '/.lando.yml'));
        assert_same(['laravel', $name], [$values['type'], $values['name']]);
    }
});

test('existing: on the terminal inside the clone, the name is offered from the folder and the folder is not asked', function () {
    $cwd = scratch_dir();
    $dir = existing_laravel_app($cwd, 'myapp.lndo.site');

    $result = run_lenv(['new', '--existing'], $dir, str_repeat("\n", 12) . "y\n");

    assert_same(0, $result['exit'], $result['output']);
    assert_contains('Project name [myapp]:', $result['output']);
    assert_not_contains('Folder of the existing app', $result['output']);
    assert_not_contains('Project type', $result['output']);
});

test('existing: a folder name that is not a valid project name is not offered as one', function () {
    $cwd = scratch_dir();
    $dir = existing_laravel_app($cwd, 'my_app');

    $result = run_lenv(['new', '--existing', '--yes'], $dir);

    assert_same(1, $result['exit']);
    assert_contains('Project name is required.', $result['output']);
});

test('existing: when lando destroy fails, lenv remove never suggests rm -rf for an app that existed before Lenv', function () {
    $cwd = scratch_dir();
    $dir = existing_laravel_app($cwd);
    $bin = fake_bin(['lando']);
    run_lenv(['new', '--type=laravel', '--existing', '--folder=app', '--name=legacy', '--yes'], $cwd, '', ['bin' => $bin]);
    file_put_contents($bin . '/lando.destroy.exit', "1\n");

    $result = run_lenv(['remove', 'app', '--yes'], $cwd, '', ['bin' => $bin]);

    assert_same(1, $result['exit'], $result['output']);
    assert_not_contains('rm -rf', $result['output']);
    assert_contains("app's own files", $result['output']);
    assert_true(is_file($dir . '/artisan') && is_file($dir . '/.lando.yml'), 'nothing was touched');
});

test('existing: lenv new --existing on an app that already has Lenv is refused, and changes nothing', function () {
    // An app without its own Landofile: the second run would take Lenv's .lando.yml for the team's.
    $cwd = scratch_dir();
    $dir = existing_laravel_app($cwd);
    new_existing($cwd);
    $before = file_get_contents($dir . '/.lando.yml');

    $again = new_existing($cwd);
    assert_same(1, $again['exit'], $again['output']);
    assert_contains('lenv update', $again['output']);
    assert_same($before, file_get_contents($dir . '/.lando.yml'));
    assert_true(!file_exists($dir . '/.lando.local.yml'), 'no .lando.local.yml over Lenv\'s own file');

    // After --replace-lando-file: the second run would overwrite the copy of the team's file.
    $cwd  = scratch_dir();
    $team = "name: gateway\nrecipe: laravel\n";
    $dir  = existing_laravel_app($cwd, 'app', ['.lando.yml' => $team]);
    new_existing($cwd, ['--replace-lando-file']);

    $again = new_existing($cwd, ['--replace-lando-file']);
    assert_same(1, $again['exit'], $again['output']);
    assert_same($team, file_get_contents($dir . '/.lando/original.lando.yml'));
});

/**
 * LANDO_INFO with the database service Lando runs, as the containers see it.
 */
function lando_info_database(string $type, string $database, string $user, string $password, string $port): array
{
    return ['database' => [
        'type'                => $type,
        'creds'               => ['database' => $database, 'user' => $user, 'password' => $password],
        'internal_connection' => ['host' => 'database', 'port' => $port],
    ]];
}

test('existing: lando laravel-setup points .env at the database Lando runs, with the credentials of the team\'s file', function () {
    $cwd = scratch_dir();
    $dir = existing_laravel_app($cwd, 'app', ['.env.example' => "APP_KEY=\nDB_CONNECTION=mysql\n"]);
    new_existing($cwd, ['--database=mysql:8.0']);
    $app = scratch_dir();
    shell_exec('cp -r ' . escapeshellarg($dir) . '/. ' . escapeshellarg($app));

    [$exit, $output] = run_laravel_setup($dir, $app, false, lando_info_database('laravel-mysql', 'gateway', 'gw', 'secret', '3306'));

    assert_same(0, $exit, $output);
    $env = file_get_contents($app . '/.env');
    foreach (['DB_CONNECTION=mysql', 'DB_HOST=database', 'DB_PORT=3306', 'DB_DATABASE=gateway', 'DB_USERNAME=gw', 'DB_PASSWORD=secret'] as $line) {
        assert_true((bool) preg_match('/^' . preg_quote($line, '/') . '$/m', $env), "{$line} in .env:\n{$env}");
    }
});

test('existing: on MariaDB, an app without the mariadb connection (Laravel 10 and older) gets DB_CONNECTION=mysql', function () {
    foreach (["<?php return ['connections' => ['mysql' => []]];" => 'mysql', "<?php return ['connections' => ['mysql' => [], 'mariadb' => []]];" => 'mariadb'] as $config => $expected) {
        $cwd = scratch_dir();
        $dir = existing_laravel_app($cwd, 'app', ['config/database.php' => $config]);
        new_existing($cwd, ['--database=mariadb:10.6']);
        $app = scratch_dir();
        shell_exec('cp -r ' . escapeshellarg($dir) . '/. ' . escapeshellarg($app));

        [$exit, $output] = run_laravel_setup($dir, $app, false, lando_info_database('laravel-mariadb', 'laravel', 'laravel', 'laravel', '3306'));

        assert_same(0, $exit, $output);
        assert_contains("DB_CONNECTION={$expected}\n", file_get_contents($app . '/.env'));
    }
});

test('existing: a database password with & | or \\ reaches .env as it is', function () {
    $cwd = scratch_dir();
    $dir = existing_laravel_app($cwd, 'app', ['.env.example' => "APP_KEY=\nDB_PASSWORD=old\n"]);
    new_existing($cwd, ['--database=mysql:8.0']);
    $app = scratch_dir();
    shell_exec('cp -r ' . escapeshellarg($dir) . '/. ' . escapeshellarg($app));

    [$exit, $output] = run_laravel_setup($dir, $app, false, lando_info_database('laravel-mysql', 'laravel', 'laravel', 'p&ss|w\\rd', '3306'));

    assert_same(0, $exit, $output);
    assert_contains("DB_PASSWORD=p&ss|w\\rd\n", file_get_contents($app . '/.env'));
});
