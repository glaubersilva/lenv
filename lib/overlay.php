<?php
// An existing app with its own .lando.yml (lenv new --existing): Lenv's Landofile becomes an
// overlay, .lando.local.yml, which Lando reads after .lando.yml. The team's file is never
// touched, and what it sets stays the team's: the overlay holds only what Lenv adds, and the
// settings you override on this machine on purpose.
//
// The environment's `existing` definition says what the team's file means for its questions:
//   check_lando_file  fn (string $team): ?string  an error when Lenv cannot add to that file
//   team_values       fn (string $team): array    the answers the team's file sets (php => 8.0)
//   config_keys       [question => Lando config key]  where each answer goes in `config:`
//
// Lenv's own settings are `# lenv-` comments in .lando.local.yml. `# lenv-overrides:` names the
// answers that differ from the team's file on purpose; every other answer the team's file sets
// follows it, also after a git pull changes it.

const LANDO_OVERLAY_FILE = '.lando.local.yml';

/**
 * The direct children of a top-level section of a Landofile (`config`, `services`...), as
 * [key => value], in the order written. Any indentation; a key that opens a block has ''.
 */
function lando_section(string $yaml, string $section): array
{
    $entries = [];
    $inside  = false;
    $indent  = null;
    foreach (explode("\n", $yaml) as $line) {
        if (!$inside) {
            $inside = (bool) preg_match('/^' . preg_quote($section, '/') . ':\s*(#.*)?$/', $line);
            continue;
        }
        if (preg_match('/^\S/', $line)) {
            if (str_starts_with($line, '#')) {
                continue;
            }
            break;
        }
        if (!preg_match('/^(\s+)([^\s#-][^:]*):(?:\s+(.*))?$/', $line, $m)) {
            continue;
        }
        $indent ??= strlen($m[1]);
        if (strlen($m[1]) === $indent) {
            $entries[trim($m[2], "'\"")] = trim(preg_replace('/\s+#.*$/', '', $m[3] ?? ''), "'\" ");
        }
    }

    return $entries;
}

/**
 * Take $keys out of a top-level section of a Landofile Lenv wrote (two-space indents), each with
 * the comments right above it. A section left without entries goes too.
 */
function remove_lando_entries(string $yaml, string $section, array $keys): string
{
    $lines = explode("\n", $yaml);
    $start = array_search($section . ':', $lines, true);
    if ($start === false || $keys === []) {
        return $yaml;
    }
    $end = $start + 1;
    while ($end < count($lines) && !preg_match('/^\S/', $lines[$end])) {
        $end++;
    }

    // The blank lines that close the section stay, whatever entry goes.
    $body  = array_slice($lines, $start + 1, $end - $start - 1);
    $blank = [];
    while ($body !== [] && trim(end($body)) === '') {
        $blank[] = array_pop($body);
    }

    // An entry: the comments right above its key, the key, and what is indented under it.
    $entries = [];
    $current = ['key' => null, 'lines' => []];
    foreach ($body as $line) {
        $isKey     = (bool) preg_match('/^  ([^\s#][^:]*):/', $line, $m);
        $isComment = str_starts_with($line, '  #');
        if (($isKey || $isComment) && $current['key'] !== null) {
            $entries[] = $current;
            $current   = ['key' => null, 'lines' => []];
        }
        $current['lines'][] = $line;
        if ($isKey) {
            $current['key'] = $m[1];
        }
    }
    $entries[] = $current;

    $kept = array_filter($entries, fn ($entry) => !in_array($entry['key'], $keys, true));
    $body = array_merge(...array_map(fn ($entry) => $entry['lines'], array_values($kept)) ?: [[]]);
    $hasEntries = array_filter($kept, fn ($entry) => $entry['key'] !== null) !== [];

    $section = $hasEntries ? array_merge([$section . ':'], $body, $blank) : [];

    return implode("\n", array_merge(array_slice($lines, 0, $start), $section, array_slice($lines, $end)));
}

/**
 * The answers that differ from what the app's .lando.yml sets: the local overrides.
 */
function overlay_overrides(array $env, array $values, string $team): array
{
    $overrides = [];
    foreach ($env['existing']['team_values']($team) as $key => $value) {
        if (($values[$key] ?? null) !== $value) {
            $overrides[] = $key;
        }
    }

    return $overrides;
}

