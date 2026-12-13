<?php
// lenv rebuild [folder] [--yes]

$cli = parse_cli_args(array_slice($argv, 2), ['yes']);

box('Rebuild Lando Environment');

$project    = load_lenv_project($cli['args'][0] ?? null, 'lenv rebuild [folder]');
$projectDir = $project['dir'];
$folder     = $project['folder'];
$env        = load_environment($project['type']);
$values     = $project;
$landoFile  = lando_file_name($values);
$team       = ($values['overlay'] ?? '') === 'yes' ? (string) @file_get_contents($projectDir . '/.lando.yml') : null;

$settings = array_map(fn ($key) => $values[$key], array_keys(environment_questions($env, $values)));
echo "Project: {$folder}  (app: {$values['name']} / " . implode(' / ', $settings) . ")\n\n";
echo "Always overwritten from templates:\n";
foreach (project_files($env, $values, ['lando', 'docs']) as $entry) {
    if (($label = project_file_label($entry)) !== null) {
        echo "  ✔  {$label}\n";
    }
}
echo "\nCustom edits in {$landoFile} are also lost (extra services, tooling, overrides, etc.).\n";
echo "Files in .lando/ belong to Lenv; the rest of the project is never touched"
    . ($team !== null ? ", the app's own .lando.yml included" : '') . ".\n\n";

if ($team !== null) {
    print_followed_team_changes($env, $values, $values['followed']);
    print_overlay_overrides($env, $values, $team);
}
guard_replaced_team_file($project, 'rebuild');

print_address_changes(file_get_contents($projectDir . '/' . $landoFile), render_project_lando_file($projectDir, $env, $values));

print_legacy_files_note($env, $projectDir);

if (!ask_confirm($cli, "Proceed?")) {
    abort("Aborted.");
}

echo "\nRebuilding...\n";

$extra = ['__PROJECT_IDE_PATH__' => ide_project_path($projectDir)];
foreach (write_project_files($projectDir, $env, $values, ['lando', 'docs'], $extra) as $label) {
    echo "  ✔ {$label}\n";
}

box('Done!');
echo "Run inside the project to apply changes:\n\n";
echo "  lando rebuild -y\n\n";
