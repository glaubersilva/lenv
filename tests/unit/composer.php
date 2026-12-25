<?php
// `lando composer` runs as the app user, so the files it writes belong to the host user, and an
// empty GITHUB_TOKEN is never stored as Composer's GitHub credential.

/**
 * The text of one block of the tooling section (`  name:` and the lines indented under it).
 */
function tooling_block(string $lando, string $name): string
{
    preg_match('/^  ' . preg_quote($name, '/') . ":\n(?:    .*\n|\n(?=    ))+/m", $lando, $m);

    return $m[0] ?? '';
}

test('composer: the WordPress recipe runs the composer tool as the app user, so nothing it writes is owned by root', function () {
    foreach (['apache', 'nginx'] as $webserver) {
        [, $dir] = new_wordpress(['--webserver=' . $webserver], "cmp-{$webserver}");
        $lando   = file_get_contents($dir . '/.lando.yml');

        $composer = tooling_block($lando, 'composer');
        assert_contains('service: appserver', $composer, $webserver);
        assert_not_contains('user: root', $composer, "{$webserver}: composer must not run as root");
        // Turning Xdebug on and off edits files only root can write: those two keep root.
        assert_contains('user: root', tooling_block($lando, 'xdebug-on'), $webserver);
        assert_contains('user: root', tooling_block($lando, 'xdebug-off'), $webserver);
    }
});

test('composer: the credential step runs a script, never "composer config ... $GITHUB_TOKEN" directly', function () {
    foreach (['apache', 'frankenphp'] as $webserver) {
        [, $dir] = new_wordpress(['--webserver=' . $webserver], "cmp-auth-{$webserver}");
        $lando = file_get_contents($dir . '/.lando.yml');
        $entry = $webserver === 'frankenphp' ? file_get_contents($dir . '/docker/dev/entrypoint.sh') : $lando;

        assert_contains('/bin/sh /app/.lando/ensure-composer-auth.sh', $entry, $webserver);
        assert_not_contains('github-oauth.github.com "$GITHUB_TOKEN"', $entry, $webserver);
        assert_not_contains('github-oauth.github.com "${GITHUB_TOKEN}"', $entry, $webserver);
        assert_true(is_file($dir . '/.lando/ensure-composer-auth.sh'), "{$webserver}: the script is written");
    }
});

/**
 * Run ensure-composer-auth.sh with a `composer` that logs its calls. Returns the calls, one per line.
 */
function run_composer_auth(?string $token, bool $withComposer = true): string
{
    $bin = fake_bin($withComposer ? ['composer'] : []);
    $env = 'PATH=' . escapeshellarg($bin . PATH_SEPARATOR . '/usr/bin' . PATH_SEPARATOR . '/bin') . ($token === null ? ' GITHUB_TOKEN=' : ' GITHUB_TOKEN=' . escapeshellarg($token));
    $script = LENV_ROOT . '/environments/wordpress/templates/.lando/ensure-composer-auth.sh';
    exec($env . ' /bin/sh ' . escapeshellarg($script) . ' 2>&1', $output, $exit);
    assert_same(0, $exit, implode("\n", $output));

    return fake_bin_calls($bin);
}

test('composer: with a GITHUB_TOKEN the script stores it for GitHub', function () {
    assert_same("composer config -g github-oauth.github.com ghp_example\n", run_composer_auth('ghp_example'));
});

test('composer: without a GITHUB_TOKEN the script removes any credential, so a stored empty one cannot break downloads', function () {
    // An older Lenv stored an empty token in the container's home, which a rebuild keeps.
    assert_same("composer config -g --unset github-oauth.github.com\n", run_composer_auth(null));
});

test('composer: the script does nothing, and does not fail, when composer is not installed yet', function () {
    assert_same('', run_composer_auth('ghp_example', false));
});
