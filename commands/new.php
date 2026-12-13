<?php
// lenv new [--type=] [--name=] [--folder=] [--<question>=...] [--existing [--replace-lando-file]] [--yes]
//
// --existing adds Lenv's files to an app that already exists (a repository you cloned) instead
// of creating a folder. The environment says whether it supports that, checks the folder and
// suggests the settings the app asks for. When the app has its own .lando.yml, Lenv writes its
// additions to .lando.local.yml (lib/overlay.php); --replace-lando-file replaces it instead.

$own = ['type', 'name', 'folder', 'yes', 'existing', 'replace-lando-file'];
$cli = parse_cli_args(array_slice($argv, 2), array_merge($own, all_question_keys()));

$existing = !empty($cli['options']['existing']);

box('New Lando Environment');

// An existing app: the type is the environment that supports it, when only one does.
if ($existing && !isset($cli['options']['type'])) {
    $supporting = array_values(array_filter(environment_names(), fn ($name) => isset(load_environment($name)['existing'])));
    if (count($supporting) === 1) {
        $cli['options']['type'] = $supporting[0];
    }
}

$env = choose_environment($cli);
reject_foreign_options($env, $cli, $own);
$typeCount = count(environment_names());

if ($existing && !isset($env['existing'])) {
    abort("--existing does not apply to {$env['label']} projects.");
}
if (!$existing && !empty($cli['options']['replace-lando-file'])) {
    abort('--replace-lando-file only applies with --existing.');
}

// Run from inside the clone: the current folder is the app, and its name the default name
// (myapp.lndo.site gives myapp).
$inside      = $existing && !isset($cli['options']['folder']) && $env['existing']['check'](getcwd()) === null;
$defaultName = '';
if ($inside) {
    $fromFolder  = preg_replace('/\.lndo\.site$/', '', basename(getcwd()));
    $defaultName = validate_project_name($fromFolder) ? $fromFolder : '';
}

echo "Project name (Lando app name and URL subdomain).\n";
echo "  Example: mysite  →  https://mysite.lndo.site\n\n";
$projectName = ask($cli, 'name', "Project name", $defaultName);

if (empty($projectName)) {
    abort("Project name is required.");
}
if (!validate_project_name($projectName)) {
    abort("Project name must be lowercase letters, numbers, hyphens and dots (no leading/trailing dot or hyphen).");
}

// The same folder for a new project and for an existing app cloned next to the others. From
// inside the clone, the folder is the current one, and is not asked.
if ($inside) {
    $folderName = '.';
} else {
    echo "
  ⓘ  Press Enter to use default
";
    $folderName = ask($cli, 'folder', $existing ? "Folder of the existing app" : "Folder name", "{$projectName}.lndo.site");
}
if (!validate_folder_name($folderName)) {
    abort("Folder name must be lowercase letters, numbers, hyphens, dots and underscores only.");
}
$projectDir = get_project_dir($folderName);

$answers   = [];
$suggested = [];
$teamFile  = null;
$replace   = !empty($cli['options']['replace-lando-file']);

if (!$existing && is_dir($projectDir)) {
    abort("Folder already exists: {$folderName}\n"
        . "  To add Lenv to an app that is already there (a repository you cloned), use --existing.");
}

if ($existing) {
    if (!is_dir($projectDir)) {
        abort("Folder not found: {$folderName}\n"
            . "  --existing adds Lenv to an app already cloned here, in " . getcwd() . ". Lenv never moves nor copies it.\n"
            . "  Clone it into that folder (git clone <repository> {$folderName}), or name the clone's folder with --folder=<folder>.\n"
            . "  For a new app, leave --existing out.");
    }
    if (($error = $env['existing']['check']($projectDir)) !== null) {
        abort($error);
    }

    // Lenv is already here: its own .lando.yml would pass for the team's, and a second
    // --replace-lando-file would overwrite the copy of the team's file.
    $lenvFile = lenv_lando_file($projectDir);
    if ($lenvFile !== null && read_lenv_settings(file_get_contents($projectDir . '/' . $lenvFile)) !== []) {
        abort("Lenv is already in this app ({$folderName}/{$lenvFile}).\n"
            . "  Change its settings with lenv update, rewrite its files with lenv rebuild, or take it out with lenv remove.");
    }

    // The app's own Lando file belongs to its team: Lenv adds to it in .lando.local.yml, and
    // replacing it is a choice, made explicit.
    $answers = ['existing' => 'yes'];
    if (is_file($projectDir . '/.lando.yml')) {
        $teamFile = file_get_contents($projectDir . '/.lando.yml');
        if (!$replace) {
            if (is_file($projectDir . '/' . LANDO_OVERLAY_FILE)) {
                abort("{$folderName}/" . LANDO_OVERLAY_FILE . " already exists (your own changes to the app's .lando.yml?).\n"
                    . "  Lenv writes its additions there. Move it aside and run lenv new --existing again,\n"
                    . "  then bring your changes back into the file Lenv wrote (lenv rebuild rewrites it: keep a copy).");
            }
            if (($error = $env['existing']['check_lando_file']($teamFile)) !== null) {
                abort($error);
            }
            $answers['overlay'] = 'yes';
        }
    }

    $suggestion = $env['existing']['suggest']($projectDir);
    $suggested  = $suggestion['values'];
    if ($suggestion['notes'] !== []) {
        echo "\n  ⓘ  What the app asks for (the defaults below; an option you give wins):\n";
        foreach ($suggestion['notes'] as $note) {
            echo "     • {$note}\n";
        }
    }
}

