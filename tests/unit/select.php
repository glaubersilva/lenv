<?php
// The arrow-key list for questions with fixed options. It runs only on a terminal; without one
// (scripts, pipes, agents, these tests' run_lenv) the typed prompt stays.

/**
 * Run $php in a pseudo-terminal (the real `script`), typing $keys. Returns [exit code, output].
 */
function run_in_terminal(string $php, string $keys, float $wait = 0): array
{
    $file = scratch_dir() . '/run.php';
    file_put_contents($file, "<?php\nforeach (glob('" . LENV_ROOT . "/lib/*.php') as \$f) { require \$f; }\n" . $php);
    $run = escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($file);
    // $wait: seconds before typing, for a key that must arrive after the list is on the screen.
    $type = ($wait > 0 ? "sleep {$wait}; " : '') . 'printf %s ' . escapeshellarg($keys);
    exec('(' . $type . ') | /usr/bin/script -qec ' . escapeshellarg($run) . ' /dev/null 2>&1', $output, $exit);

    return [$exit, implode("\n", $output)];
}

const KEY_DOWN = "\e[B";
const KEY_UP   = "\e[A";

test('select: the list marks the highlighted option and the default', function () {
    $lines = select_lines('Database', ['postgres:16', 'mysql:8.0'], 1, 'postgres:16', 'default', []);

    assert_contains('Database', $lines[0]);
    assert_contains('postgres:16', $lines[1]);
    assert_contains('(default)', $lines[1]);
    assert_contains('❯', $lines[2]);
    assert_contains('mysql:8.0', $lines[2]);
    assert_not_contains('❯', $lines[1]);
});

test('select: an option with a description shows it next to the value', function () {
    $lines = select_lines('Project type', ['wordpress', 'laravel'], 0, 'wordpress', 'default', ['laravel' => 'Laravel PHP']);

    assert_contains('Laravel PHP', $lines[2]);
});

test('select: on a terminal, the arrows move and Enter chooses', function () {
    [$exit, $output] = run_in_terminal(
        'echo "\nCHOSEN=" . select_option("Database", ["postgres:16", "mysql:8.0", "mariadb:11.4"], "postgres:16") . "\n";',
        KEY_DOWN . KEY_DOWN . KEY_UP . "\r"
    );

    assert_same(0, $exit, $output);
    assert_contains('CHOSEN=mysql:8.0', $output);
});

test('select: on a terminal, Enter alone takes the default, where the list starts', function () {
    [, $output] = run_in_terminal(
        'echo "\nCHOSEN=" . select_option("Webserver", ["apache", "nginx"], "nginx") . "\n";',
        "\r"
    );

    assert_contains('CHOSEN=nginx', $output);
});

test('select: after choosing, the list gives way to one line with the answer', function () {
    [, $output] = run_in_terminal('select_option("Webserver", ["apache", "nginx"], "apache");', KEY_DOWN . "\r");

    assert_contains("Webserver: nginx", $output);
});

test('select: a yes/no question answers with the arrows, or with y and n', function () {
    [, $arrows] = run_in_terminal('echo "\nANSWER=" . (confirm("Proceed?") ? "yes" : "no") . "\n";', KEY_DOWN . "\r");
    assert_contains('ANSWER=no', $arrows);

    [, $typed] = run_in_terminal('echo "\nANSWER=" . (confirm("Proceed?", "n") ? "yes" : "no") . "\n";', 'y');
    assert_contains('ANSWER=yes', $typed);
});

test('select: Ctrl+C stops with Aborted', function () {
    // Ctrl+C typed while the list is on the screen, as a person would.
    [$exit, $output] = run_in_terminal('select_option("Webserver", ["apache", "nginx"], "apache"); echo "NOT REACHED";', "\x03", 1);

    assert_true($exit !== 0, 'a non-zero exit');
    assert_contains('Aborted', $output);
    assert_not_contains('NOT REACHED', $output);
});

test('select: lenv new on a terminal picks the project type with the arrows', function () {
    $cwd  = scratch_dir();
    $lenv = escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(LENV_ROOT . '/lenv') . ' new --name=picked --php=8.3 --database=postgres:16 --db-tool=adminer'
        . ' --webserver=apache --redis=no --reverb=no --vite-port=5173 --node=24 --xdebug=off';
    // The type list (down to Laravel, Enter), the folder (Enter for the default) and the confirmation (Enter: Yes).
    exec('cd ' . escapeshellarg($cwd) . ' && printf %s ' . escapeshellarg(KEY_DOWN . "\r\r\r") . ' | /usr/bin/script -qec ' . escapeshellarg($lenv) . ' /dev/null 2>&1', $output, $exit);

    assert_same(0, $exit, implode("\n", $output));
    assert_contains("# lenv-type: laravel\n", file_get_contents($cwd . '/picked.lndo.site/.lando.yml'));
});

test('select: a line wider than the terminal is cut, so the list redraws in place', function () {
    $lines = select_lines(str_repeat('Vite port ', 12), ['5173', '5174'], 0, '5173', 'default', [], 40);

    foreach ($lines as $line) {
        assert_true(mb_strlen(preg_replace('/\e\[[0-9;]*m/', '', $line)) <= 40, "at most 40 columns: {$line}");
    }
    assert_contains('…', $lines[0]);
});

test('select: lib/select.php needs no mbstring, which php-cli alone does not bring (Debian and Ubuntu ship it apart)', function () {
    $code = file_get_contents(LENV_ROOT . '/lib/select.php');
    assert_true(!preg_match('/\bmb_\w+\s*\(/', $code), 'no mb_* call in lib/select.php');

    // php -n loads no extension from the ini files: what a host with only php-cli has.
    $php = '$l = select_lines(str_repeat("Vite port… ", 12), ["5173", "5174"], 0, "5173", "default", [], 40); echo count($l), " ", preg_match_all("/./u", preg_replace("/\e\[[0-9;]*m/", "", $l[0]));';
    exec(escapeshellarg(PHP_BINARY) . ' -n -r ' . escapeshellarg('require "' . LENV_ROOT . '/lib/select.php"; ' . $php) . ' 2>&1', $out, $exit);
    assert_same(0, $exit, implode("\n", $out));
    assert_same('3 40', trim(implode("\n", $out)));
});
