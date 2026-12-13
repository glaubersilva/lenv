<?php
// The generic part of tests/e2e.php: finding Lando, building the case list, running each step,
// cleaning up and printing the result table. Environment-specific checks live in the
// environment's e2e file.

require __DIR__ . '/http.php';

define('E2E_ROOT', dirname(__DIR__, 2));

// The Lenv code itself: the e2e reads environments and their options from the definitions.
foreach (glob(E2E_ROOT . '/lib/*.php') as $file) {
    require_once $file;
}
define('E2E_PREFIX', 'lenv-e2e-');

final class E2eFailure extends Exception
{
}

final class E2eContext
{
    public string $name;
    public string $folder;
    public string $dir;
    public string $log;
    public ?string $installerArgs = null;

    public function __construct(public string $workspace, public array $case, public array $spec, int $index, string $logDir)
    {
        $this->name   = E2E_PREFIX . $index;
        $this->folder = $this->name . '.lndo.site';
        $this->dir    = $workspace . '/' . $this->folder;
        $this->log    = $logDir . '/' . $index . '-' . case_label($case, '_') . '.log';
    }

    public function host(string $subdomain = ''): string
    {
        return ($subdomain !== '' ? $subdomain . '.' : '') . $this->name . '.lndo.site';
    }
}

/** The step names of a regular case and of a migration case, in order. */
function e2e_steps(array $case): array
{
    if (isset($case['migrate-from'])) {
        return ['create', 'start', 'install', 'old-urls', 'rebuild', 'site', 'email', 'db-tool', 'gone', 'files', 'update', 'destroy'];
    }

    $extra = array_keys(e2e_spec($case['type'])['extra_steps'] ?? []);

    return array_merge(['create', 'start', 'install', 'site', 'email', 'db-tool'], $extra, ['status', 'xdebug', 'update', 'destroy']);
}

function e2e_main(array $argv): int
{
    [$set, $filter, $flags] = e2e_parse_args($argv);

    $cases = e2e_build_cases($set, $filter);
    if ($cases === []) {
        echo "No case matches.\n";
        return 1;
    }

    if (isset($flags['list'])) {
        foreach ($cases as $i => $case) {
            echo str_pad((string) ($i + 1), 4) . case_label($case) . "\n";
        }
        echo count($cases) . " case(s)\n";
        return 0;
    }

    $lando = e2e_find_lando();

    $workspace = sys_get_temp_dir() . '/' . E2E_PREFIX . date('Ymd-His');
    $logDir    = E2E_ROOT . '/tests/e2e-logs/' . date('Ymd-His');
    mkdir($workspace, 0755, true);
    mkdir($logDir, 0755, true);
    $workspace = realpath($workspace);

    e2e_say('Lando: ' . $lando);
    e2e_say('Workspace: ' . $workspace);
    e2e_say(count($cases) . ' case(s)');

    $results = [];
    $seen    = [];
    foreach ($cases as $i => $case) {
        $ctx = new E2eContext($workspace, $case, e2e_spec($case['type']), $i + 1, $logDir);
        $ctx->installerArgs = $flags['installer-args'] ?? null;
        // Xdebug and "change an option" run once per webserver of each environment.
        $groupKey = $case['type'] . '/' . ($case['webserver'] ?? '-');
        $once     = !isset($seen[$groupKey]);
        $seen[$groupKey] = true;

        $results[] = ['case' => $case, 'steps' => e2e_run_case($ctx, $once), 'log' => $ctx->log];
    }

    @rmdir($workspace);
    e2e_print_table($results);

    $failed = 0;
    foreach ($results as $result) {
        if (in_array('fail', $result['steps'], true)) {
            $failed++;
        } else {
            @unlink($result['log']);
        }
    }
    @rmdir($logDir);

    echo "\n" . (count($results) - $failed) . ' passed, ' . $failed . " failed\n";
    if ($failed > 0) {
        echo "Logs of the failed cases: {$logDir}\n";
    }

    return $failed === 0 ? 0 : 1;
}

