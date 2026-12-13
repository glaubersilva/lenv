<?php
// Fast logic tests for Lenv. No Lando, no Docker, no Composer.
//
//   php tests/run.php                    run every test
//   php tests/run.php --filter=fixture   run the tests whose name contains "fixture"
//   php tests/run.php --update-snapshots rewrite tests/snapshots/ from the current output
//
// tests/fixtures/ is frozen: what Lenv wrote before the reorganization, the input of the
// migration tests. tests/snapshots/ is what Lenv writes now; rewrite it on purpose and review
// the diff.

require __DIR__ . '/lib.php';

$options         = getopt('', ['filter:', 'update-snapshots']);
$filter          = $options['filter'] ?? '';
$updateSnapshots = isset($options['update-snapshots']);

foreach (glob(__DIR__ . '/unit/*.php') as $file) {
    require $file;
}

exit(run_registered_tests($filter));