$values = ['type' => $env['name'], 'name' => $projectName] + ask_environment_questions($env, $cli, null, $answers, $suggested);

echo "\n";
echo "┌─────────────────────────────────────────────────────────\n";
echo "│  Summary\n";
echo "├─────────────────────────────────────────────────────────\n";
if ($typeCount > 1) {
    echo "│  Type:       {$env['label']}\n";
}
echo "│  App name:   {$projectName}\n";
$folderLabel = $folderName === '.' ? 'the current folder, ' . getcwd() : "{$folderName}/";
echo "│  Folder:     {$folderLabel}" . ($existing ? '  (existing app: its files stay as they are)' : '') . "\n";
foreach (environment_questions($env, $values) as $key => $question) {
    echo '│  ' . str_pad($question['summary'] . ':', 12) . $values[$key] . "\n";
}
echo "├─────────────────────────────────────────────────────────\n";
echo "│  URLs\n";
foreach (project_urls($env, $values) as $label => $url) {
    echo '│    ' . str_pad($label . ':', 12) . $url . "\n";
}
echo "└─────────────────────────────────────────────────────────\n\n";

if (!ask_confirm($cli, $existing ? "Add Lenv to this app?" : "Create this environment?")) {
    abort("Aborted.");
}

echo $existing ? "\nAdding Lenv's files...\n" : "\nCreating environment...\n";

if (!$existing) {
    mkdir($projectDir, 0755, true);
}

$isWsl = is_wsl();
$extra = ['__PROJECT_IDE_PATH__' => ide_project_path($projectDir)];

// An existing app gets what Lando needs and Lenv's docs; the extras are files for a new project.
$groups = $existing ? ['lando', 'docs'] : ['lando', 'docs', 'extras'];
foreach (write_project_files($projectDir, $env, $values, $groups, $extra) as $label) {
    echo "  ✔ {$label}\n";
}
if ($teamFile !== null && $replace) {
    file_put_contents($projectDir . '/.lando/original.lando.yml', $teamFile);
    echo "  ✔ .lando/original.lando.yml (the app's own Lando file, kept)\n";
}
if (($values['overlay'] ?? '') === 'yes') {
    $full    = render_lando_file($env, ['overlay' => 'no'] + $values, $extra);
    $overlay = lando_overlay($env, $values, $full, $teamFile);
    print_overlay_report($env, $values, $teamFile, file_get_contents($projectDir . '/' . LANDO_OVERLAY_FILE), $overlay['kept']);
    print_overlay_overrides($env, $values, $teamFile);
}

box($existing ? 'Lenv added to the app!' : 'Environment created successfully!');
echo "URLs, credentials and day-to-day commands: {$folderName}/" . LENV_README . "\n\n";
echo "Next steps:\n\n";
if ($folderName !== '.') {
    echo "  cd {$folderName}\n";
}
if ($isWsl) {
    echo "  lando start         # use lenv fix if start fails on WSL2\n";
} else {
    echo "  lando start\n";
}
foreach ($existing ? $env['existing']['next_steps'] : $env['next_steps'] as $step) {
    echo "  {$step}\n";
}
echo "\n";
// .git/info/exclude works like .gitignore, for this clone only: Lenv's files stay out of git
// without a change to the project's .gitignore. It cannot hide a file git already tracks.
$exclude = array_values(array_diff(project_root_entries($env, $values, $groups), $replace ? ['.lando.yml'] : []));
echo $existing
    ? "Lenv's files are yours, not the app's. To keep them out of git on this machine only,\nwithout changing the app's .gitignore:\n\n"
    : "If this folder is (or becomes) a git repository, keep Lenv's files out of it on this machine\nonly, without changing the project's .gitignore:\n\n";
echo "  printf '" . implode('\\n', $exclude) . "\\n' >> .git/info/exclude\n\n";
if ($teamFile !== null && $replace) {
    echo "⚠️  .lando.yml is the app's own file, now replaced by Lenv's: do not commit it.\n";
    echo "   git restore .lando.yml brings the app's back (a copy is in .lando/original.lando.yml).\n\n";
}
if ($isWsl) {
    echo "If start fails, run `lenv doctor` then `lenv fix` — see .lando/docs/troubleshooting.md in the project.\n\n";
}
