<?php
// The scripts that run inside the container, run here for real against a scratch folder, with
// fake `composer`, `laravel`, `php` and `npm` in the PATH: what they edit, what they refuse, and
// what they say when an edit did not happen.

/**
 * Run a project's .lando/laravel-install.sh with a scratch folder as /app. $prepare receives the
 * folder before the script runs. Returns [app folder, exit code, output, the fake commands' calls].
 */
function run_laravel_install(array $args, array $newOptions = [], ?callable $prepare = null, ?string $terminalInput = null): array
{
    [, $dir] = new_laravel($newOptions, 'shop');
    $app     = scratch_dir();
    shell_exec('cp -r ' . escapeshellarg($dir . '/.lando') . ' ' . escapeshellarg($app . '/'));
    copy($dir . '/.lando.yml', $app . '/.lando.yml');

    $bin = fake_bin(['composer', 'php', 'npm', 'script']);
    // The screens menu runs on the real PHP, as in the container; every other php call is faked.
    // A test makes boost:install fail by putting a .boost-fails file in the project folder.
    file_put_contents($bin . '/php', str_replace("#!/bin/sh\n", "#!/bin/sh\ncase \"\$1\" in */menu.php) exec " . escapeshellarg(PHP_BINARY) . " \"\$@\" ;; esac\n"
        . "[ \"\$2\" = boost:install ] && [ -f .boost-fails ] && { echo \"php \$*\" >> \"\$(dirname \"\$0\")/calls.log\"; exit 1; }\n", file_get_contents($bin . '/php')));
    file_put_contents($bin . '/composer.global.out', $bin . "\n");
    // The installer: `laravel new <folder> ...` writes a small app, hidden files included.
    file_put_contents($bin . '/laravel', <<<'SH'
#!/bin/sh
echo "laravel $*" >> "$(dirname "$0")/calls.log"
env | grep '^DB_' | sort | sed 's/^/laravel-env /' >> "$(dirname "$0")/calls.log"
mkdir -p "$2/app" "$2/routes" "$2/public"
touch "$2/artisan" "$2/app/Model.php" "$2/public/index.php"
echo "# The app" > "$2/README.md"
echo "/vendor" > "$2/.gitignore"
cat > "$2/.env" <<'ENV'
APP_NAME=Laravel
APP_URL=http://localhost
DB_CONNECTION=sqlite
# DB_HOST=127.0.0.1
# DB_PORT=3306
# DB_DATABASE=laravel
# DB_USERNAME=root
# DB_PASSWORD=
MAIL_MAILER=log
MAIL_HOST=127.0.0.1
MAIL_PORT=2525
ENV
SH);
    chmod($bin . '/laravel', 0755);

    if ($prepare !== null) {
        $prepare($app);
    }

    $script = $app . '/install.sh';
    file_put_contents($script, str_replace('/app', $app, file_get_contents($app . '/.lando/laravel-install.sh')));
    $run = 'cd / && PATH=' . escapeshellarg($bin . ':/usr/bin:/bin') . ' sh ' . escapeshellarg($script) . ' '
        . implode(' ', array_map('escapeshellarg', $args));
    // $terminalInput: run it in a pseudo-terminal (the real `script`), as a person at a terminal
    // would, and type this. Without it, there is no terminal and nothing is asked.
    $command = $terminalInput === null
        ? $run . ' < /dev/null 2>&1'
        : 'printf %s ' . escapeshellarg($terminalInput) . ' | /usr/bin/script -qec ' . escapeshellarg($run) . ' /dev/null 2>&1';
    exec($command, $output, $exit);

    return [$app, $exit, implode("\n", $output), fake_bin_calls($bin)];
}

test('install: laravel-install moves the whole app into the project folder and points .env at Lando', function () {
    [$app, $exit, $output, $calls] = run_laravel_install(['--ui=blade', '--pest'], ['--database=mysql:8.0', '--redis=yes']);

    assert_same(0, $exit, $output);
    foreach (['artisan', 'app/Model.php', '.env', '.gitignore', 'README.md', '.lando.yml'] as $file) {
        assert_true(is_file($app . '/' . $file), "{$file} should be in the project folder");
    }
    assert_true(!file_exists($app . '/.lenv-laravel-app'), 'the temporary folder is gone');
    assert_contains('laravel new .lenv-laravel-app --database=mysql --no-interaction --pest', $calls);

    $env = file_get_contents($app . '/.env');
    foreach ([
        'APP_NAME="shop"', 'APP_URL=https://shop.lndo.site', 'DB_CONNECTION=mysql', 'DB_HOST=database', 'DB_PORT=3306',
        'DB_DATABASE=laravel', 'DB_USERNAME=laravel', 'DB_PASSWORD=laravel', 'MAIL_MAILER=smtp', 'MAIL_HOST=mail',
        'MAIL_PORT=1025', 'REDIS_HOST=cache', 'CACHE_STORE=redis', 'QUEUE_CONNECTION=redis',
    ] as $line) {
        assert_true((bool) preg_match('/^' . preg_quote($line, '/') . '$/m', $env), "{$line} should be a line of .env:\n{$env}");
    }
    assert_not_contains('127.0.0.1', $env);
    assert_contains('php artisan migrate --force', $calls);
});

