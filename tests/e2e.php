<?php
// End-to-end diagnostic for lenv: creates real Lando environments, checks them and destroys them.
// It is slow and needs Docker and Lando. Nothing runs it automatically.
//
//   php tests/e2e.php smoke                       a quick check of the basics
//   php tests/e2e.php pairs                       every pair of option values at least once
//   php tests/e2e.php all                         every valid combination (many hours)
//   php tests/e2e.php --type=wordpress --php=8.3  every combination that matches the filter
//   php tests/e2e.php smoke --webserver=nginx     a ready-made set, filtered
//   php tests/e2e.php smoke --list                print the cases without running them
//   php tests/e2e.php --type=laravel --installer-args="--vue --pest --npm"
//                                                 options for lando laravel-install
//
// Projects live in a temporary folder and are named lenv-e2e-<n>. The run only ever touches
// what it created. Logs of failed cases stay in tests/e2e-logs/.

require __DIR__ . '/e2e/runner.php';

exit(e2e_main(array_slice($argv, 1)));