function e2e_parse_args(array $argv): array
{
    $set    = null;
    $filter = [];
    $flags  = [];

    foreach ($argv as $arg) {
        if (in_array($arg, ['smoke', 'pairs', 'all'], true)) {
            $set = $arg;
        } elseif ($arg === '--list') {
            $flags['list'] = true;
        } elseif (str_starts_with($arg, '--installer-args=')) {
            $flags['installer-args'] = substr($arg, strlen('--installer-args='));
        } elseif (preg_match('/^--([a-z-]+)=(.*)$/', $arg, $m)) {
            $filter[$m[1]] = $m[2];
        } else {
            fwrite(STDERR, "Unknown argument: {$arg}\n");
            exit(2);
        }
    }

    if ($set === null && $filter === []) {
        fwrite(STDERR, "Name a set (smoke, pairs, all) or pass a filter such as --type=wordpress.\n");
        exit(2);
    }

    return [$set ?? 'all', $filter, $flags];
}

/**
 * The cases of a set, narrowed by the filter. Every environment contributes its own.
 */
function e2e_build_cases(string $set, array $filter): array
{
    $cases = [];
    foreach (e2e_environment_types() as $type) {
        if (isset($filter['type']) && $filter['type'] !== $type) {
            continue;
        }

        $spec = e2e_spec($type);
        $typeCases = match ($set) {
            'smoke' => $spec['smoke'],
            'pairs' => e2e_pairwise(e2e_all_combinations($type)),
            'all'   => e2e_all_combinations($type),
        };

        // The migration cases start from a .lando.yml in the format of an older Lenv.
        if (array_diff(array_keys($filter), ['type']) === []) {
            foreach ($spec['migrations'] ?? [] as $migration) {
                $typeCases[] = $migration;
            }
        }

        foreach ($typeCases as $case) {
            $case = ['type' => $type] + $case;
            foreach ($filter as $key => $value) {
                if ($key !== 'type' && ($case[$key] ?? null) !== $value) {
                    continue 2;
                }
            }
            $cases[] = $case;
        }
    }

    return $cases;
}

/**
 * Every valid combination of an environment's answers, built from its definition: the options
 * of each question (which may depend on earlier answers), minus the e2e exclusions, filtered by
 * the environment's rules. Questions the e2e file lists as `fixed` keep their default.
 */
function e2e_all_combinations(string $type): array
{
    $env  = load_environment($type);
    $spec = e2e_spec($type);

    $combos = [[]];
    foreach (array_keys(environment_questions($env)) as $key) {
        if (in_array($key, $spec['fixed'] ?? [], true)) {
            continue;
        }

        $next = [];
        foreach ($combos as $combo) {
            $options = environment_questions($env, $combo)[$key]['options'];
            foreach (array_diff($options, $spec['exclude'][$key] ?? []) as $value) {
                $next[] = $combo + [$key => $value];
            }
        }
        $combos = $next;
    }

    return array_values(array_filter($combos, fn ($combo) => environment_values_valid($env, $combo)));
}

/**
 * A small set where every pair of values of two different options appears at least once.
 * Greedy and deterministic: each new case covers as many uncovered pairs as possible.
 */
function e2e_pairwise(array $all): array
{
    $keys = array_keys($all[0] ?? []);

    $pairsOf = function (array $case) use ($keys): array {
        $pairs = [];
        foreach ($keys as $i => $a) {
            foreach (array_slice($keys, $i + 1) as $b) {
                $pairs[] = "{$a}={$case[$a]}|{$b}={$case[$b]}";
            }
        }
        return $pairs;
    };

    $uncovered = [];
    foreach ($all as $case) {
        foreach ($pairsOf($case) as $pair) {
            $uncovered[$pair] = true;
        }
    }

    $chosen = [];
    while ($uncovered !== []) {
        $best      = null;
        $bestCount = 0;
        foreach ($all as $case) {
            $count = count(array_filter($pairsOf($case), fn ($p) => isset($uncovered[$p])));
            if ($count > $bestCount) {
                $best      = $case;
                $bestCount = $count;
            }
        }
        foreach ($pairsOf($best) as $pair) {
            unset($uncovered[$pair]);
        }
        $chosen[] = $best;
    }

    return $chosen;
}