test('install: in a terminal, laravel-install shows the screens as a list, with the highlighted one explained, and Enter picks inertia-react', function () {
    [, $exit, $output, $calls] = run_laravel_install(['--pest'], [], null, "\r");

    assert_same(0, $exit, $output);
    assert_contains('How should the app draw its screens?', $output);
    assert_contains('❯ inertia-react', $output);
    assert_contains('routes, data and login stay in Laravel', $output);
    assert_contains('How should the app draw its screens? inertia-react', $output);
    assert_contains("laravel new .lenv-laravel-app --database=pgsql --react --pest --no-boost\n", $calls);
});

test('install: in a terminal, the screen chosen with the arrows is the one installed', function () {
    // php-react is the sixth choice: five times down, then Enter.
    [, $exit, $output, $calls] = run_laravel_install(['--pest'], [], null, str_repeat("\e[B", 5) . "\r");

    assert_same(0, $exit, $output);
    assert_contains("laravel new .lenv-laravel-app --database=pgsql --no-interaction --pest --no-boost\n", $calls);
    assert_contains('php artisan install:api --no-interaction', $calls);
});

test('install: without a terminal and without --ui, nothing is asked and no screen choice is applied', function () {
    [, $exit, $output, $calls] = run_laravel_install(['--pest']);

    assert_same(0, $exit, $output);
    assert_not_contains('How should the app draw its screens?', $output);
    assert_contains("laravel new .lenv-laravel-app --database=pgsql --pest --no-boost\n", $calls);
});

test('install: laravel-install never overwrites a file that is already in the project folder', function () {
    [$app, $exit, $output] = run_laravel_install(['--ui=blade'], [], function (string $app) {
        file_put_contents($app . '/README.md', "my notes\n");
        file_put_contents($app . '/.gitignore', "mine\n");
    });

    assert_same(1, $exit, $output);
    assert_same("my notes\n", file_get_contents($app . '/README.md'));
    assert_same("mine\n", file_get_contents($app . '/.gitignore'));
    assert_contains('README.md', $output);
    assert_contains('.gitignore', $output);
    assert_true(!is_file($app . '/artisan'), 'nothing is moved when something would be overwritten, so the command can run again');
});

test('install: a screen choice without a starter kit refuses a starter kit option before installing anything', function () {
    foreach (['--react', '--livewire', '--using=acme/kit'] as $kit) {
        [$app, $exit, $output, $calls] = run_laravel_install(['--ui=php-react', $kit]);

        assert_same(1, $exit, $output);
        assert_contains('--ui=php-react', $output);
        assert_not_contains('laravel new', $calls);
        assert_true(!is_file($app . '/artisan'), 'no app was created');
    }
});

test('install: with an app already there, laravel-install says how to start over', function () {
    [, $exit, $output, $calls] = run_laravel_install(['--ui=blade'], [], fn (string $app) => touch($app . '/artisan'));

    assert_same(1, $exit, $output);
    assert_contains('already an artisan file', $output);
    assert_contains('.lando.yml and .lando/', $output);
    assert_not_contains('laravel new', $calls);
});

/**
 * Run the wp-config HTTPS script against $config. Returns [exit code, output, the file afterwards].
 */
function run_wp_config_https(string $config): array
{
    $dir = scratch_dir();
    file_put_contents($dir . '/wp-config.php', $config);
    $script = str_replace("'/app/wp-config.php'", var_export($dir . '/wp-config.php', true), file_get_contents(LENV_ROOT . '/environments/wordpress/templates/.lando/install-wp-config-https.php'));
    file_put_contents($dir . '/script.php', $script);
    exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($dir . '/script.php') . ' 2>&1', $output, $exit);

    return [$exit, implode("\n", $output), file_get_contents($dir . '/wp-config.php')];
}

