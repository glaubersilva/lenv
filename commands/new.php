<?php
// lenv new [--type=] [--name=] [--folder=] [--<question>=...] [--yes]

$cli = parse_cli_args(array_slice($argv, 2), array_merge(['type', 'name', 'folder', 'yes'], all_question_keys()));

box('New Lando Environment');

$env = choose_environment($cli);
reject_foreign_options($env, $cli, ['type', 'name', 'folder', 'yes']);
$typeCount = count(environment_names());

echo "Project name (Lando app name and URL subdomain).\n";
echo "  Example: mysite  →  https://mysite.lndo.site\n\n";
$projectName = ask($cli, 'name', "Project name");

if (empty($projectName)) {
    abort("Project name is required.");
}
if (!validate_project_name($projectName)) {
    abort("Project name must be lowercase letters, numbers, hyphens and dots (no leading/trailing dot or hyphen).");
}

$defaultFolder = "{$projectName}.lndo.site";
echo "
  ⓘ  Press Enter to use default
";
$folderName = ask($cli, 'folder', "Folder name", $defaultFolder);
if (!validate_folder_name($folderName)) {
    abort("Folder name must be lowercase letters, numbers, hyphens, dots and underscores only.");
}
$projectDir = get_project_dir($folderName);

if (is_dir($projectDir)) {
    abort("Folder already exists: {$folderName}");
}

$values = ['type' => $env['name'], 'name' => $projectName] + ask_environment_questions($env, $cli, null);

echo "\n";
echo "┌─────────────────────────────────────────────────────────\n";
echo "│  Summary\n";
echo "├─────────────────────────────────────────────────────────\n";
if ($typeCount > 1) {
    echo "│  Type:       {$env['label']}\n";
}
echo "│  App name:   {$projectName}\n";
echo "│  Folder:     {$folderName}/\n";
foreach (environment_questions($env, $values) as $key => $question) {
    echo '│  ' . str_pad($question['summary'] . ':', 12) . $values[$key] . "\n";
}
echo "├─────────────────────────────────────────────────────────\n";
echo "│  URLs\n";
foreach (project_urls($env, $values) as $label => $url) {
    echo '│    ' . str_pad($label . ':', 12) . $url . "\n";
}
echo "└─────────────────────────────────────────────────────────\n\n";

if (!ask_confirm($cli, "Create this environment?")) {
    abort("Aborted.");
}

echo "\nCreating environment...\n";

mkdir($projectDir, 0755, true);

$isWsl = is_wsl();
$ideProjectPath = $isWsl
    ? trim(shell_exec('wslpath -w ' . escapeshellarg($projectDir)) ?? $projectDir)
    : $projectDir;
$extra = ['__PROJECT_IDE_PATH__' => $ideProjectPath];

foreach (write_project_files($projectDir, $env, $values, ['lando', 'readme', 'docs', 'extras'], $extra) as $label) {
    echo "  ✔ {$label}\n";
}

box('Environment created successfully!');
echo "Next steps:\n\n";
echo "  cd {$folderName}\n";
if ($isWsl) {
    echo "  lando start         # use lenv fix if start fails on WSL2\n";
} else {
    echo "  lando start\n";
}
foreach ($env['next_steps'] as $step) {
    echo "  {$step}\n";
}
echo "\n";
if ($isWsl) {
    echo "If start fails, run `lenv doctor` then `lenv fix` — see docs/troubleshooting.md.\n\n";
}
