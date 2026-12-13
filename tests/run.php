<?php
// Fast logic tests for lenv. No Lando, no Docker, no Composer.
//
//   php tests/run.php                    run every test
//   php tests/run.php --filter=fixture   run the tests whose name contains "fixture"
//   php tests/run.php --update-fixtures  rewrite tests/fixtures/ from the current output

require __DIR__ . '/lib.php';

$options        = getopt('', ['filter:', 'update-fixtures']);
$filter         = $options['filter'] ?? '';
$updateFixtures = isset($options['update-fixtures']);

foreach (glob(__DIR__ . '/unit/*.php') as $file) {
    require $file;
}

exit(run_registered_tests($filter));
