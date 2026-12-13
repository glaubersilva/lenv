<?php
// lenv new says how to keep Lenv's files out of git on this machine only (.git/info/exclude),
// with the list of what it wrote in the project root.

function exclude_line(string $output): string
{
    return preg_match("/printf '([^']*)' >> \\.git\\/info\\/exclude/", $output, $m) ? $m[1] : '';
}

test('git: a new Laravel project lists .lando.yml, .lando/ and the diagnostic pages in public/', function () {
    [, , $output] = new_laravel();

    assert_same('.lando.yml\n.lando/\npublic/lenv-phpinfo.php\npublic/lenv-xdebuginfo.php\n', exclude_line($output));
});

test('git: a new WordPress project lists the diagnostic pages too, and docker/ with FrankenPHP', function () {
    $apache = run_lenv(['new', '--name=gitwp', '--yes'], scratch_dir());
    assert_same('.lando.yml\n.lando/\nlenv-phpinfo.php\nlenv-xdebuginfo.php\n', exclude_line($apache['output']));

    $franken = run_lenv(['new', '--name=gitfk', '--webserver=frankenphp', '--yes'], scratch_dir());
    assert_same('.lando.yml\n.lando/\ndocker/\nlenv-phpinfo.php\nlenv-xdebuginfo.php\n', exclude_line($franken['output']));
});

test('git: an existing app lists what Lenv wrote, and leaves out the .lando.yml git already tracks', function () {
    $cwd = scratch_dir();
    existing_laravel_app($cwd, 'plain');
    assert_same('.lando.yml\n.lando/\npublic/lenv-phpinfo.php\npublic/lenv-xdebuginfo.php\n', exclude_line(new_existing($cwd, [], 'plain')['output']));

    existing_laravel_app($cwd, 'team', ['.lando.yml' => "name: team\n"]);
    assert_same('.lando/\npublic/lenv-phpinfo.php\npublic/lenv-xdebuginfo.php\n', exclude_line(new_existing($cwd, ['--replace-lando-file'], 'team')['output']));
});

test('git: the project README of each environment shows the line', function () {
    [, $laravel] = new_laravel();
    assert_contains("printf '.lando.yml\\n.lando/\\npublic/lenv-phpinfo.php\\npublic/lenv-xdebuginfo.php\\n' >> .git/info/exclude", file_get_contents($laravel . '/.lando/README.md'));

    $cwd = scratch_dir();
    run_lenv(['new', '--name=gitreadme', '--yes'], $cwd);
    assert_contains("printf '.lando.yml\\n.lando/\\nlenv-phpinfo.php\\nlenv-xdebuginfo.php\\n' >> .git/info/exclude", file_get_contents($cwd . '/gitreadme.lndo.site/.lando/README.md'));
});
