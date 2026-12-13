<?php
// Redis for Laravel: the recipe's cache service, and the app's cache and queue on it.

test('redis: a Laravel project has no Redis by default', function () {
    [, $dir] = new_laravel();
    $lando   = file_get_contents($dir . '/.lando.yml');

    assert_contains("# lenv-redis: no\n", $lando);
    assert_not_contains('cache: redis', $lando);
    assert_contains('if [ "no" = "yes" ]; then', file_get_contents($dir . '/.lando/laravel-env.sh'));
});

test('redis: with --redis=yes the recipe gets cache: redis and laravel-install points cache and queue at it', function () {
    [, $dir] = new_laravel(['--redis=yes']);
    $lando   = file_get_contents($dir . '/.lando.yml');
    $script  = file_get_contents($dir . '/.lando/laravel-env.sh');

    assert_contains("  database: postgres:16\n  cache: redis\n", $lando);
    assert_contains('if [ "yes" = "yes" ]; then', $script);
    assert_contains('set_env REDIS_HOST cache', $script);
    assert_contains('set_env CACHE_STORE redis', $script);
    assert_contains('set_env QUEUE_CONNECTION redis', $script);
});

test('redis: lenv update turns Redis off again', function () {
    [$cwd, $dir] = new_laravel(['--redis=yes']);

    run_lenv(['update', 'lara.lndo.site', '--redis=no', '--yes'], $cwd);

    assert_not_contains('cache: redis', file_get_contents($dir . '/.lando.yml'));
});

test('redis: WordPress does not offer Redis', function () {
    $result = run_lenv(['new', '--type=wordpress', '--name=w', '--redis=yes', '--yes'], scratch_dir());

    assert_same(1, $result['exit']);
    assert_contains('Option --redis does not apply to WordPress projects.', $result['output']);
});
