<?php
// Mailpit replaces MailHog: the `mail` service, the mail. address, the rebuild warning and the
// lenv doctor plugin check.

foreach (['apache', 'nginx', 'frankenphp'] as $webserver) {
    test("mail: a new {$webserver} project captures email with a Mailpit service named mail on mail.<name>", function () use ($webserver) {
        $cwd = scratch_dir();
        run_lenv(['new', '--name=ml', "--webserver={$webserver}", '--yes'], $cwd);
        $lando = file_get_contents($cwd . '/ml.lndo.site/.lando.yml');

        assert_contains("  mail:\n    type: mailpit\n    mailFrom:\n      - appserver\n", $lando);
        assert_contains("  mail:\n    - mail.ml.lndo.site\n", $lando);
    });
}

test('mail: nothing lenv writes into a project mentions MailHog', function () {
    $cwd = scratch_dir();
    foreach (['apache', 'nginx', 'litespeed', 'frankenphp'] as $webserver) {
        run_lenv(['new', "--name=m-{$webserver}", "--webserver={$webserver}", '--yes'], $cwd);
    }

    foreach (read_tree($cwd) as $path => $content) {
        if (stripos($content, 'mailhog') !== false) {
            fail("{$path} mentions MailHog");
        }
    }
});

test('mail: the lenv new summary and lenv status show Mailpit at mail.<name>', function () {
    $cwd    = scratch_dir();
    $result = run_lenv(['new', '--name=ms', '--yes'], $cwd);

    assert_contains('│    Mailpit:    http://mail.ms.lndo.site', $result['output']);
    assert_contains('Mailpit:     http://mail.ms.lndo.site', run_lenv(['status', 'ms.lndo.site'], $cwd)['output']);
});

test('mail: lenv rebuild on a project from before Mailpit warns that the mail address changes', function () {
    $cwd = scratch_dir();
    legacy_project($cwd, 'apache');

    $result = run_lenv(['rebuild', 'legacy.lndo.site', '--yes'], $cwd);

    assert_same(0, $result['exit'], $result['output']);
    $warning = strpos($result['output'], 'mailhog.fx-apache.lndo.site');
    assert_true($warning !== false, "the old address should be listed:\n" . $result['output']);
    assert_contains('mail.fx-apache.lndo.site', $result['output']);
    assert_true($warning < strpos($result['output'], 'Rebuilding...'), 'the warning must come before the files are written');
});

/**
 * A fake `lando` on PATH that answers `version` and the plugin list.
 */
function fake_lando_bin(array $plugins): string
{
    $bin  = scratch_dir();
    $json = json_encode(array_map(fn ($name) => ['name' => $name], $plugins));
    file_put_contents($bin . '/lando', "#!/bin/sh\ncase \"\$1\" in\n  version) echo v3.26.9 ;;\n  config) echo '{$json}' ;;\nesac\n");
    chmod($bin . '/lando', 0755);

    return $bin;
}

function run_lenv_with_path(array $args, string $cwd, string $pathPrefix): array
{
    $process = proc_open(
        array_merge([PHP_BINARY, LENV_ROOT . '/lenv'], $args),
        [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['redirect', 1]],
        $pipes,
        $cwd,
        ['PATH' => $pathPrefix . PATH_SEPARATOR . path_without_lando(), 'HOME' => (string) getenv('HOME')]
    );
    fclose($pipes[0]);
    $output = stream_get_contents($pipes[1]);
    fclose($pipes[1]);

    return ['exit' => proc_close($process), 'output' => $output];
}

test('mail: lenv doctor flags a Lando without the @lando/mailpit plugin', function () {
    $result = run_lenv_with_path(['doctor'], scratch_dir(), fake_lando_bin(['@lando/core', '@lando/phpmyadmin']));

    assert_contains('@lando/mailpit', $result['output']);
    assert_contains('✖ Lando plugins', $result['output']);
    assert_same(1, $result['exit']);
});

test('mail: lenv doctor accepts a Lando with the plugins the shared services need', function () {
    $result = run_lenv_with_path(['doctor'], scratch_dir(), fake_lando_bin(['@lando/core', '@lando/mailpit', '@lando/phpmyadmin']));

    assert_contains('✔ Lando plugins', $result['output']);
});
