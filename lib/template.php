<?php
// Applying templates and fragments, and writing a project's files.
//
// A fragment is a shared service (the mail catcher, a database tool) written once in
// shared/fragments/<name>.yml, with a `proxy:` and a `services:` section. A Landofile template
// marks where they go with `# lenv-fragments: proxy` and `# lenv-fragments: services`.

define('PLACEHOLDER', '__PROJECT_NAME__');

function copy_tree(string $src, string $dest): void
{
    if (!is_dir($dest)) {
        mkdir($dest, 0755, true);
    }

    foreach (scandir($src) as $item) {
        if ($item === '.' || $item === '..') {
            continue;
        }

        $from = $src . '/' . $item;
        $to   = $dest . '/' . $item;

        if (is_dir($from)) {
            copy_tree($from, $to);
        } else {
            copy($from, $to);
        }
    }
}

/**
 * Delete a folder and everything in it. A symbolic link is removed as a link, never followed:
 * what it points at (a plugin checkout outside the project, say) is not the project's to delete.
 * What cannot be deleted is left in place; callers that care check afterwards.
 */
function remove_tree(string $dir): void
{
    if (is_link($dir)) {
        @unlink($dir);
        return;
    }

    if (!is_dir($dir)) {
        return;
    }

    foreach (scandir($dir) ?: [] as $item) {
        if ($item === '.' || $item === '..') {
            continue;
        }

        $path = $dir . '/' . $item;
        if (is_dir($path) && !is_link($path)) {
            remove_tree($path);
        } else {
            @unlink($path);
        }
    }

    @rmdir($dir);
}

/**
 * Fill a template: the project name, the environment's own placeholders (`apply`), then $extra
 * placeholders. Runs on every file made from a template, so it only replaces placeholders; what
 * changes the Landofile for an answer is the environment's `landofile`.
 */
function apply_template(string $content, array $env, array $values, array $extra = []): string
{
    $content = str_replace([PLACEHOLDER, '__LANDO_FILE__'], [$values['name'], lando_file_name($values)], $content);

    if (isset($env['apply'])) {
        $content = $env['apply']($content, $values);
    }

    foreach ($extra as $placeholder => $value) {
        $content = str_replace($placeholder, $value, $content);
    }

    return $content;
}

/**
 * The `proxy:` and `services:` bodies of a fragment file.
 */
function read_fragment(string $name): array
{
    $sections = ['proxy' => '', 'services' => ''];
    $current  = null;

    foreach (explode("\n", file_get_contents(LENV_DIR . "/shared/fragments/{$name}.yml")) as $line) {
        if (preg_match('/^(proxy|services):\s*$/', $line, $m)) {
            $current = $m[1];
        } elseif ($current !== null && ($line === '' || str_starts_with($line, ' '))) {
            $sections[$current] .= $line . "\n";
        }
    }

    return array_map(fn ($body) => trim($body, "\n"), $sections);
}

function insert_fragments(string $template, array $names): string
{
    $proxy    = [];
    $services = [];
    foreach ($names as $name) {
        $fragment = read_fragment($name);
        if ($fragment['proxy'] !== '') {
            $proxy[] = $fragment['proxy'];
        }
        if ($fragment['services'] !== '') {
            $services[] = $fragment['services'];
        }
    }

    $template = $proxy === []
        ? preg_replace('/^  # lenv-fragments: proxy\n/m', '', $template)
        : str_replace('  # lenv-fragments: proxy', implode("\n", $proxy), $template);

    return $services === []
        ? preg_replace('/\n\n  # lenv-fragments: services\n/', "\n", $template)
        : str_replace('  # lenv-fragments: services', implode("\n\n", $services), $template);
}

/**
 * Lenv's Landofile of a project: the environment's template, its fragments, the substitutions,
 * the environment's edits for these answers (`landofile`), and the saved choices at the top.
 * In an app with its own .lando.yml ($team), only what Lenv adds to it (lib/overlay.php).
 */
function render_lando_file(array $env, array $values, array $extra = [], ?string $team = null): string
{
    $template = file_get_contents($env['template']($values));
    $template = insert_fragments($template, array_keys(project_services($env, $values)));
    $content  = apply_template($template, $env, $values, $extra);

    if (isset($env['landofile'])) {
        $content = $env['landofile']($content, $values);
    }

    if (($values['overlay'] ?? '') !== 'yes') {
        return write_lenv_settings($content, lenv_settings_block($env, $values));
    }

    $values['overrides'] = overlay_overrides($env, $values, (string) $team);
    $content             = write_lenv_settings($content, lenv_settings_block($env, $values));

    return lando_overlay($env, $values, $content, (string) $team)['content'];
}

/**
 * Lenv's Landofile for the project in $projectDir, as it would be written now.
 */
