<?php
// Reverb for Laravel: the environment opens wss://reverb.<name>.lndo.site, laravel-install
// installs broadcasting.

test('reverb: off by default, with no reverb address nor tooling', function () {
    [, $dir] = new_laravel();
    $lando   = file_get_contents($dir . '/.lando.yml');

    assert_contains("# lenv-reverb: no\n", $lando);
    assert_not_contains('reverb.lara.lndo.site', $lando);
    assert_not_contains('reverb:start', $lando);
});

test('reverb: with apache, reverb.<name> goes to port 8080 of the appserver, and lando reverb starts it', function () {
    [, $dir, $output] = new_laravel(['--reverb=yes']);
    $lando = file_get_contents($dir . '/.lando.yml');

    assert_contains("proxy:\n  appserver:\n    - lara.lndo.site\n    - reverb.lara.lndo.site:8080\n", $lando);
    assert_contains("  reverb:\n    service: appserver\n", $lando);
    assert_contains('cmd: php artisan reverb:start --host=0.0.0.0 --port=8080', $lando);
    assert_contains('wss://reverb.lara.lndo.site', $output);
});

test('reverb: with nginx, the site stays on appserver_nginx and reverb.<name> on the appserver', function () {
    [, $dir] = new_laravel(['--reverb=yes', '--webserver=nginx']);

    assert_contains("proxy:\n  appserver_nginx:\n    - lara.lndo.site\n  appserver:\n    - reverb.lara.lndo.site:8080\n", file_get_contents($dir . '/.lando.yml'));
});

test('reverb: laravel-install installs broadcasting and points the browser at wss://reverb.<name>:443', function () {
    [, $dir] = new_laravel(['--reverb=yes']);
    $script  = file_get_contents($dir . '/.lando/laravel-install.sh');

    assert_contains('LENV_REVERB="yes"', $script);
    assert_contains('script -qec "php artisan install:broadcasting --reverb --no-interaction" /dev/null', $script);
    assert_contains('set_env VITE_REVERB_HOST reverb.lara.lndo.site', $script);
    assert_contains('set_env VITE_REVERB_PORT 443', $script);
    assert_contains('set_env REVERB_PORT 8080', $script);
});
