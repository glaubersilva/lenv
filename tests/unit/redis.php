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

// WordPress: Lando's wordpress recipe ignores the `cache:` key, so Redis is a plain `cache`
// service, and `lando redis-enable` connects WordPress to it with the Redis Object Cache plugin.

function new_wordpress(array $options = [], string $name = 'wpr'): array
{
    $cwd    = scratch_dir();
    $result = run_lenv(array_merge(['new', "--name={$name}", '--yes'], $options), $cwd);

    return [$cwd, "{$cwd}/{$name}.lndo.site", $result['output']];
}

test('redis: a WordPress project has no Redis by default', function () {
    [, $dir] = new_wordpress();
    $lando   = file_get_contents($dir . '/.lando.yml');

    assert_contains("# lenv-redis: no\n", $lando);
    assert_not_contains('type: redis', $lando);
    assert_not_contains('redis-enable', $lando);
    assert_true(!file_exists($dir . '/.lando/redis-enable.sh'), 'the script is only for Redis projects');
});

test('redis: with --redis=yes WordPress gets a `cache` service, lando redis-enable, and wp-install runs it', function () {
    [, $dir] = new_wordpress(['--redis=yes']);
    $lando   = file_get_contents($dir . '/.lando.yml');

    assert_contains("# lenv-redis: yes\n", $lando);
    assert_contains("  cache:\n    type: redis\n", $lando);
    assert_contains("  redis-enable:\n    service: appserver\n", $lando);
    assert_contains('cmd: /bin/sh /app/.lando/redis-enable.sh', $lando);
    assert_contains('/bin/sh /app/.lando/redis-enable.sh || echo', $lando);
    assert_true(is_file($dir . '/.lando/redis-enable.sh'), 'the script is written');
});

test('redis: the cache service is in the Landofile of every webserver that has a Landofile of its own', function () {
    foreach (['apache', 'nginx', 'frankenphp'] as $webserver) {
        [, $dir] = new_wordpress(['--redis=yes', "--webserver={$webserver}"], "wpr-{$webserver}");
        $lando   = file_get_contents($dir . '/.lando.yml');

        assert_contains("  cache:\n    type: redis\n", $lando, $webserver);
        assert_contains('redis-enable:', $lando, $webserver);
    }
});

test('redis: lenv update turns Redis on and off again in a WordPress project, and the script goes with it', function () {
    [$cwd, $dir] = new_wordpress();

    run_lenv(['update', 'wpr.lndo.site', '--redis=yes', '--yes'], $cwd);
    assert_contains("  cache:\n    type: redis\n", file_get_contents($dir . '/.lando.yml'));
    assert_true(is_file($dir . '/.lando/redis-enable.sh'), 'the script is written on update');

    run_lenv(['update', 'wpr.lndo.site', '--redis=no', '--yes'], $cwd);
    $lando = file_get_contents($dir . '/.lando.yml');
    assert_not_contains('type: redis', $lando);
    assert_not_contains('redis-enable', $lando);
    assert_true(!file_exists($dir . '/.lando/redis-enable.sh'), 'the script is removed when Redis is turned off');
});

test('redis: a WordPress project saved before Redis existed reads as no Redis and updates cleanly', function () {
    [$cwd, $dir] = new_wordpress();
    file_put_contents($dir . '/.lando.yml', preg_replace('/^# lenv-redis:.*\n/m', '', file_get_contents($dir . '/.lando.yml')));

    $status = run_lenv(['status', 'wpr.lndo.site'], $cwd);
    assert_same(0, $status['exit'], $status['output']);
    assert_contains('Redis', $status['output']);

    run_lenv(['update', 'wpr.lndo.site', '--redis=yes', '--yes'], $cwd);
    assert_contains("# lenv-redis: yes\n", file_get_contents($dir . '/.lando.yml'));
});

/**
 * Run .lando/redis-enable.sh the way the container does, with a `wp` that logs its calls.
 * $failing lists the `wp` calls (as "plugin is-installed") that exit 1. Returns [exit code,
 * output, the calls].
 */
function run_redis_enable(array $failing = []): array
{
    $bin = scratch_dir();
    file_put_contents($bin . '/wp', "#!/bin/sh\necho \"\$*\" >> " . escapeshellarg($bin . '/calls.log') . "\ncase \"\$*\" in\n"
        . implode('', array_map(fn ($call) => '  *"' . $call . '"*) exit 1 ;;' . "\n", $failing))
        . "esac\nexit 0\n");
    chmod($bin . '/wp', 0755);

    $script = LENV_ROOT . '/environments/wordpress/templates/.lando/redis-enable.sh';
    exec('LENV_WP=' . escapeshellarg($bin . '/wp') . ' /bin/sh ' . escapeshellarg($script) . ' 2>&1', $output, $exit);

    return [$exit, implode("\n", $output), is_file($bin . '/calls.log') ? file_get_contents($bin . '/calls.log') : ''];
}

test('redis: redis-enable.sh points wp-config.php at the cache service, activates the plugin and enables the drop-in', function () {
    [$exit, $output, $calls] = run_redis_enable();

    assert_same(0, $exit, $output);
    assert_contains('--path=/app config set WP_REDIS_HOST cache', $calls);
    assert_contains('--path=/app config set WP_REDIS_PORT 6379 --raw', $calls);
    assert_contains('plugin activate redis-cache', $calls);
    assert_contains('redis enable', $calls);
    assert_not_contains('plugin install', $calls, 'an installed plugin is not downloaded again');
});

test('redis: redis-enable.sh downloads redis-cache only when it is not installed', function () {
    [$exit, $output, $calls] = run_redis_enable(['plugin is-installed']);

    assert_same(0, $exit, $output);
    assert_contains('plugin install redis-cache', $calls);
    assert_contains('plugin activate redis-cache', $calls);
});

test('redis: redis-enable.sh says what to run when the download fails, and fails', function () {
    [$exit, $output, $calls] = run_redis_enable(['plugin is-installed', 'plugin install']);

    assert_same(1, $exit, $output);
    assert_contains("lando redis-enable", $output);
    assert_not_contains('redis enable', $calls, 'no drop-in without the plugin');
});

test('redis: redis-enable.sh stops before touching anything when WordPress is not installed', function () {
    [$exit, $output, $calls] = run_redis_enable(['core is-installed']);

    assert_same(1, $exit, $output);
    assert_contains('lando wp-install', $output);
    assert_not_contains('config set', $calls);
});
