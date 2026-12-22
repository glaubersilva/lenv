<?php
// Reading choices back from a .lando.yml, and the name rules.

foreach (fixture_cases() as $fixture => $case) {
    test("values: read_project_values reads the {$fixture} reference, written before Lenv saved its choices", function () use ($fixture, $case) {
        $lando  = file_get_contents(FIXTURE_DIR . "/{$fixture}/files/.lando.yml");
        $values = read_project_values($lando);

        assert_same('wordpress', $values['type']);

        assert_same($case['name'], $values['name']);
        foreach ($case['values'] as $key => $expected) {
            // Every project of the old format has phpMyAdmin, whatever the case creates today.
            assert_same($key === 'db-tool' ? 'phpmyadmin' : $expected, $values[$key], "{$key} in {$fixture}");
        }
    });
}

test('values: a .lando.yml without Lenv settings falls back to the defaults', function () {
    $values = read_project_values("name: bare\nrecipe: wordpress\n");

    // No phpMyAdmin service in the file: no database tool.
    assert_same(['type' => 'wordpress', 'name' => 'bare', 'php' => '8.3', 'database' => 'mysql:8.0', 'db-tool' => 'none', 'webserver' => 'apache', 'redis' => 'no', 'xdebug' => 'off'], $values);
});

test('values: project names allow lowercase letters, digits, dots and hyphens', function () {
    foreach (['mysite', 'my-site', 'local.mysite', 'a1.b2-c3'] as $name) {
        assert_true(validate_project_name($name), "{$name} should be valid");
    }
    foreach (['', 'MySite', '-site', 'site-', '.site', 'site.', 'my_site', 'my site', 'a..b'] as $name) {
        assert_true(!validate_project_name($name), "{$name} should be invalid");
    }
});

test('values: folder names reject paths and parent references', function () {
    foreach (['mysite.lndo.site', 'my_site', 'a-b.c'] as $name) {
        assert_true((bool) validate_folder_name($name), "{$name} should be valid");
    }
    foreach (['', 'a/b', 'a\\b', '..', 'a..b', 'My', 'a b'] as $name) {
        assert_true(!validate_folder_name($name), "{$name} should be invalid");
    }
});