function case_label(array $case, string $glue = ' '): string
{
    return implode($glue, array_map(fn ($v) => str_replace(':', '', (string) $v), array_values($case)));
}

/**
 * The lando executable, from PATH or ~/.lando/bin (which then joins the PATH of this run).
 */
function e2e_find_lando(): string
{
    if (!ensure_lando_in_path()) {
        fwrite(STDERR, "lando not found in PATH nor at ~/.lando/bin/lando\n");
        exit(2);
    }

    return trim((string) shell_exec('command -v lando'));
}

function e2e_say(string $message): void
{
    echo '[' . date('H:i:s') . "] {$message}\n";
}

/**
 * Run a shell command, append its output to the case log, and return [exit code, output].
 */
function e2e_exec(E2eContext $ctx, string $command, string $cwd, int $timeout = 600): array
{
    $line = "\n\$ (cd {$cwd}) {$command}\n";
    file_put_contents($ctx->log, $line, FILE_APPEND);

    $process = proc_open(
        'timeout -k 20 ' . $timeout . ' ' . $command . ' 2>&1',
        [0 => ['file', '/dev/null', 'r'], 1 => ['pipe', 'w']],
        $pipes,
        $cwd
    );
    $output = stream_get_contents($pipes[1]);
    fclose($pipes[1]);
    $exit = proc_close($process);

    file_put_contents($ctx->log, $output . "[exit {$exit}]\n", FILE_APPEND);

    return [$exit, $output];
}

/**
 * Start a long-running command (e.g. the Vite dev server) with its output in the case log.
 */
function e2e_background(E2eContext $ctx, string $command, string $cwd)
{
    file_put_contents($ctx->log, "\n\$ (cd {$cwd}) {$command} &\n", FILE_APPEND);

    return proc_open(
        'exec ' . $command,
        [0 => ['file', '/dev/null', 'r'], 1 => ['file', $ctx->log, 'a'], 2 => ['file', $ctx->log, 'a']],
        $pipes,
        $cwd
    );
}

function e2e_stop_background($process): void
{
    if (is_resource($process)) {
        proc_terminate($process);
        proc_close($process);
    }
}

function e2e_must(E2eContext $ctx, string $command, string $cwd, int $timeout = 600): string
{
    [$exit, $output] = e2e_exec($ctx, $command, $cwd, $timeout);
    if ($exit !== 0) {
        throw new E2eFailure("exit {$exit}: {$command}\n" . e2e_tail($output));
    }

    return $output;
}

function e2e_tail(string $output, int $lines = 15): string
{
    return implode("\n", array_slice(explode("\n", rtrim($output)), -$lines));
}

function e2e_lenv(E2eContext $ctx, array $args, int $timeout = 300): string
{
    $command = escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(E2E_ROOT . '/lenv') . ' ' . implode(' ', array_map('escapeshellarg', $args));

    return e2e_must($ctx, $command, $ctx->workspace, $timeout);
}

function e2e_lando(E2eContext $ctx, string $args, int $timeout = 900): string
{
    return e2e_must($ctx, 'lando ' . $args, $ctx->dir, $timeout);
}

function e2e_log(E2eContext $ctx, string $message): void
{
    file_put_contents($ctx->log, "\n# {$message}\n", FILE_APPEND);
}

/**
 * Poll $check until it returns true or $seconds pass. $check may throw E2eFailure to explain.
 */
function e2e_wait(int $seconds, callable $check, string $what): void
{
    $deadline = time() + $seconds;
    $last     = '';
    do {
        try {
            if ($check()) {
                return;
            }
        } catch (E2eFailure $e) {
            $last = $e->getMessage();
        }
        sleep(3);
    } while (time() < $deadline);

    throw new E2eFailure("timed out after {$seconds}s waiting for {$what}" . ($last !== '' ? ": {$last}" : ''));
}

