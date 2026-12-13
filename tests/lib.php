<?php
// Shared helpers for tests/run.php: a tiny test runner, and helpers to run lenv in a scratch folder.

define('LENV_ROOT', dirname(__DIR__));
define('FIXTURE_DIR', __DIR__ . '/fixtures');
define('SNAPSHOT_DIR', __DIR__ . '/snapshots');

// The project folder path changes on every run; fixtures and snapshots store this marker instead.
define('FIXTURE_DIR_MARKER', '__FIXTURE_PROJECT_DIR__');

$GLOBALS['lenv_tests'] = [];

function test(string $name, callable $body): void
{
    $GLOBALS['lenv_tests'][$name] = $body;
}

final class TestFailure extends Exception
{
}

function fail(string $message): void
{
    throw new TestFailure($message);
}

function assert_true(bool $condition, string $message = 'expected true'): void
{
    if (!$condition) {
        fail($message);
    }
}

function assert_same(mixed $expected, mixed $actual, string $message = ''): void
{
    if ($expected === $actual) {
        return;
    }

    $prefix = $message !== '' ? $message . "\n" : '';
    fail($prefix . "expected: " . var_export($expected, true) . "\nactual:   " . var_export($actual, true));
}

function assert_contains(string $needle, string $haystack, string $message = ''): void
{
    if (!str_contains($haystack, $needle)) {
        fail(($message !== '' ? $message . "\n" : '') . "expected to find: {$needle}\nin:\n{$haystack}");
    }
}

function assert_not_contains(string $needle, string $haystack, string $message = ''): void
{
    if (str_contains($haystack, $needle)) {
        fail(($message !== '' ? $message . "\n" : '') . "did not expect to find: {$needle}\nin:\n{$haystack}");
    }
}

function run_registered_tests(string $filter): int
{
    $passed = 0;
    $failed = [];

    foreach ($GLOBALS['lenv_tests'] as $name => $body) {
        if ($filter !== '' && !str_contains($name, $filter)) {
            continue;
        }

        try {
            $body();
            $passed++;
            echo "  ✔ {$name}\n";
        } catch (Throwable $e) {
            $failed[$name] = $e;
            echo "  ✖ {$name}\n";
        }
    }

    foreach ($failed as $name => $e) {
        echo "\n--- {$name}\n";
        echo ($e instanceof TestFailure ? '' : get_class($e) . ': ') . $e->getMessage() . "\n";
        if (!$e instanceof TestFailure) {
            echo $e->getTraceAsString() . "\n";
        }
    }

    echo "\n{$passed} passed, " . count($failed) . " failed\n";

    return $failed === [] ? 0 : 1;
}

function scratch_dir(): string
{
    $dir = sys_get_temp_dir() . '/lenv-test-' . bin2hex(random_bytes(4));
    mkdir($dir, 0755, true);
    register_shutdown_function(fn () => delete_tree($dir));

    return realpath($dir);
}

function delete_tree(string $dir): void
{
    if (!is_dir($dir)) {
        return;
    }

    $items = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS),
        RecursiveIteratorIterator::CHILD_FIRST
    );
    foreach ($items as $item) {
        $item->isDir() && !$item->isLink() ? rmdir($item->getPathname()) : unlink($item->getPathname());
    }
    rmdir($dir);
}

/**
 * PATH without any folder that holds a `lando` binary, so a test never reaches a real Lando app.
 */
function path_without_lando(): string
{
    $parts = array_filter(
        explode(PATH_SEPARATOR, (string) getenv('PATH')),
        fn ($dir) => $dir !== '' && !is_file($dir . '/lando')
    );

    return implode(PATH_SEPARATOR, $parts);
}

/**
 * Run the lenv executable. Returns ['exit' => int, 'output' => stdout + stderr].
 */
function run_lenv(array $args, string $cwd, string $stdin = ''): array
{
    $cmd = array_merge([PHP_BINARY, LENV_ROOT . '/lenv'], $args);
    $env = ['PATH' => path_without_lando(), 'HOME' => (string) getenv('HOME')];

    $process = proc_open($cmd, [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['redirect', 1]], $pipes, $cwd, $env);
    fwrite($pipes[0], $stdin);
    fclose($pipes[0]);
    $output = stream_get_contents($pipes[1]);
    fclose($pipes[1]);
    $exit = proc_close($process);

    return ['exit' => $exit, 'output' => $output];
}

/**
 * Every file under $dir, as [relative path => content], sorted by path.
 */
function read_tree(string $dir): array
{
    $files = [];
    $items = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS));
    foreach ($items as $item) {
        if ($item->isFile()) {
            $files[substr($item->getPathname(), strlen($dir) + 1)] = file_get_contents($item->getPathname());
        }
    }
    ksort($files);

    return $files;
}

function normalize_project_dir(array $files, string $projectDir): array
{
    return array_map(fn ($content) => str_replace($projectDir, FIXTURE_DIR_MARKER, $content), $files);
}

/**
 * Compare a generated project folder with tests/snapshots/<name>/files (and the terminal output
 * with transcript.txt), or rewrite the snapshot when tests run with --update-snapshots.
 */
function assert_matches_snapshot(string $snapshot, string $projectDir, ?string $transcript = null): void
{
    $snapshotDir = SNAPSHOT_DIR . '/' . $snapshot;
    $actual      = normalize_project_dir(read_tree($projectDir), $projectDir);

    if ($GLOBALS['updateSnapshots'] ?? false) {
        delete_tree($snapshotDir . '/files');
        foreach ($actual as $path => $content) {
            $target = $snapshotDir . '/files/' . $path;
            if (!is_dir(dirname($target))) {
                mkdir(dirname($target), 0755, true);
            }
            file_put_contents($target, $content);
        }
        if ($transcript !== null) {
            file_put_contents($snapshotDir . '/transcript.txt', $transcript);
        }

        return;
    }

    $expected = read_tree($snapshotDir . '/files');
    assert_same(array_keys($expected), array_keys($actual), "file list differs from snapshot {$snapshot}");

    foreach ($expected as $path => $content) {
        if ($content !== $actual[$path]) {
            fail("{$snapshot}/{$path} differs from the snapshot:\n" . first_difference($content, $actual[$path]));
        }
    }

    if ($transcript !== null) {
        $expectedTranscript = file_get_contents($snapshotDir . '/transcript.txt');
        if ($expectedTranscript !== $transcript) {
            fail("{$snapshot} transcript differs from the snapshot:\n" . first_difference($expectedTranscript, $transcript));
        }
    }
}

function first_difference(string $expected, string $actual): string
{
    $e = explode("\n", $expected);
    $a = explode("\n", $actual);
    $max = max(count($e), count($a));
    for ($i = 0; $i < $max; $i++) {
        if (($e[$i] ?? null) !== ($a[$i] ?? null)) {
            return 'line ' . ($i + 1) . ":\n  expected: " . var_export($e[$i] ?? null, true) . "\n  actual:   " . var_export($a[$i] ?? null, true);
        }
    }

    return '(no line difference; trailing bytes differ)';
}

// The lenv functions, for unit tests that call them directly.
foreach (glob(LENV_ROOT . '/lib/*.php') as $file) {
    require_once $file;
}