function render_project_lando_file(string $projectDir, array $env, array $values, array $extra = []): string
{
    $team = ($values['overlay'] ?? '') === 'yes' ? (string) @file_get_contents($projectDir . '/.lando.yml') : null;

    return render_lando_file($env, $values, $extra, $team);
}

/**
 * The files an environment writes for $values, from the groups asked for, in order.
 * Each entry has a `dest` and one of: `lando` (Lenv's Landofile), `copy` (a file or folder),
 * `template` (a file filled by apply_template), `content` (a string) or `remove` (a file or a folder).
 */
function project_files(array $env, array $values, array $groups): array
{
    $all     = $env['files']($values);
    $entries = [];
    foreach ($groups as $group) {
        if ($group === 'lando') {
            $entries[] = ['dest' => lando_file_name($values), 'lando' => true];
            // Files a shared service needs next to the .lando.yml (e.g. pgAdmin's servers file).
            foreach (project_services($env, $values) as $service) {
                foreach ($service['files'] ?? [] as $entry) {
                    $entries[] = $entry;
                }
            }
        }
        foreach ($all[$group] ?? [] as $entry) {
            $entries[] = $entry;
        }
    }

    return $entries;
}

/**
 * Take away the files an environment writes for $values (the `lando` and `docs` groups) and the
 * ones its scripts copy into the app (`app_files`) from $projectDir, and the folders Lenv's files
 * leave empty. Anything else stays, inside `.lando/` too. Used for an app that existed before Lenv
 * (lenv new --existing), whose folder is not Lenv's to delete.
 */
function remove_project_files(string $projectDir, array $env, array $values): void
{
    foreach ($env['app_files'] ?? [] as $file) {
        @unlink($projectDir . '/' . $file);
    }

    $dirs = [];
    foreach (project_files($env, $values, ['lando', 'docs']) as $entry) {
        if (!empty($entry['remove'])) {
            continue;
        }
        $target = $projectDir . '/' . $entry['dest'];
        is_dir($target) && !is_link($target) ? remove_tree($target) : @unlink($target);
        for ($dir = dirname($entry['dest']); $dir !== '.'; $dir = dirname($dir)) {
            $dirs[$dir] = true;
        }
    }

    // The deepest folders first, so a parent is empty when its turn comes.
    $dirs = array_keys($dirs);
    usort($dirs, fn ($a, $b) => substr_count($b, '/') <=> substr_count($a, '/'));
    foreach ($dirs as $dir) {
        @rmdir($projectDir . '/' . $dir);
    }
}

/**
 * What the given groups put in the project root, once each: files by name, folders with a
 * trailing slash (`.lando.yml`, `.lando/`, `lenv-phpinfo.php`), then the files the environment's
 * scripts copy into the app (`app_files`). The list for .git/info/exclude.
 */
function project_root_entries(array $env, array $values, array $groups): array
{
    $root = [];
    foreach (project_files($env, $values, $groups) as $entry) {
        if (!empty($entry['remove'])) {
            continue;
        }
        $parts = explode('/', $entry['dest']);
        $isDir = count($parts) > 1 || (isset($entry['copy']) && is_dir($entry['copy']));
        $root[$parts[0] . ($isDir ? '/' : '')] = true;
    }

    return array_merge(array_keys($root), $env['app_files'] ?? []);
}

/**
 * How a file entry is listed to people: folders end with a slash, removals are left out.
 */
function project_file_label(array $entry): ?string
{
    if (!empty($entry['remove'])) {
        return null;
    }

    return isset($entry['copy']) && is_dir($entry['copy']) ? $entry['dest'] . '/' : $entry['dest'];
}

/**
 * Write the files of the given groups into $projectDir. Returns the labels of what was written.
 */
function write_project_files(string $projectDir, array $env, array $values, array $groups, array $extra = []): array
{
    $written = [];
    foreach (project_files($env, $values, $groups) as $entry) {
        $target = $projectDir . '/' . $entry['dest'];

        if (!empty($entry['remove'])) {
            is_file($target) ? @unlink($target) : remove_tree($target);
            continue;
        }

        if (!is_dir(dirname($target))) {
            mkdir(dirname($target), 0755, true);
        }

        if (!empty($entry['lando'])) {
            file_put_contents($target, render_project_lando_file($projectDir, $env, $values, $extra));
        } elseif (isset($entry['copy'])) {
            is_dir($entry['copy']) ? copy_tree($entry['copy'], $target) : copy($entry['copy'], $target);
        } elseif (isset($entry['template'])) {
            file_put_contents($target, apply_template(file_get_contents($entry['template']), $env, $values, $extra));
        } else {
            file_put_contents($target, $entry['content']);
        }

        $written[] = project_file_label($entry);
    }

    return $written;
}