function e2e_run_case(E2eContext $ctx, bool $once): array
{
    $steps = array_fill_keys(e2e_steps($ctx->case), '-');
    e2e_say('▶ ' . $ctx->name . ': ' . case_label($ctx->case));
    file_put_contents($ctx->log, '# ' . case_label($ctx->case) . "\n");

    e2e_cleanup_leftovers($ctx);

    $plan = isset($ctx->case['migrate-from']) ? e2e_migration_plan($ctx) : [
        'create'  => fn () => e2e_step_create($ctx),
        'start'   => fn () => e2e_step_start($ctx),
        'install' => fn () => ($ctx->spec['install'])($ctx),
        'site'    => fn () => ($ctx->spec['check_site'])($ctx),
        'email'   => fn () => e2e_step_email($ctx),
        'db-tool' => fn () => e2e_step_db_tool($ctx),
    ] + array_map(fn ($step) => fn () => $step($ctx), $ctx->spec['extra_steps'] ?? []) + [
        'status'  => fn () => e2e_step_status($ctx),
        'xdebug'  => $once ? fn () => e2e_step_xdebug($ctx) : null,
        'update'  => $once ? fn () => e2e_step_update($ctx) : null,
    ];

    if (function_exists('pcntl_async_signals')) {
        pcntl_async_signals(true);
        $onSignal = function () use ($ctx) {
            e2e_say('interrupted, cleaning up ' . $ctx->name);
            e2e_destroy($ctx);
            exit(130);
        };
        pcntl_signal(SIGINT, $onSignal);
        pcntl_signal(SIGTERM, $onSignal);
    }

    foreach ($plan as $step => $run) {
        if ($run === null) {
            $steps[$step] = '·';
            continue;
        }

        $started = time();
        try {
            // A step that returns false does not apply to this case (e.g. Redis when it is off).
            if ($run() === false) {
                $steps[$step] = '·';
                continue;
            }
            $steps[$step] = 'ok';
            e2e_say("  ✔ {$step} (" . (time() - $started) . 's)');
        } catch (Throwable $e) {
            $steps[$step] = 'fail';
            e2e_log($ctx, "FAILED {$step}: " . $e->getMessage());
            e2e_say("  ✖ {$step}: " . strtok($e->getMessage(), "\n"));
            break;
        }
    }

    try {
        e2e_step_destroy($ctx);
        $steps['destroy'] = 'ok';
        e2e_say('  ✔ destroy');
    } catch (Throwable $e) {
        $steps['destroy'] = 'fail';
        e2e_log($ctx, 'FAILED destroy: ' . $e->getMessage());
        e2e_say('  ✖ destroy: ' . strtok($e->getMessage(), "\n"));
        e2e_destroy($ctx);
    }

    return $steps;
}

// ---------------------------------------------------------------------------------------------
// Generic steps

function e2e_step_create(E2eContext $ctx): void
{
    $args = ['new', '--type=' . $ctx->case['type'], '--name=' . $ctx->name, '--folder=' . $ctx->folder, '--yes'];
    foreach ($ctx->case as $key => $value) {
        if ($key !== 'type') {
            $args[] = "--{$key}={$value}";
        }
    }
    e2e_lenv($ctx, $args);

    foreach ($ctx->spec['expected_files']($ctx) as $file) {
        if (!file_exists($ctx->dir . '/' . $file)) {
            throw new E2eFailure("missing {$file} after lenv new");
        }
    }
}

function e2e_step_start(E2eContext $ctx): void
{
    [$exit, $output] = e2e_exec($ctx, 'lando start', $ctx->dir, 1500);
    if ($exit === 0) {
        return;
    }

    // Docker can be slow on a first pull; lando start is the one step tried twice.
    e2e_log($ctx, 'lando start failed, trying once more');
    e2e_lando($ctx, 'start', 1500);
}

