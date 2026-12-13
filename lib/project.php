<?php
// Finding a project, and reading and writing the choices saved in its Landofile.
//
// The choices live in `# lenv-<key>: <value>` comments right after the `name:` line. A file
// written before Lenv saved them belongs to the default environment, which reads its old
// format through the definition's `legacy_values`.
//
// Lenv's Landofile is .lando.yml, or .lando.local.yml in an app with its own .lando.yml (see
// lib/overlay.php).

function validate_project_name(string $name): bool
{
    return (bool) preg_match('/^[a-z0-9]+([.-][a-z0-9]+)*$/', $name);
}

function validate_folder_name(string $name): bool
{
    return $name !== ''
        && !str_contains($name, '/')
        && !str_contains($name, '\\')
        && !str_contains($name, '..')
        && preg_match('/^[a-z0-9._-]+$/', $name);
}

function get_project_dir(string $folder): string
{
    return getcwd() . '/' . $folder;
}

/**
 * The Landofile Lenv writes in $dir: .lando.local.yml when it holds Lenv's choices (an app with
 * its own .lando.yml), otherwise .lando.yml. Null when there is neither.
 */
function lenv_lando_file(string $dir): ?string
{
    $overlay = $dir . '/' . LANDO_OVERLAY_FILE;
    if (is_file($overlay) && read_lenv_settings(file_get_contents($overlay)) !== []) {
        return LANDO_OVERLAY_FILE;
    }

    return is_file($dir . '/.lando.yml') ? '.lando.yml' : null;
}

/**
 * The name of Lenv's Landofile for a project's values.
 */
function lando_file_name(array $values): string
{
    return ($values['overlay'] ?? '') === 'yes' ? LANDO_OVERLAY_FILE : '.lando.yml';
}

/**
 * The project in $dir: where it is, its type, name and answers. In an app with its own
 * .lando.yml, the answers the team's file sets follow it ('followed' lists what changed).
 */
function read_project(string $dir): ?array
{
    $file = lenv_lando_file($dir);
    if ($file === null) {
        return null;
    }

    $values = read_project_values(file_get_contents($dir . '/' . $file));
    if ($file === LANDO_OVERLAY_FILE) {
        $env                = load_environment($values['type']);
        $values['overlay']  = 'yes';
        [$values, $followed] = follow_team_file($env, $values, (string) @file_get_contents($dir . '/.lando.yml'));
        $values['followed'] = $followed;
    }

    return array_merge(['dir' => $dir, 'folder' => basename($dir)], $values);
}

function detect_current_project(): ?array
{
    return read_project(getcwd());
}

/**
 * The saved `# lenv-<key>: <value>` comments of a Landofile.
 */
function read_lenv_settings(string $content): array
{
    preg_match_all('/^# lenv-([a-z][a-z0-9-]*): *(.*)$/m', $content, $matches, PREG_SET_ORDER);

    $settings = [];
    foreach ($matches as [, $key, $value]) {
        $settings[$key] = trim(trim($value), "'\"");
    }

    return $settings;
}

/**
 * The project type, name and every answer of its environment, read from its Landofile.
 */
function read_project_values(string $content): array
{
    preg_match('/^name:\s*(.+)$/m', $content, $m);
    $saved = read_lenv_settings($content);
    $type  = $saved['type'] ?? default_environment_name();
    $env   = load_environment($type);
    $older = isset($env['legacy_values']) ? $env['legacy_values']($content) : [];

    $values = ['type' => $type, 'name' => trim($m[1] ?? PLACEHOLDER)];
    // A project made with lenv new --existing: Lenv's files were added to an app that already
    // existed. Its environment may offer more (older versions) than for a new app.
    if (($saved['existing'] ?? '') === 'yes') {
        $values['existing'] = 'yes';
    }
    // The answers that differ from the app's own .lando.yml on purpose (lib/overlay.php).
    if (($saved['overrides'] ?? '') !== '') {
        $values['overrides'] = explode(',', $saved['overrides']);
    }
    foreach (array_keys(environment_questions($env, $values)) as $key) {
        $question     = environment_questions($env, $values)[$key];
        $values[$key] = $saved[$key] ?? $older[$key] ?? $question['default'];
    }

    return $values;
}

/**
 * The `# lenv-...` comment block for a project: its type and every answer.
 */
function lenv_settings_block(array $env, array $values): string
{
    $block = "# lenv-type: {$env['name']}\n";
    if (($values['existing'] ?? '') === 'yes') {
        $block .= "# lenv-existing: yes\n";
    }
    if (($values['overrides'] ?? []) !== []) {
        $block .= '# lenv-overrides: ' . implode(',', $values['overrides']) . "\n";
    }
    foreach (array_keys(environment_questions($env, $values)) as $key) {
        $block .= "# lenv-{$key}: {$values[$key]}\n";
    }

    return $block;
}

/**
 * Replace the saved choices of a Landofile with $block, right after the `name:` line.
 */
