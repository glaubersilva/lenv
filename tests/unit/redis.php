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

// The drop-in stops WordPress when it cannot connect. Once the rebuild has removed the `cache`
// service, every page and every `lando wp` command fails, the documented clean-up included.
test('redis: lenv update says to take the drop-in away before the rebuild when Redis is turned off', function () {
    [$cwd] = new_wordpress(['--redis=yes']);

    $off = run_lenv(['update', 'wpr.lndo.site', '--redis=no', '--yes'], $cwd);
    assert_same(0, $off['exit'], $off['output']);
    assert_contains('lando wp plugin deactivate redis-cache', $off['output']);
    assert_contains('Before lando rebuild -y', $off['output']);
    assert_contains('wp-content/object-cache.php', $off['output']);

    $on = run_lenv(['update', 'wpr.lndo.site', '--redis=yes', '--yes'], $cwd);
    assert_not_contains('deactivate redis-cache', $on['output'], 'turning Redis on needs no warning');

    [$cwd] = new_wordpress([], 'wpr-plain');
    $other = run_lenv(['update', 'wpr-plain.lndo.site', '--db-tool=phpmyadmin', '--yes'], $cwd);
    assert_not_contains('deactivate redis-cache', $other['output'], 'a project without Redis needs no warning');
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
 * $failing lists the `wp` calls (as "plugin is-installed") that exit 1. A call given as a key
 * prints its value on stderr first: ['core is-installed' => 'Error: ...']. Returns [exit code,
 * output, the calls].
 */
function run_redis_enable(array $failing = []): array
{
    $bin   = scratch_dir();
    $cases = '';
    foreach ($failing as $key => $value) {
        [$call, $message] = is_int($key) ? [$value, ''] : [$key, $value];
        $cases .= '  *"' . $call . '"*) ' . ($message === '' ? '' : 'echo ' . escapeshellarg($message) . ' >&2; ') . "exit 1 ;;\n";
    }
    file_put_contents($bin . '/wp', "#!/bin/sh\necho \"\$*\" >> " . escapeshellarg($bin . '/calls.log') . "\ncase \"\$*\" in\n"
        . $cases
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

test('redis: redis-enable.sh stops before the plugin when WordPress is not installed', function () {
    [$exit, $output, $calls] = run_redis_enable(['core is-installed']);

    assert_same(1, $exit, $output);
    assert_contains('lando wp-install', $output);
    assert_not_contains('plugin', $calls);
    assert_not_contains('redis enable', $calls);
});

test('redis: redis-enable.sh writes nothing when there is no wp-config.php yet', function () {
    [$exit, $output, $calls] = run_redis_enable(['config path', 'core is-installed']);

    assert_same(1, $exit, $output);
    assert_not_contains('config set', $calls);
});

// `wp config create --force` (a second `lando wp-install`) rewrites wp-config.php without the two
// constants, and the drop-in of the first install is still there. It then connects to 127.0.0.1
// and stops WordPress, so every command that loads WordPress fails until the constants are back.
test('redis: redis-enable.sh writes the two constants before any command that loads WordPress', function () {
    [, , $calls] = run_redis_enable();

    $host = strpos($calls, 'config set WP_REDIS_HOST cache');
    $port = strpos($calls, 'config set WP_REDIS_PORT 6379 --raw');
    $load = strpos($calls, 'core is-installed');
    assert_true($host !== false && $port !== false && $load !== false, $calls);
    assert_true($host < $load && $port < $load, "the constants come before `wp core is-installed`:\n{$calls}");
});

test('redis: redis-enable.sh shows why WordPress did not load, and does not call that "not installed"', function () {
    [$exit, $output] = run_redis_enable(['core is-installed' => 'Error: Error establishing a Redis connection.']);

    assert_same(1, $exit, $output);
    assert_contains('Error establishing a Redis connection', $output);
    assert_not_contains('not installed yet', $output);
});

test('redis: lando wp-install writes the two constants right after wp-config.php, before WordPress loads', function () {
    foreach (['apache', 'nginx', 'frankenphp'] as $webserver) {
        [, $dir] = new_wordpress(['--redis=yes', "--webserver={$webserver}"], "wpc-{$webserver}");
        $lando   = file_get_contents($dir . '/.lando.yml');

        $create  = strpos($lando, 'wp config create');
        $host    = strpos($lando, '/usr/local/bin/wp config set WP_REDIS_HOST cache --allow-root --path=/app');
        $port    = strpos($lando, '/usr/local/bin/wp config set WP_REDIS_PORT 6379 --raw --allow-root --path=/app');
        $install = strpos($lando, 'wp core install');
        assert_true($host !== false && $port !== false, "{$webserver}: the two constants are set by wp-install");
        assert_true($create < $host && $host < $port && $port < $install, "{$webserver}: after `wp config create`, before `wp core install`");
    }

    [, $dir] = new_wordpress([], 'wpc-none');
    assert_not_contains('WP_REDIS_HOST', file_get_contents($dir . '/.lando.yml'), 'no Redis, no constants');
});