function e2e_step_email(E2eContext $ctx): void
{
    $ui = http_request(e2e_mail_url($ctx) . '/');
    if ($ui['status'] !== 200) {
        throw new E2eFailure('the mail catcher at ' . e2e_mail_url($ctx) . " returned {$ui['status']} {$ui['error']}");
    }

    $subject = 'lenv-e2e ' . bin2hex(random_bytes(4));
    ($ctx->spec['send_email'])($ctx, $subject);
    e2e_wait(60, fn () => e2e_mail_has($ctx, $subject), "the email '{$subject}' in the mail catcher");

    foreach ($ctx->spec['extra_email_checks'] ?? [] as $check) {
        $check($ctx);
    }
}

/**
 * The mail catcher answers on mail.<project>.lndo.site, whatever the tool (decision 1 of the plan).
 */
/**
 * The diagnostic pages answer through the webserver: Lando's LANDO=ON reaches the PHP that serves
 * them, so their guard lets them through.
 */
function e2e_check_diagnostic_pages(E2eContext $ctx): void
{
    $url     = 'https://' . $ctx->host();
    $phpinfo = http_request($url . '/lenv-phpinfo.php');
    if ($phpinfo['status'] !== 200 || !str_contains($phpinfo['body'], 'PHP Version')) {
        throw new E2eFailure("{$url}/lenv-phpinfo.php returned {$phpinfo['status']} without phpinfo()");
    }
    $xdebug = http_request($url . '/lenv-xdebuginfo.php');
    if ($xdebug['status'] !== 200 || !str_contains($xdebug['body'], 'Xdebug')) {
        throw new E2eFailure("{$url}/lenv-xdebuginfo.php returned {$xdebug['status']} without the Xdebug page");
    }
}

function e2e_mail_url(E2eContext $ctx): string
{
    return 'http://' . $ctx->host('mail');
}

/**
 * True when the project's Mailpit finds a message matching $needle (Mailpit's search API).
 */
function e2e_mail_has(E2eContext $ctx, string $needle): bool
{
    $response = http_request(e2e_mail_url($ctx) . '/api/v1/search?query=' . rawurlencode('"' . $needle . '"'));
    if ($response['status'] !== 200) {
        throw new E2eFailure("Mailpit search API returned {$response['status']} {$response['error']}");
    }

    $json = json_decode($response['body'], true);
    if (!is_array($json) || !isset($json['messages']) || !is_array($json['messages'])) {
        throw new E2eFailure('the mail API did not answer like Mailpit: ' . substr($response['body'], 0, 200));
    }

    return count($json['messages']) > 0;
}

function e2e_step_db_tool(E2eContext $ctx): void
{
    $tool = ($ctx->spec['db_tool'])($ctx);
    e2e_check_db_tool($ctx, $tool);
}

/**
 * Log in to the database tool of the project and confirm it shows the app database. The tool
 * answers on db.<project>.lndo.site whatever it is (decision 1 of the plan); with `none` that
 * address must not exist.
 */