/**
 * Lenv's full Landofile ($full) cut down to what it adds to the app's .lando.yml ($team):
 * ['content' => the .lando.local.yml, 'kept' => ['services' => [...], 'tooling' => [...]], the
 * entries the app already has, which stay the app's].
 */
function lando_overlay(array $env, array $values, string $full, string $team): array
{
    $content = preg_replace('/^recipe:.*\n/m', '', $full, 1);

    // config: what the team's file does not set, and the local overrides.
    $teamConfig = lando_section($team, 'config');
    $overridden = array_values(array_intersect_key($env['existing']['config_keys'], array_flip(overlay_overrides($env, $values, $team))));
    $drop       = array_filter(array_keys(lando_section($content, 'config')), fn ($key) => isset($teamConfig[$key]) && !in_array($key, $overridden, true));
    $content    = remove_lando_entries($content, 'config', $drop);

    // A service Lenv adds that the app already has (its own mail catcher, say) stays the app's;
    // Lenv's address for it stays and reaches the app's service. The same for tooling.
    $added = [];
    foreach (array_keys(project_services($env, $values)) as $fragment) {
        $added = array_merge($added, array_keys(lando_section("services:\n" . read_fragment($fragment)['services'], 'services')));
    }
    $kept = [
        'services' => array_values(array_intersect($added, array_keys(lando_section($team, 'services')))),
        'tooling'  => array_values(array_intersect(array_keys(lando_section($content, 'tooling')), array_keys(lando_section($team, 'tooling')))),
    ];
    $content = remove_lando_entries($content, 'services', $kept['services']);
    $content = remove_lando_entries($content, 'tooling', $kept['tooling']);

    $header = "# Lenv's additions to the app's own .lando.yml, on this machine only. Lando reads this file\n"
        . "# after .lando.yml. lenv rebuild and lenv update rewrite it; they never touch .lando.yml.\n";

    return ['content' => $header . $content, 'kept' => $kept];
}

/**
 * Follow the app's .lando.yml for every answer it sets that is not a local override. Returns
 * [values, [key => [before, after]]] for the answers that changed (the team's file changed).
 */
function follow_team_file(array $env, array $values, string $team): array
{
    $followed  = [];
    $overrides = $values['overrides'] ?? [];
    foreach ($env['existing']['team_values']($team) as $key => $value) {
        if (!in_array($key, $overrides, true) && ($values[$key] ?? null) !== $value) {
            $followed[$key] = [$values[$key] ?? '', $value];
            $values[$key]   = $value;
        }
    }

    // An answer that another one made invalid (the database tool of the old database) takes
    // the default.
    foreach (environment_questions($env, $values) as $key => $question) {
        if (!in_array($values[$key], $question['options'], true)) {
            $followed[$key] = [$values[$key], $question['default']];
            $values[$key]   = $question['default'];
        }
    }

    return [$values, $followed];
}

/**
 * Say which answers are local overrides of the app's .lando.yml.
 */
function print_overlay_overrides(array $env, array $values, string $team): void
{
    $teamValues = $env['existing']['team_values']($team);
    $overrides  = overlay_overrides($env, $values, $team);
    if ($overrides === []) {
        return;
    }

    $questions = environment_questions($env, $values);
    echo "⚠️  A local override of the app's .lando.yml, on this machine only (the team's file is unchanged):\n";
    foreach ($overrides as $key) {
        echo "   {$questions[$key]['summary']} {$values[$key]}  (the app's .lando.yml: {$teamValues[$key]})\n";
    }
    echo "   lenv update back to the app's value ends it.\n\n";
}

/**
 * Say which answers followed a change of the app's .lando.yml.
 */
function print_followed_team_changes(array $env, array $values, array $followed): void
{
    if ($followed === []) {
        return;
    }

    $questions = environment_questions($env, $values);
    echo "ⓘ  The app's .lando.yml changed since Lenv last wrote " . LANDO_OVERLAY_FILE . "; Lenv follows it:\n";
    foreach ($followed as $key => [$before, $after]) {
        echo "   {$questions[$key]['summary']}: {$before}  →  {$after}\n";
    }
    echo "\n";
}

/**
 * Say what .lando.local.yml adds to the app's .lando.yml, and what Lenv left to the app.
 */
