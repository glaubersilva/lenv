<?php
// Where Lenv puts its own files in a project: everything in .lando/ (README, docs, scripts), so
// the project root belongs to the project. Only WordPress's two diagnostic pages stay in the
// web root.

test('layout: a new WordPress project keeps the Lenv README and docs in .lando/', function () {
    $cwd = scratch_dir();
    run_lenv(['new', '--name=lay', '--yes'], $cwd);
    $dir = $cwd . '/lay.lndo.site';

    foreach (['.lando/README.md', '.lando/docs/environment.md', '.lando/docs/troubleshooting.md', '.lando/docs/xdebug.md', 'lenv-phpinfo.php', 'lenv-xdebuginfo.php'] as $file) {
        assert_true(is_file($dir . '/' . $file), "{$file} should exist");
    }
    assert_true(!file_exists($dir . '/README.md'), 'no README.md in the project root');
    assert_true(!file_exists($dir . '/docs'), 'no docs/ in the project root');
});

test('layout: lenv new and lenv status point at .lando/README.md, which a hidden folder would hide', function () {
    $cwd    = scratch_dir();
    $result = run_lenv(['new', '--name=rd', '--yes'], $cwd);

    assert_contains('.lando/README.md', substr($result['output'], strpos($result['output'], 'Environment created')));
    assert_contains('README:      .lando/README.md', run_lenv(['status', 'rd.lndo.site'], $cwd)['output']);
});

test('layout: lenv rebuild on an old project writes .lando/, leaves the root README.md and docs/ alone and says they can go', function () {
    $cwd    = scratch_dir();
    $dir    = legacy_project($cwd, 'apache');
    $before = ['README.md' => file_get_contents($dir . '/README.md'), 'docs/xdebug.md' => file_get_contents($dir . '/docs/xdebug.md')];

    $result = run_lenv(['rebuild', 'legacy.lndo.site', '--yes'], $cwd);

    assert_same(0, $result['exit'], $result['output']);
    assert_not_contains('Keep existing README.md?', $result['output']);
    foreach ($before as $file => $content) {
        assert_same($content, file_get_contents($dir . '/' . $file), "{$file} must be left as it was");
    }
    assert_true(is_file($dir . '/.lando/README.md'), '.lando/README.md written');
    assert_contains('README.md', $result['output']);
    assert_contains('delete', $result['output']);
});

test('layout: lenv rebuild fills the IDE path in the Xdebug guide, as lenv new does', function () {
    $cwd = scratch_dir();
    $dir = legacy_project($cwd, 'apache');

    run_lenv(['rebuild', 'legacy.lndo.site', '--yes'], $cwd);
    $guide = file_get_contents($dir . '/.lando/docs/xdebug.md');

    assert_not_contains('__PROJECT_IDE_PATH__', $guide);
    assert_contains($dir, $guide);
});

test('layout: lenv rebuild always rewrites .lando/README.md, which belongs to Lenv', function () {
    $cwd = scratch_dir();
    run_lenv(['new', '--name=rw', '--yes'], $cwd);
    $dir = $cwd . '/rw.lndo.site';
    file_put_contents($dir . '/.lando/README.md', "edited\n");

    run_lenv(['rebuild', 'rw.lndo.site', '--yes'], $cwd);

    assert_not_contains('edited', file_get_contents($dir . '/.lando/README.md'));
});

test('layout: the answers only edit the .lando.yml; the examples in the project docs stay as written', function () {
    $cwd = scratch_dir();
    run_lenv(['new', '--name=doc', '--webserver=apache', '--xdebug=debug', '--php=8.1', '--yes'], $cwd);
    $docs = $cwd . '/doc.lndo.site/.lando';

    // The guides show example values; the project's own values belong in .lando.yml.
    assert_contains("  php: '8.3'\n  database: mariadb:11.4\n  via: nginx\n  xdebug: off\n", file_get_contents($docs . '/docs/environment.md'));
    assert_contains("# lenv-xdebug: off\n# lenv-xdebug: debug\n", file_get_contents($docs . '/docs/xdebug.md'));
    assert_contains("# lenv-xdebug: off     # default\n", file_get_contents($docs . '/README.md'));
    assert_contains("  php: '8.1'\n  database: mysql:8.0\n  via: apache\n  xdebug: debug\n", file_get_contents($cwd . '/doc.lndo.site/.lando.yml'));

    run_lenv(['new', '--name=fdoc', '--webserver=frankenphp', '--xdebug=debug', '--yes'], $cwd);
    assert_contains("# lenv-xdebug: off     # default\n", file_get_contents($cwd . '/fdoc.lndo.site/.lando/README.md'));
    assert_contains("# lenv-xdebug: debug\n", file_get_contents($cwd . '/fdoc.lndo.site/.lando.yml'));
});

test('layout: every relative link in the docs written into a project points at a file the project has', function () {
    $cwd = scratch_dir();
    run_lenv(['new', '--name=links', '--yes'], $cwd);
    [, $laravel] = new_laravel();

    foreach ([$cwd . '/links.lndo.site', $laravel] as $dir) {
        foreach (read_tree($dir) as $path => $content) {
            if (!str_ends_with($path, '.md')) {
                continue;
            }
            preg_match_all('/\]\(([^)#\s]+)(?:#[^)]*)?\)/', $content, $links);
            foreach ($links[1] as $link) {
                if (!preg_match('/^[a-z]+:/', $link)) {
                    assert_true(file_exists(dirname($dir . '/' . $path) . '/' . $link), "{$path} links to {$link}, which the project does not have");
                }
            }
        }
    }
});