function e2e_check_db_tool(E2eContext $ctx, array $tool): void
{
    $url = 'http://' . $ctx->host($tool['subdomain'] ?? 'db');

    if ($tool['tool'] === 'none') {
        $response = http_request($url . '/');
        if ($response['status'] !== 404) {
            throw new E2eFailure("{$url} answered {$response['status']}, but the project has no database tool");
        }
        return;
    }

    // Right after a rebuild the tool may answer before the database accepts connections.
    if ($tool['tool'] === 'adminer') {
        e2e_wait(
            120,
            fn () => adminer_login($url, $tool['driver'], $tool['user'], $tool['password'], $tool['database'], $tool['expect']),
            "Adminer at {$url} to log in as {$tool['user']} and show {$tool['expect']} in {$tool['database']}"
        );
        return;
    }

    if ($tool['tool'] === 'pgadmin') {
        // Desktop mode: no login. The page opens, and pgAdmin's own database holds the server
        // imported from .lando/pgadmin-servers.json for the desktop user.
        e2e_wait(180, fn () => http_request($url . '/', ['follow' => true, 'cookies' => http_cookie_jar()])['status'] === 200, "pgAdmin at {$url} to open");
        $query = 'import sqlite3; c = sqlite3.connect("/var/lib/pgadmin/pgadmin4.db"); '
            . 'print(c.execute("select s.name, u.email from server s join user u on s.user_id = u.id").fetchall())';
        $servers = e2e_lando($ctx, 'ssh -s pgadmin --user root -c ' . escapeshellarg('/venv/bin/python3 -c ' . escapeshellarg($query)), 120);
        if (!str_contains($servers, "('{$tool['server_name']}', 'pgadmin4@pgadmin.org')")) {
            throw new E2eFailure("pgAdmin opens, but {$tool['server_name']} is not registered for the desktop user: " . trim($servers));
        }
        return;
    }

    if ($tool['tool'] === 'phpmyadmin') {
        e2e_wait(
            120,
            fn () => phpmyadmin_lists_database($url, $tool['database']),
            "phpMyAdmin at {$url} to be signed in and list {$tool['database']}"
        );
        return;
    }

    throw new E2eFailure("unknown database tool {$tool['tool']}");
}

function e2e_step_status(E2eContext $ctx): void
{
    $output = e2e_lenv($ctx, ['status', $ctx->folder], 120);
    foreach (($ctx->spec['status_lines'])($ctx) as $line) {
        if (!str_contains($output, $line)) {
            throw new E2eFailure("lenv status does not show '{$line}':\n{$output}");
        }
    }
}

function e2e_step_xdebug(E2eContext $ctx): void
{
    e2e_lenv($ctx, ['xdebug', 'on', $ctx->folder], 120);
    $on = e2e_lenv($ctx, ['xdebug', 'status', $ctx->folder], 120);
    if (!str_contains($on, 'runtime:     enabled')) {
        throw new E2eFailure("Xdebug is not enabled after lenv xdebug on:\n{$on}");
    }

    e2e_lenv($ctx, ['xdebug', 'off', $ctx->folder], 120);
    $off = e2e_lenv($ctx, ['xdebug', 'status', $ctx->folder], 120);
    if (!str_contains($off, 'runtime:     disabled')) {
        throw new E2eFailure("Xdebug is still enabled after lenv xdebug off:\n{$off}");
    }
}

/**
 * Change one option with lenv update, rebuild, and run the site, email and database checks again.
 */
function e2e_step_update(E2eContext $ctx): void
{
    $change = ($ctx->spec['update_change'])($ctx);
    e2e_lenv($ctx, array_merge(['update', $ctx->folder, '--yes'], $change['args']));
    e2e_lando($ctx, 'rebuild -y', 1500);

    $status = e2e_lenv($ctx, ['status', $ctx->folder], 120);
    if (!str_contains($status, $change['status'])) {
        throw new E2eFailure("lenv status does not show '{$change['status']}' after the update:\n{$status}");
    }

    ($ctx->spec['check_site'])($ctx);
    e2e_step_email($ctx);
    e2e_check_db_tool($ctx, $change['db_tool'] ?? ($ctx->spec['db_tool'])($ctx));
}

function e2e_step_destroy(E2eContext $ctx): void
{
    e2e_lenv($ctx, ['remove', $ctx->folder, '--yes'], 600);

    if (is_dir($ctx->dir)) {
        throw new E2eFailure("{$ctx->dir} still exists after lenv remove");
    }

    $left = e2e_leftovers($ctx);
    if ($left !== '') {
        throw new E2eFailure("left on the machine after lenv remove:\n{$left}");
    }

    e2e_cleanup_leftovers($ctx);
}

// ---------------------------------------------------------------------------------------------
// Migration: a project in an older Lenv format, brought up to date by lenv rebuild and lenv update.

