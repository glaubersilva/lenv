<?php
// Reading choices back from a .lando.yml, and the name rules.

foreach (fixture_cases() as $fixture => $case) {
    test("values: extract_lando_values reads the {$fixture} reference", function () use ($fixture, $case) {
        $lando  = file_get_contents(FIXTURE_DIR . "/{$fixture}/files/.lando.yml");
        $values = extract_lando_values($lando);

        assert_same($case['name'], $values['name']);
        foreach ($case['values'] as $key => $expected) {
            assert_same($expected, $values[$key], "{$key} in {$fixture}");
        }
    });
}

test('values: a .lando.yml without lenv settings falls back to the defaults', function () {
    $values = extract_lando_values("name: bare\nrecipe: wordpress\n");

    assert_same('bare', $values['name']);
    assert_same('8.3', $values['php']);
    assert_same('mysql:8.0', $values['database']);
    assert_same('apache', $values['via']);
    assert_same('off', $values['xdebug']);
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