test('install: the wp-config HTTPS script adds its snippet right after the opening tag', function () {
    [$exit, $output, $config] = run_wp_config_https("<?php\ndefine('DB_NAME', 'wordpress');\n");

    assert_same(0, $exit, $output);
    assert_contains('updated', $output);
    assert_true(str_starts_with($config, "<?php\n\n// lenv: HTTPS behind Lando proxy"), $config);
    assert_contains("\$_SERVER['HTTPS'] = 'on';", $config);
    assert_contains("define('DB_NAME', 'wordpress');", $config);
});

test('install: the wp-config HTTPS script run again leaves wp-config.php as it is', function () {
    [, , $once] = run_wp_config_https("<?php\ndefine('DB_NAME', 'wordpress');\n");
    [$exit, $output, $twice] = run_wp_config_https($once);

    assert_same(0, $exit, $output);
    assert_same($once, $twice);
});

test('install: the wp-config HTTPS script fails, and says so, when it could not add the snippet', function () {
    $original = "\n<?php\ndefine('DB_NAME', 'wordpress');\n";
    [$exit, $output, $config] = run_wp_config_https($original);

    assert_same(1, $exit, $output);
    assert_not_contains('updated', $output);
    assert_contains('was not added', $output);
    assert_same($original, $config);
});

test('install: the wp-config HTTPS script fails without a wp-config.php, instead of skipping', function () {
    $script = str_replace("'/app/wp-config.php'", "'/nonexistent/wp-config.php'", file_get_contents(LENV_ROOT . '/environments/wordpress/templates/.lando/install-wp-config-https.php'));
    $file   = scratch_dir() . '/script.php';
    file_put_contents($file, $script);
    exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($file) . ' 2>&1', $output, $exit);

    assert_same(1, $exit, implode("\n", $output));
    assert_contains('wp-config.php not found', implode("\n", $output));
});

test('install: the installer reaches Lando\'s database, so its own migrations and boost:install do not fail', function () {
    // laravel new migrates (and Boost boots the app) in the temporary folder, before Lenv writes
    // .env: the database settings come from the environment, which wins over .env.
    [, $exit, $output, $calls] = run_laravel_install(['--ui=blade'], ['--database=mysql:8.0']);

    assert_same(0, $exit, $output);
    foreach (['DB_CONNECTION=mysql', 'DB_HOST=database', 'DB_PORT=3306', 'DB_DATABASE=laravel', 'DB_USERNAME=laravel', 'DB_PASSWORD=laravel'] as $line) {
        assert_contains("laravel-env {$line}\n", $calls);
    }
});

test('install: after moving the app, laravel-install says the installer\'s "cd .lenv-laravel-app" no longer applies', function () {
    [$app, $exit, $output] = run_laravel_install(['--ui=blade']);

    assert_same(0, $exit, $output);
    assert_contains('.lenv-laravel-app', substr($output, strpos($output, 'Moving the app')));
    assert_contains($app, substr($output, strpos($output, 'Moving the app')));
});

test('install: Lenv installs Boost after the app is in place, not the installer, which runs it without a terminal', function () {
    [, $exit, $output, $calls] = run_laravel_install(['--ui=blade', '--pest']);

    assert_same(0, $exit, $output);
    assert_contains("laravel new .lenv-laravel-app --database=pgsql --no-interaction --pest --no-boost\n", $calls);
    assert_contains('composer require laravel/boost --dev', $calls);
    assert_contains("php artisan boost:install --no-interaction\n", $calls);
    assert_true(strpos($calls, 'php artisan migrate') < strpos($calls, 'boost:install'), "Boost comes after the migrations:\n{$calls}");
});

test('install: on a terminal, boost:install gets the terminal, so you pick the agents', function () {
    [, $exit, $output, $calls] = run_laravel_install(['--ui=blade', '--pest'], [], null, '');

    assert_same(0, $exit, $output);
    assert_contains("php artisan boost:install\n", $calls);
});

test('install: --no-boost leaves Boost out', function () {
    [, $exit, $output, $calls] = run_laravel_install(['--ui=blade', '--pest', '--no-boost']);

    assert_same(0, $exit, $output);
    assert_not_contains('laravel/boost', $calls);
    assert_not_contains('boost:install', $calls);
    assert_contains("--no-boost\n", $calls);
});

test('install: when boost:install fails, the app is still installed and Lenv says how to finish Boost', function () {
    [, $exit, $output, $calls] = run_laravel_install(['--ui=blade', '--pest'], [], fn (string $app) => touch($app . '/.boost-fails'));

    assert_same(0, $exit, $output);
    assert_contains('boost:install', $calls);
    assert_contains('lando artisan boost:install', $output);
    assert_contains('Laravel is installed', $output);
});