function write_lenv_settings(string $content, string $block): string
{
    $content = preg_replace('/^# lenv-[a-z][a-z0-9-]*:.*\n/m', '', $content);

    return preg_replace('/^(name:.*\n)/m', '$1' . str_replace('$', '\\$', $block), $content, 1);
}

function resolve_lenv_project(?string $folder, string $usage): array
{
    $current = detect_current_project();

    if ($folder) {
        if (!validate_folder_name($folder)) {
            abort("Invalid folder name: {$folder}");
        }

        // Already inside the project folder — `lenv rebuild mysite.lndo.site` from that directory.
        if ($current && $current['folder'] === $folder) {
            return ['dir' => $current['dir'], 'folder' => $folder];
        }

        $projectDir = get_project_dir($folder);
        if (!is_dir($projectDir) || lenv_lando_file($projectDir) === null) {
            abort("Project not found: {$folder}");
        }

        return ['dir' => realpath($projectDir), 'folder' => $folder];
    }

    if (!$current) {
        abort("No project specified and not inside a project folder.\n  Usage: {$usage}");
    }

    return ['dir' => $current['dir'], 'folder' => $current['folder']];
}

function load_lenv_project(?string $folder, string $usage): array
{
    $project = resolve_lenv_project($folder, $usage);

    return array_merge(read_project($project['dir']), $project);
}

/**
 * The addresses of a project: the environment's own, then the database tool and the mail catcher.
 */
function project_urls(array $env, array $values): array
{
    $urls = $env['urls']($values);
    foreach (['dbtool', 'mail'] as $kind) {
        foreach (project_services($env, $values) as $service) {
            if ($service['kind'] === $kind) {
                $urls[$service['label']] = 'http://' . $service['subdomain'] . '.' . $values['name'] . '.lndo.site';
            }
        }
    }

    return $urls;
}

/**
 * The hostnames a Landofile registers in its `proxy:` section, without ports.
 */
function proxy_hosts(string $lando): array
{
    if (!preg_match('/^proxy:\n((?:[ #].*\n|\n)*)/m', $lando, $m)) {
        return [];
    }

    preg_match_all('/^\s+- ([^\s:]+)/m', $m[1], $hosts);

    return $hosts[1];
}

/**
 * List the addresses that stop answering and the new ones, when a Landofile is about to change.
 */
function print_address_changes(string $before, string $after): void
{
    $gone  = array_diff(proxy_hosts($before), proxy_hosts($after));
    $added = array_diff(proxy_hosts($after), proxy_hosts($before));
    if ($gone === [] && $added === []) {
        return;
    }

    echo "⚠️  Addresses change after lando rebuild -y:\n";
    foreach ($gone as $host) {
        echo "   ✖  http://{$host}  (stops answering)\n";
    }
    foreach ($added as $host) {
        echo "   ✔  http://{$host}  (new)\n";
    }
    echo "\n";
}

/**
 * Name the files an older Lenv wrote in the project root (the definition's `legacy_files`) that
 * are still there. Lenv cannot know whether they were edited, so it leaves them; their current
 * versions live in .lando/.
 */
function print_legacy_files_note(array $env, string $projectDir): void
{
    $older = array_values(array_filter($env['legacy_files'] ?? [], fn ($file) => is_file($projectDir . '/' . $file)));
    if ($older === []) {
        return;
    }

    echo "ℹ  An older Lenv wrote these files in the project root. Lenv no longer updates them\n";
    echo "   (the current ones are in .lando/). If you did not edit them, you can delete them:\n";
    foreach ($older as $file) {
        echo "     {$file}\n";
    }
    echo "\n";
}

/**
 * Where Lenv keeps its own README in every project (with .lando/docs/ next to it).
 */
const LENV_README = '.lando/README.md';

/**
 * The project folder as the IDE sees it: a Windows path on WSL2, the Linux path elsewhere.
 * Filled into the Xdebug guide (__PROJECT_IDE_PATH__).
 */
function ide_project_path(string $projectDir): string
{
    if (!is_wsl()) {
        return $projectDir;
    }

    return trim(shell_exec('wslpath -w ' . escapeshellarg($projectDir)) ?? $projectDir);
}

function print_project_status(array $project): void
{
    $env = load_environment($project['type']);
    $row = fn (string $label, string $value) => print(str_pad($label . ':', 13) . $value . "\n");

    $row('Folder', $project['folder']);
    $row('Path', $project['dir']);
    $row('Type', $env['label']);
    $row('App name', $project['name']);
    if (($project['existing'] ?? '') === 'yes') {
        $row('App', 'existing (Lenv files added with lenv new --existing)');
    }
    if (is_file($project['dir'] . '/' . LENV_README)) {
        $row('README', LENV_README);
    }
    foreach (project_urls($env, $project) as $label => $url) {
        $row($label, $url);
    }

    foreach (environment_questions($env, $project) as $key => $question) {
        if ($question['in_status'] ?? true) {
            $row($question['summary'], $project[$key]);
        }
    }

    if (environment_supports($env, 'xdebug')) {
        print_xdebug_status_lines($project['xdebug'], get_lando_xdebug_runtime_status($project['dir']));
    }
}
