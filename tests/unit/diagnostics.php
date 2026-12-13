<?php
// The diagnostic pages (lenv-phpinfo.php, lenv-xdebuginfo.php): served from the web root, and
// answering only inside Lando. WordPress serves the project root, so they are written there;
// Laravel serves public/, a folder of the app, so its scripts copy them there from .lando/.

const DIAGNOSTIC_PAGES = ['lenv-phpinfo.php', 'lenv-xdebuginfo.php'];

/**
 * Run a diagnostic page with the PHP CLI and the environment given. Returns its output.
 */
function run_diagnostic_page(string $page, array $env): string
{
    $process = proc_open([PHP_BINARY, $page], [1 => ['pipe', 'w'], 2 => ['redirect', 1]], $pipes, null, $env + ['PATH' => (string) getenv('PATH')]);
    $output  = stream_get_contents($pipes[1]);
    fclose($pipes[1]);
    proc_close($process);

    return $output;
}

test('diagnostics: the pages answer only inside Lando, so a copy that reaches production shows nothing', function () {
    $phpinfo = LENV_ROOT . '/shared/php/lenv-phpinfo.php';
    $xdebug  = LENV_ROOT . '/shared/php/lenv-xdebuginfo.php';

    assert_contains('PHP Version', run_diagnostic_page($phpinfo, ['LANDO' => 'ON']));
    assert_true(run_diagnostic_page($xdebug, ['LANDO' => 'ON']) !== '', 'the Xdebug page answers inside Lando');
    foreach ([[], ['LANDO' => 'OFF']] as $env) {
        assert_same('', run_diagnostic_page($phpinfo, $env));
        assert_same('', run_diagnostic_page($xdebug, $env));
    }
});

test('diagnostics: a WordPress project gets the shared pages in its root, the web root', function () {
    $cwd = scratch_dir();
    run_lenv(['new', '--name=diagwp', '--yes'], $cwd);

    foreach (DIAGNOSTIC_PAGES as $page) {
        assert_same(file_get_contents(LENV_ROOT . '/shared/php/' . $page), file_get_contents($cwd . '/diagwp.lndo.site/' . $page));
    }
});

test('diagnostics: a Laravel project keeps them in .lando/, and its README links the copies in public/', function () {
    [, $dir] = new_laravel([], 'diag');

    foreach (DIAGNOSTIC_PAGES as $page) {
        assert_same(file_get_contents(LENV_ROOT . '/shared/php/' . $page), file_get_contents($dir . '/.lando/' . $page));
        assert_true(!file_exists($dir . '/' . $page) && !file_exists($dir . '/public/' . $page), "{$page} is not written outside .lando/");
    }
    assert_contains('https://diag.lndo.site/lenv-phpinfo.php', file_get_contents($dir . '/.lando/README.md'));
});

test('diagnostics: lando laravel-install copies them into the new app\'s public/', function () {
    [$app, $exit, $output] = run_laravel_install(['--ui=blade']);

    assert_same(0, $exit, $output);
    foreach (DIAGNOSTIC_PAGES as $page) {
        assert_same(file_get_contents($app . '/.lando/' . $page), file_get_contents($app . '/public/' . $page));
    }
    assert_contains('lenv-phpinfo.php', $output);
});

test('diagnostics: lando laravel-setup copies them into the app\'s public/, next to its files', function () {
    $cwd = scratch_dir();
    $dir = existing_laravel_app($cwd, 'app', ['public/index.php' => "<?php // the app\n"]);
    new_existing($cwd);
    $app = scratch_dir();
    shell_exec('cp -r ' . escapeshellarg($dir) . '/. ' . escapeshellarg($app));

    [$exit, $output] = run_laravel_setup($dir, $app);

    assert_same(0, $exit, $output);
    foreach (DIAGNOSTIC_PAGES as $page) {
        assert_true(is_file($app . '/public/' . $page), "{$page} in public/");
    }
    assert_same("<?php // the app\n", file_get_contents($app . '/public/index.php'));
});

test('diagnostics: lenv remove on an existing app takes the copies out of public/ and leaves the rest', function () {
    $cwd = scratch_dir();
    $dir = existing_laravel_app($cwd, 'app', ['public/index.php' => "<?php // the app\n"]);
    $bin = fake_bin(['lando']);
    run_lenv(['new', '--type=laravel', '--existing', '--folder=app', '--name=legacy', '--yes'], $cwd, '', ['bin' => $bin]);
    foreach (DIAGNOSTIC_PAGES as $page) {
        copy($dir . '/.lando/' . $page, $dir . '/public/' . $page);
    }

    $result = run_lenv(['remove', 'app', '--yes'], $cwd, '', ['bin' => $bin]);

    assert_same(0, $result['exit'], $result['output']);
    foreach (DIAGNOSTIC_PAGES as $page) {
        assert_true(!file_exists($dir . '/public/' . $page), "{$page} is gone from public/");
    }
    assert_same("<?php // the app\n", file_get_contents($dir . '/public/index.php'));
});
