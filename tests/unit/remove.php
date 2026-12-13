<?php
// lenv remove: what it destroys, what it never touches, and when it stops instead of pretending.

/**
 * A project to remove, with a fake `lando` (and the always-present fake `docker`) to remove it with.
 */
function project_to_remove(string $name = 'gone'): array
{
    $cwd = scratch_dir();
    $bin = fake_bin(['lando']);
    $result = run_lenv(['new', "--name={$name}", '--yes'], $cwd, '', ['bin' => $bin]);
    assert_same(0, $result['exit'], $result['output']);

    return [$cwd, $cwd . "/{$name}.lndo.site", $bin];
}

test('remove: a symbolic link to a folder outside the project is removed, never followed', function () {
    [$cwd, $dir, $bin] = project_to_remove();
    $outside = scratch_dir();
    file_put_contents($outside . '/keep.txt', "mine\n");
    symlink($outside, $dir . '/linked-plugin');

    $result = run_lenv(['remove', 'gone.lndo.site', '--yes'], $cwd, '', ['bin' => $bin]);

    assert_same(0, $result['exit'], $result['output']);
    assert_true(is_file($outside . '/keep.txt'), 'the file outside the project must survive');
    assert_true(!file_exists($dir), 'the project folder should be gone');
});

test('remove: without lando it stops before deleting anything, and says how to go on', function () {
    $cwd = scratch_dir();
    run_lenv(['new', '--name=nolando', '--yes'], $cwd);

    $result = run_lenv(['remove', 'nolando.lndo.site', '--yes'], $cwd);

    assert_same(1, $result['exit'], $result['output']);
    assert_contains('lando was not found', $result['output']);
    assert_true(is_dir($cwd . '/nolando.lndo.site'), 'the folder is the only trace of the app: keep it');
    assert_not_contains('✔ lando destroy', $result['output']);
});

test('remove: it finds lando at ~/.lando/bin when the PATH does not have it', function () {
    $cwd  = scratch_dir();
    $home = scratch_dir();
    run_lenv(['new', '--name=homebin', '--yes'], $cwd);
    mkdir($home . '/.lando');
    rename(fake_bin(['lando']), $home . '/.lando/bin');

    $result = run_lenv(['remove', 'homebin.lndo.site', '--yes'], $cwd, '', ['home' => $home]);

    assert_same(0, $result['exit'], $result['output']);
    assert_contains('lando destroy -y', fake_bin_calls($home . '/.lando/bin'));
    assert_true(!file_exists($cwd . '/homebin.lndo.site'), 'the project folder should be gone');
});

test('remove: when lando destroy fails the folder stays', function () {
    [$cwd, $dir, $bin] = project_to_remove();
    file_put_contents($bin . '/lando.destroy.exit', '3');

    $result = run_lenv(['remove', 'gone.lndo.site', '--yes'], $cwd, '', ['bin' => $bin]);

    assert_same(1, $result['exit'], $result['output']);
    assert_contains('lando destroy failed (exit 3)', $result['output']);
    assert_true(is_dir($dir), 'the folder must stay when the app was not destroyed');
    assert_not_contains('docker volume', fake_bin_calls($bin));
});

test('remove: it removes what lando destroy leaves: volumes, built images and certificates of this app only', function () {
    [$cwd, $dir, $bin] = project_to_remove('my-app');
    $home = scratch_dir();
    mkdir($home . '/.lando/certs', 0755, true);
    foreach (['appserver.myapp.crt', 'appserver.myapp.key', 'appserver.myapp2.crt', 'LandoCA.crt'] as $file) {
        touch($home . '/.lando/certs/' . $file);
    }
    file_put_contents($bin . '/docker.volume.out', "myapp_home_mailhog\n");
    file_put_contents($bin . '/docker.images.out', "abc123\n");

    $result = run_lenv(['remove', 'my-app.lndo.site', '--yes'], $cwd, '', ['bin' => $bin, 'home' => $home]);
    $calls  = fake_bin_calls($bin);

    assert_same(0, $result['exit'], $result['output']);
    assert_contains("lando destroy -y\n", $calls);
    assert_contains('docker volume ls -q --filter label=com.docker.compose.project=myapp', $calls);
    assert_contains('docker volume rm -f myapp_home_mailhog', $calls);
    assert_contains('docker images -q --filter label=com.docker.compose.project=myapp', $calls);
    assert_contains('docker rmi -f abc123', $calls);
    $left = array_values(array_diff(scandir($home . '/.lando/certs'), ['.', '..']));
    sort($left);
    assert_same(['LandoCA.crt', 'appserver.myapp2.crt'], $left);
});

test('remove: it says what it is about to remove, with the Compose project name', function () {
    [$cwd, , $bin] = project_to_remove('my-app');

    $result = run_lenv(['remove', 'my-app.lndo.site'], $cwd, "\n", ['bin' => $bin]);

    assert_contains('volumes', $result['output']);
    assert_contains('images', $result['output']);
    assert_contains('certificates', $result['output']);
    assert_contains('myapp', $result['output']);
});

test('remove: a folder it could not delete completely is an error, not a check mark', function () {
    if (function_exists('posix_geteuid') && posix_geteuid() === 0) {
        return; // root deletes anything
    }

    [$cwd, $dir, $bin] = project_to_remove();
    mkdir($dir . '/vendor');
    touch($dir . '/vendor/owned-by-someone-else');
    chmod($dir . '/vendor', 0555);

    try {
        $result = run_lenv(['remove', 'gone.lndo.site', '--yes'], $cwd, '', ['bin' => $bin]);
    } finally {
        chmod($dir . '/vendor', 0755);
    }

    assert_same(1, $result['exit'], $result['output']);
    assert_contains('could not be deleted', $result['output']);
    assert_not_contains('deleted' . "\n\n", $result['output']);
    assert_not_contains('Warning', $result['output']);
});
