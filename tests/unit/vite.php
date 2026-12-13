<?php
// The Vite port of a Laravel project: one per machine, so parallel projects (an agent per
// worktree, for example) each take their own.

test('vite: a Laravel project publishes Vite on 5173 by default', function () {
    [, $dir, $output] = new_laravel();

    assert_contains("# lenv-vite-port: 5173\n", file_get_contents($dir . '/.lando.yml'));
    assert_contains("      - '5173:5173'\n", file_get_contents($dir . '/.lando/compose.vite.yml'));
    assert_contains("VITE_PORT: '5173'", file_get_contents($dir . '/.lando.yml'));
    assert_contains('http://localhost:5173', $output);
});

test('vite: --vite-port publishes another port, passes it to the Laravel Vite plugin and shows it', function () {
    [$cwd, $dir, $output] = new_laravel(['--vite-port=5175']);

    assert_contains("      - '5175:5175'\n", file_get_contents($dir . '/.lando/compose.vite.yml'));
    assert_contains("VITE_PORT: '5175'", file_get_contents($dir . '/.lando.yml'));
    assert_contains('http://localhost:5175', $output);
    assert_contains('Vite:        http://localhost:5175', run_lenv(['status', 'lara.lndo.site'], $cwd)['output']);
    assert_contains('localhost:5175', file_get_contents($dir . '/.lando/README.md'));
    assert_contains('http://localhost:5175', file_get_contents($dir . '/.lando/laravel-install.sh'));
});

test('vite: the spa frontend listens on the project\'s Vite port', function () {
    [, $dir] = new_laravel(['--vite-port=5176']);

    assert_contains('port: Number(process.env.VITE_PORT ?? 5173)', file_get_contents($dir . '/.lando/ui/spa/frontend/vite.config.js'));
});

test('vite: lenv update moves a project to another Vite port', function () {
    [$cwd, $dir] = new_laravel();

    run_lenv(['update', 'lara.lndo.site', '--vite-port=5177', '--yes'], $cwd);

    assert_contains("      - '5177:5177'\n", file_get_contents($dir . '/.lando/compose.vite.yml'));
});

test('vite: the e2e does not multiply the Vite port', function () {
    assert_true(in_array('vite-port', e2e_spec('laravel')['fixed'], true), 'vite-port should be fixed in environments/laravel/e2e.php');
});
