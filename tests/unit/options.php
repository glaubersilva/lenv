<?php
// Answers as command-line options: lenv new, update, rebuild and remove without a terminal.

function new_options_for(array $case): array
{
    $v = $case['values'];

    return [
        'new', '--type=wordpress', '--name=' . $case['name'], '--folder=' . $case['folder'],
        '--php=' . $v['php'], '--database=' . $v['database'], '--db-tool=' . $v['db-tool'], '--webserver=' . $v['webserver'],
        '--xdebug=' . $v['xdebug'], '--yes',
    ];
}

foreach (fixture_cases() as $fixture => $case) {
    test("options: lenv new with every answer as an option writes the {$fixture} snapshot", function () use ($fixture, $case) {
        $cwd    = scratch_dir();
        $result = run_lenv(new_options_for($case), $cwd);

        assert_same(0, $result['exit'], $result['output']);
        assert_matches_snapshot($fixture, $cwd . '/' . $case['folder']);
    });
}

test('options: lenv new --yes fills every unanswered question with its default', function () {
    $cwd    = scratch_dir();
    $result = run_lenv(['new', '--name=defaults', '--yes'], $cwd);

    assert_same(0, $result['exit'], $result['output']);
    $values = read_project_values(file_get_contents($cwd . '/defaults.lndo.site/.lando.yml'));
    assert_same(['type' => 'wordpress', 'name' => 'defaults', 'php' => '8.3', 'database' => 'mysql:8.0', 'db-tool' => 'adminer', 'webserver' => 'apache', 'redis' => 'no', 'xdebug' => 'off'], $values);
});

test('options: lenv new --yes without a name stops, because the name has no default', function () {
    $result = run_lenv(['new', '--yes'], scratch_dir());

    assert_same(1, $result['exit']);
    assert_contains('Project name is required.', $result['output']);
});

test('options: lenv new rejects an invalid option value like the prompt does', function () {
    $result = run_lenv(['new', '--name=bad', '--php=5.6', '--yes'], scratch_dir());

    assert_same(1, $result['exit']);
    assert_contains('Invalid PHP version', $result['output']);
});

test('options: lenv new rejects an unknown option', function () {
    $result = run_lenv(['new', '--name=x', '--colour=blue', '--yes'], scratch_dir());

    assert_same(1, $result['exit']);
    assert_contains('Unknown option: --colour', $result['output']);
});

test('options: lenv new rejects an unknown project type', function () {
    $result = run_lenv(['new', '--type=drupal', '--name=x', '--yes'], scratch_dir());

    assert_same(1, $result['exit']);
    assert_contains('Invalid project type', $result['output']);
});

test('options: an answer given as an option is not asked again', function () {
    $cwd = scratch_dir();
    // Only the folder, the database tool, Redis, the Xdebug question and the confirmation are left to the terminal.
    $result = run_lenv(['new', '--type=wordpress', '--name=mixed', '--php=8.1', '--database=mariadb:10.6', '--webserver=nginx'], $cwd, "\n\n\n\ny\n");

    assert_same(0, $result['exit'], $result['output']);
    assert_not_contains('PHP version [8.3]:', $result['output']);
    assert_contains('Folder name [mixed.lndo.site]:', $result['output']);
    $values = read_project_values(file_get_contents($cwd . '/mixed.lndo.site/.lando.yml'));
    assert_same('8.1', $values['php']);
    assert_same('nginx', $values['webserver']);
});

function new_project(string $cwd, array $extra = []): string
{
    $result = run_lenv(array_merge(['new', '--name=proj', '--yes'], $extra), $cwd);
    assert_same(0, $result['exit'], $result['output']);

    return $cwd . '/proj.lndo.site';
}

test('options: lenv update with options changes only what was asked', function () {
    $cwd = scratch_dir();
    $dir = new_project($cwd);

    $result = run_lenv(['update', 'proj.lndo.site', '--php=8.2', '--webserver=nginx', '--yes'], $cwd);

    assert_same(0, $result['exit'], $result['output']);
    $values = read_project_values(file_get_contents($dir . '/.lando.yml'));
    assert_same(['type' => 'wordpress', 'name' => 'proj', 'php' => '8.2', 'database' => 'mysql:8.0', 'db-tool' => 'adminer', 'webserver' => 'nginx', 'redis' => 'no', 'xdebug' => 'off'], $values);
});

test('options: lenv update --yes with no changes says so and keeps the file', function () {
    $cwd    = scratch_dir();
    $dir    = new_project($cwd);
    $before = file_get_contents($dir . '/.lando.yml');

    $result = run_lenv(['update', '--yes'], $dir);

    assert_same(0, $result['exit'], $result['output']);
    assert_contains('No changes made.', $result['output']);
    assert_same($before, file_get_contents($dir . '/.lando.yml'));
});

test('options: lenv rebuild --yes rewrites the templates and keeps README.md', function () {
    $cwd = scratch_dir();
    $dir = new_project($cwd);
    file_put_contents($dir . '/README.md', "my notes\n");
    file_put_contents($dir . '/.lando.yml', file_get_contents($dir . '/.lando.yml') . "# local edit\n");

    $result = run_lenv(['rebuild', 'proj.lndo.site', '--yes'], $cwd);

    assert_same(0, $result['exit'], $result['output']);
    assert_same("my notes\n", file_get_contents($dir . '/README.md'));
    assert_not_contains('# local edit', file_get_contents($dir . '/.lando.yml'));
});

test('options: lenv remove --yes deletes the project folder without asking', function () {
    $cwd = scratch_dir();
    $dir = new_project($cwd);

    $result = run_lenv(['remove', 'proj.lndo.site', '--yes'], $cwd, '', ['bin' => fake_bin(['lando'])]);

    assert_same(0, $result['exit'], $result['output']);
    assert_true(!is_dir($dir), 'project folder should be gone');
});

test('options: lenv remove without --yes keeps the folder when the answer is the default', function () {
    $cwd = scratch_dir();
    $dir = new_project($cwd);

    $result = run_lenv(['remove', 'proj.lndo.site'], $cwd, "\n");

    assert_same(1, $result['exit']);
    assert_true(is_dir($dir), 'project folder should still exist');
});