function print_overlay_report(array $env, array $values, string $team, string $overlay, array $kept): void
{
    $list = fn (string $section) => implode(', ', array_keys(lando_section($overlay, $section)));
    $config = lando_section($overlay, 'config');

    echo "\n" . LANDO_OVERLAY_FILE . " adds to the app's .lando.yml (Lando reads it after .lando.yml):\n";
    preg_match('/^name:\s*(\S+)/m', $team, $teamName);
    echo "  • name: {$values['name']}" . (($teamName[1] ?? $values['name']) !== $values['name'] ? "  (the app's .lando.yml says {$teamName[1]})" : '') . "\n";
    echo '  • addresses: ' . implode(', ', proxy_hosts($overlay)) . "\n";
    if ($config !== []) {
        echo '  • config: ' . implode(', ', array_map(fn ($key, $value) => "{$key}: {$value}", array_keys($config), $config)) . "\n";
    }
    echo '  • services: ' . $list('services') . "\n";
    echo '  • tooling: ' . $list('tooling') . "\n";

    if ($kept['services'] !== [] || $kept['tooling'] !== []) {
        echo "\nKept from the app's .lando.yml (Lenv leaves them to the app):\n";
        foreach ($kept['services'] as $service) {
            preg_match('/^  ' . preg_quote($service, '/') . ":\n((?:    - .+\n)+)/m", $overlay, $m);
            $hosts = proxy_hosts("proxy:\n" . ($m[0] ?? ''));
            echo "  • service {$service}" . ($hosts !== [] ? ': ' . implode(', ', $hosts) . ' points at it' : '') . "\n";
        }
        foreach ($kept['tooling'] as $tool) {
            echo "  • lando {$tool}\n";
        }
    }

    // .lando.local.yml can add addresses, not take the team's away: Lando concatenates the
    // lists of the two files. An address outside *.lndo.site resolves only with an /etc/hosts line.
    $unresolved = array_values(array_filter(
        proxy_hosts($team),
        fn ($host) => !str_ends_with($host, '.lndo.site') && gethostbyname($host) === $host
    ));
    if ($unresolved !== []) {
        echo "\nⓘ  The app's .lando.yml also routes " . implode(', ', $unresolved) . ", which does not resolve on this machine.\n";
        $site = array_values(project_urls($env, $values))[0];
        echo "   lando start lists it as not found (ENOTFOUND). The app still works at {$site}.\n";
        echo "   To open the team's address too, point it at Lando's proxy (needs sudo):\n";
        foreach ($unresolved as $host) {
            echo "     echo '127.0.0.1 {$host}' | sudo tee -a /etc/hosts\n";
        }
        echo "   More in .lando/docs/troubleshooting.md.\n";
    }
    echo "\n";
}

/**
 * In an app whose .lando.yml Lenv replaced (--replace-lando-file), stop before rewriting it
 * when the team's .lando.yml changed in git since: Lenv's file does not have that change. Going
 * on takes a yes typed on the terminal (--yes does not answer it), and refreshes Lenv's copy.
 */
function guard_replaced_team_file(array $project, string $command): void
{
    $dir  = $project['dir'];
    $copy = $dir . '/.lando/original.lando.yml';
    if (($project['overlay'] ?? '') === 'yes' || !is_file($copy)) {
        return;
    }

    $git = 'git -C ' . escapeshellarg($dir);
    exec($git . ' cat-file -e HEAD:.lando.yml 2>/dev/null', $unused, $code);
    if ($code !== 0) {
        return;
    }
    $head = (string) shell_exec($git . ' show HEAD:.lando.yml 2>/dev/null');
    if ($head === file_get_contents($copy)) {
        return;
    }

    echo "⚠️  The app's .lando.yml changed in git since Lenv replaced it (a git pull?).\n";
    echo "   Lenv's .lando.yml does not have that change, and lenv {$command} rewrites it from Lenv's templates.\n";
    echo "   See the change: git log -p -- .lando.yml\n\n";
    if (!confirm("Rewrite Lenv's .lando.yml anyway?", 'n')) {
        abort("The app's .lando.yml changed in git since Lenv replaced it. Nothing was written.\n"
            . "  When Lenv's .lando.yml has what you need from the change, mark it as seen and run lenv {$command} again:\n"
            . "    git show HEAD:.lando.yml > .lando/original.lando.yml\n"
            . "  Or let Lenv follow the team's file instead: lenv remove, git restore .lando.yml, then\n"
            . "  lenv new --existing (Lenv writes its additions to " . LANDO_OVERLAY_FILE . ').');
    }
    file_put_contents($copy, $head);
    echo "\n";
}