function e2e_migration_plan(E2eContext $ctx): array
{
    $fixture = E2E_ROOT . '/tests/fixtures/' . $ctx->case['migrate-from'] . '/files';
    $old     = [];

    return [
        'create'   => function () use ($ctx, $fixture, &$old) {
            $old = e2e_copy_fixture($ctx, $fixture);
        },
        'start'    => fn () => e2e_step_start($ctx),
        'install'  => fn () => ($ctx->spec['install'])($ctx),
        'old-urls' => function () use ($ctx, &$old) {
            foreach (e2e_service_hosts($ctx, $old['.lando.yml']) as $host) {
                e2e_wait(90, fn () => http_request("http://{$host}/")['status'] === 200, "http://{$host} to answer before the rebuild");
            }
        },
        'rebuild'  => function () use ($ctx) {
            e2e_lenv($ctx, ['rebuild', $ctx->folder, '--yes']);
            e2e_lando($ctx, 'rebuild -y', 1500);
        },
        'site'     => fn () => ($ctx->spec['check_site'])($ctx),
        'email'    => fn () => e2e_step_email($ctx),
        'db-tool'  => fn () => e2e_check_db_tool($ctx, ($ctx->spec['db_tool'])($ctx, $ctx->case['expect-db-tool'])),
        'gone'     => function () use ($ctx, &$old) {
            $now = file_get_contents($ctx->dir . '/.lando.yml');
            foreach (array_diff(e2e_service_hosts($ctx, $old['.lando.yml']), proxy_hosts($now)) as $host) {
                $status = http_request("http://{$host}/")['status'];
                if ($status !== 404) {
                    throw new E2eFailure("http://{$host} still answers {$status} after the rebuild");
                }
            }
        },
        'files'    => function () use ($ctx, &$old) {
            foreach ($ctx->spec['migration_kept_files'] ?? [] as $file) {
                if (!is_file($ctx->dir . '/' . $file) || file_get_contents($ctx->dir . '/' . $file) !== $old[$file]) {
                    throw new E2eFailure("{$file} changed or disappeared; Lenv must leave it as it was");
                }
            }
        },
        'update'   => function () use ($ctx) {
            $change = $ctx->case['update-to'];
            e2e_lenv($ctx, ['update', $ctx->folder, '--yes', "--db-tool={$change}"]);
            e2e_lando($ctx, 'rebuild -y', 1500);
            e2e_check_db_tool($ctx, ($ctx->spec['db_tool'])($ctx, $change));
        },
    ];
}

/**
 * Copy a fixture project into the workspace under this case's name. Returns the original files.
 */
function e2e_copy_fixture(E2eContext $ctx, string $fixture): array
{
    $files   = [];
    $items   = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($fixture, FilesystemIterator::SKIP_DOTS));
    $oldName = null;
    foreach ($items as $item) {
        if ($item->isFile()) {
            $files[substr($item->getPathname(), strlen($fixture) + 1)] = file_get_contents($item->getPathname());
        }
    }

    preg_match('/^name:\s*(.+)$/m', $files['.lando.yml'], $m);
    $oldName = trim($m[1]);

    $copied = [];
    foreach ($files as $path => $content) {
        $content = str_replace(['__FIXTURE_PROJECT_DIR__', $oldName], [$ctx->dir, $ctx->name], $content);
        $target  = $ctx->dir . '/' . $path;
        if (!is_dir(dirname($target))) {
            mkdir(dirname($target), 0755, true);
        }
        file_put_contents($target, $content);
        $copied[$path] = $content;
    }

    return $copied;
}

/**
 * The hostnames of a .lando.yml other than the site itself: the shared services.
 */
function e2e_service_hosts(E2eContext $ctx, string $lando): array
{
    return array_values(array_filter(proxy_hosts($lando), fn ($host) => $host !== $ctx->host()));
}

// ---------------------------------------------------------------------------------------------
// Cleanup. Only ever touches lenv-e2e- projects inside the run's workspace.