test('install: on a terminal, Lenv\'s messages stand out in color: the notes in yellow, the result in green', function () {
    [, $exit, $output] = run_laravel_install(['--ui=blade', '--pest', '--no-boost'], [], null, '');

    assert_same(0, $exit, $output);
    assert_contains("\e[1;36m[lenv]\e[0m", $output);
    assert_true((bool) preg_match('/\e\[1;33mSkip the installer\'s "cd \.lenv-laravel-app"/', $output), "the note about the temporary folder is yellow:\n{$output}");
    assert_true((bool) preg_match('/\e\[1;32mLaravel is installed/', $output), 'the result is green');
});

test('install: without a terminal, Lenv\'s messages are plain text', function () {
    [, , $plain] = run_laravel_install(['--ui=blade', '--pest', '--no-boost']);
    assert_contains("[lenv] Skip the installer's", $plain);
    assert_not_contains("\e[", $plain);
});

test('install: every address Lenv prints is whole and stands alone, so a terminal can open it', function () {
    // spa needs the frontend/ folder that the real apply.php writes; the check below covers its lines.
    foreach (['blade', 'php-react'] as $ui) {
        [, $exit, $output] = run_laravel_install(["--ui={$ui}", '--pest', '--no-boost']);

        assert_same(0, $exit, $output);
        // No punctuation stuck to an address: it would become part of the link.
        preg_match_all('#https?://\S+#', $output, $urls);
        assert_true($urls[0] !== [], 'addresses are printed');
        foreach ($urls[0] as $url) {
            assert_true((bool) preg_match('#^https?://[\w.:-]+(/[\w./-]*)?$#', $url), "--ui={$ui}: a whole address with nothing stuck to it: {$url}");
        }
        assert_true((bool) preg_match('#^\[lenv\] .*http://localhost:5173$#m', $output), "--ui={$ui}: the Vite address ends its line:\n{$output}");
        assert_contains('https://shop.lndo.site/lenv-xdebuginfo.php', $output);
    }
});

test('install: on a terminal, the addresses are links (OSC 8) you can click', function () {
    [, $exit, $output] = run_laravel_install(['--ui=blade', '--pest', '--no-boost'], [], null, '');

    assert_same(0, $exit, $output);
    assert_contains("\e]8;;http://localhost:5173\e\\http://localhost:5173\e]8;;\e\\", $output);
    assert_contains("\e]8;;https://shop.lndo.site\e\\https://shop.lndo.site\e]8;;\e\\", $output);
});

test('install: in the Laravel scripts, every address in a Lenv message goes through lenv_url', function () {
    [, $dir] = new_laravel();

    foreach (['laravel-install.sh', 'laravel-setup.sh', 'laravel-env.sh'] as $script) {
        foreach (explode("\n", file_get_contents($dir . '/.lando/' . $script)) as $line) {
            if (!preg_match('/^\s*lenv_(say|step|note|error|ok) /', $line)) {
                continue;
            }
            preg_match_all('#https?://[^\s)"]+#', $line, $all);
            preg_match_all('#\$\(lenv_url https?://[^\s)"]+\)#', $line, $linked);
            assert_same(count($all[0]), count($linked[0]), "{$script}: an address outside lenv_url: {$line}");
        }
    }
});

test('install: laravel-install creates the admin user, admin@lndo.site / admin, verified, after the migrations, and says so', function () {
    [, $exit, $output, $calls] = run_laravel_install(['--ui=blade', '--pest', '--no-boost']);

    assert_same(0, $exit, $output);
    assert_contains('php artisan tinker --execute=', $calls);
    assert_contains('admin@lndo.site', $calls);
    assert_contains("Hash::make(\"admin\")", $calls);
    assert_contains('email_verified_at', $calls);
    assert_true(strpos($calls, 'php artisan migrate') < strpos($calls, 'admin@lndo.site'), "the user comes after the migrations:\n{$calls}");
    assert_contains('admin@lndo.site', $output);
});

test('install: the project README gives the admin user\'s login and password', function () {
    [, $dir] = new_laravel();

    $readme = file_get_contents($dir . '/.lando/README.md');
    assert_contains('admin@lndo.site', $readme);
    assert_contains('`admin`', $readme);
});

test('install: the Vite address comes with a note in yellow: it answers only while the dev server runs', function () {
    [, , $plain] = run_laravel_install(['--ui=blade', '--pest', '--no-boost']);
    assert_contains('[lenv] Vite answers only while lando composer run dev runs: http://localhost:5173', $plain);

    [, $exit, $output] = run_laravel_install(['--ui=blade', '--pest', '--no-boost'], [], null, '');
    assert_same(0, $exit, $output);
    assert_true((bool) preg_match('/\e\[1;33mVite answers only while lando composer run dev runs: /', $output), 'the note is yellow');
});
