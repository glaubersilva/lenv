<?php
// lenv update: the project's README and guides belong to Lenv, so an update rewrites them too.

test('update: the project README shows the new answer after lenv update', function () {
    [$cwd, $dir] = new_laravel();

    $result = run_lenv(['update', 'lara.lndo.site', '--vite-port=5174', '--yes'], $cwd);
    $readme = file_get_contents($dir . '/.lando/README.md');

    assert_same(0, $result['exit'], $result['output']);
    assert_contains('http://localhost:5174', $readme);
    assert_not_contains('localhost:5173', $readme);
    assert_contains('✔ .lando/README.md', $result['output']);
});

test('update: a project in the old format gets .lando/README.md and the guides, and its root files stay', function () {
    $cwd    = scratch_dir();
    $dir    = legacy_project($cwd, 'apache');
    $before = file_get_contents($dir . '/README.md');

    $result = run_lenv(['update', 'legacy.lndo.site', '--xdebug=debug', '--yes'], $cwd);

    assert_same(0, $result['exit'], $result['output']);
    foreach (['.lando/README.md', '.lando/docs/troubleshooting.md', '.lando/docs/xdebug.md'] as $file) {
        assert_true(is_file($dir . '/' . $file), "{$file} should be written");
    }
    assert_contains('mail.fx-apache.lndo.site', file_get_contents($dir . '/.lando/README.md'));
    assert_not_contains('__PROJECT_IDE_PATH__', file_get_contents($dir . '/.lando/docs/xdebug.md'));
    assert_same($before, file_get_contents($dir . '/README.md'), 'the root README.md must be left as it was');
    // The same note lenv rebuild gives about what the older version wrote in the root.
    assert_contains('you can delete them', $result['output']);
    assert_contains('docs/xdebug.md', $result['output']);
});