/** The Docker Compose project name Lando derives from the app name. */
function e2e_compose_project(E2eContext $ctx): string
{
    return lando_compose_project($ctx->name);
}

/**
 * What an app still has on the machine: containers, volumes, built images and Lando certificates.
 */
function e2e_leftovers(E2eContext $ctx): string
{
    $label = escapeshellarg('label=com.docker.compose.project=' . e2e_compose_project($ctx));
    $left  = [
        'containers'   => trim((string) shell_exec("docker ps -aq --filter {$label} 2>/dev/null")),
        'volumes'      => trim((string) shell_exec("docker volume ls -q --filter {$label} 2>/dev/null")),
        'images'       => trim((string) shell_exec("docker images -q --filter {$label} 2>/dev/null")),
        'certificates' => implode("\n", lando_cert_files($ctx->name)),
    ];

    $lines = [];
    foreach (array_filter($left) as $kind => $items) {
        $lines[] = "{$kind}: " . str_replace("\n", ' ', $items);
    }

    return implode("\n", $lines);
}

/**
 * Remove whatever an app of this run left behind: before a case (a name reused from an
 * interrupted run) and as the last resort when lenv remove failed.
 */
function e2e_cleanup_leftovers(E2eContext $ctx): void
{
    if (!str_starts_with($ctx->name, E2E_PREFIX)) {
        return;
    }

    $label = escapeshellarg('label=com.docker.compose.project=' . e2e_compose_project($ctx));
    shell_exec("docker ps -aq --filter {$label} | xargs -r docker rm -f >/dev/null 2>&1");
    shell_exec("docker volume ls -q --filter {$label} | xargs -r docker volume rm -f >/dev/null 2>&1");
    shell_exec("docker images -q --filter {$label} | xargs -r docker rmi -f >/dev/null 2>&1");
    foreach (lando_cert_files($ctx->name) as $cert) {
        @unlink($cert);
    }
}

/** Last-resort cleanup when lenv remove failed or the run was interrupted. */
function e2e_destroy(E2eContext $ctx): void
{
    if (!str_starts_with($ctx->name, E2E_PREFIX) || !str_starts_with($ctx->dir, $ctx->workspace . '/')) {
        return;
    }

    if (is_dir($ctx->dir)) {
        e2e_exec($ctx, 'lando destroy -y', $ctx->dir, 600);
        e2e_exec($ctx, 'rm -rf ' . escapeshellarg($ctx->dir), $ctx->workspace, 120);
    }
    e2e_cleanup_leftovers($ctx);
}

function e2e_print_table(array $results): void
{
    $labels = array_map(fn ($r) => case_label($r['case']), $results);
    $width  = max(array_map('strlen', array_merge($labels, ['case'])));

    // One table per kind of case (regular, migration), each with its own steps as columns.
    $kinds = [];
    foreach ($results as $i => $result) {
        $kinds[implode(',', array_keys($result['steps']))][] = $i;
    }

    foreach ($kinds as $columns => $indexes) {
        $steps = explode(',', $columns);
        echo "\n" . str_pad('case', $width) . '  ' . implode('  ', array_map(fn ($s) => str_pad($s, 8), $steps)) . "\n";
        foreach ($indexes as $i) {
            $cells = array_map(
                fn ($s) => str_pad(['ok' => '✔', 'fail' => '✖', '-' => '-', '·' => '·'][$results[$i]['steps'][$s]], 8 + 4),
                $steps
            );
            echo str_pad($labels[$i], $width) . '  ' . implode('', $cells) . "\n";
        }
    }
    echo "\n✔ passed  ✖ failed  - not reached  · not run in this case (once per webserver)\n";
}

// ---------------------------------------------------------------------------------------------
// Environments

function e2e_environment_types(): array
{
    return environment_names();
}

/**
 * The environment's end-to-end checks, from environments/<type>/e2e.php.
 */
function e2e_spec(string $type): array
{
    static $specs = [];

    return $specs[$type] ??= require E2E_ROOT . "/environments/{$type}/e2e.php";
}
