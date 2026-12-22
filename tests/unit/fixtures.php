<?php
// What `lenv new` writes for each webserver. tests/fixtures/<webserver>/ is what Lenv wrote
// before the reorganization (commit e475f01 plus the nginx and FrankenPHP fixes), frozen as the
// old format. tests/snapshots/<webserver>/ is what Lenv writes now.

function fixture_cases(): array
{
    return [
        'apache' => [
            'name'   => 'fx-apache',
            'folder' => 'fx-apache.lndo.site',
            // One answer per prompt, in order: the project type first. '' accepts the default.
            'stdin'  => ['', 'fx-apache', '', '8.3', 'mysql:8.0', '', 'apache', '', 'off', 'y'],
            'values' => ['php' => '8.3', 'database' => 'mysql:8.0', 'db-tool' => 'adminer', 'webserver' => 'apache', 'redis' => 'no', 'xdebug' => 'off'],
        ],
        'nginx' => [
            'name'   => 'local.fx-nginx',
            'folder' => 'nginx_site',
            'stdin'  => ['', 'local.fx-nginx', 'nginx_site', '8.2', 'mariadb:11.4', 'phpmyadmin', 'nginx', 'no', 'debug', 'y'],
            'values' => ['php' => '8.2', 'database' => 'mariadb:11.4', 'db-tool' => 'phpmyadmin', 'webserver' => 'nginx', 'redis' => 'no', 'xdebug' => 'debug'],
        ],
        'litespeed' => [
            'name'   => 'fx-litespeed',
            'folder' => 'fx-litespeed.lndo.site',
            'stdin'  => ['', 'fx-litespeed', '', '8.1', 'mysql:5.7', 'none', 'litespeed', 'y', '', 'off', 'y'],
            'values' => ['php' => '8.1', 'database' => 'mysql:5.7', 'db-tool' => 'none', 'webserver' => 'litespeed', 'redis' => 'no', 'xdebug' => 'off'],
        ],
        'frankenphp' => [
            'name'   => 'fx-frankenphp',
            'folder' => 'fx-frankenphp.lndo.site',
            'stdin'  => ['', 'fx-frankenphp', '', '8.2', 'mariadb:10.6', '', 'frankenphp', '', 'debug', 'y'],
            'values' => ['php' => '8.2', 'database' => 'mariadb:10.6', 'db-tool' => 'adminer', 'webserver' => 'frankenphp', 'redis' => 'no', 'xdebug' => 'debug'],
        ],
    ];
}

foreach (fixture_cases() as $fixture => $case) {
    test("snapshot: lenv new answered on the terminal writes the {$fixture} snapshot", function () use ($fixture, $case) {
        $cwd    = scratch_dir();
        $result = run_lenv(['new'], $cwd, implode("\n", $case['stdin']) . "\n");

        assert_same(0, $result['exit'], $result['output']);
        assert_matches_snapshot($fixture, $cwd . '/' . $case['folder'], $result['output']);
    });
}
