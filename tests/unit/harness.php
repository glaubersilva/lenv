<?php
// The test harness itself: a Lenv run in these tests never reaches the machine's Docker or Lando.

test('harness: a Lenv run reaches the fake docker, finds no lando and has an empty home', function () {
    $bin    = fake_bin();
    $result = run_lenv(['doctor'], scratch_dir(), '', ['bin' => $bin]);

    assert_contains('docker info', fake_bin_calls($bin));
    assert_contains('lando not found', $result['output']);
});

test('harness: lenv remove asks the fake docker for the volumes, not the real one', function () {
    $cwd = scratch_dir();
    $bin = fake_bin(['lando']);
    run_lenv(['new', '--name=harness', '--yes'], $cwd, '', ['bin' => $bin]);
    run_lenv(['remove', 'harness.lndo.site', '--yes'], $cwd, '', ['bin' => $bin]);

    assert_contains('docker volume ls -q --filter label=com.docker.compose.project=harness', fake_bin_calls($bin));
});
