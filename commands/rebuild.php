<?php
// lenv rebuild [folder] [--yes]

$cli = parse_cli_args(array_slice($argv, 2), ['yes']);

box('Rebuild Lando Environment');

$project    = load_lenv_project($cli['args'][0] ?? null, 'lenv rebuild [folder]');
$projectDir = $project['dir'];
$folder     = $project['folder'];
$env        = load_environment($project['type']);
$values     = $project;

$settings = array_map(fn ($key) => $values[$key], array_keys(environment_questions($env, $values)));
echo "Project: {$folder}  (app: {$values['name']} / " . implode(' / ', $settings) . ")\n\n";
echo "Always overwritten from templates:\n";
foreach (project_files($env, $values, ['lando', 'docs']) as $entry) {
    if (($label = project_file_label($entry)) !== null) {
        echo "  ✔  {$label}\n";
    }
}
echo "\nCustom edits in .lando.yml are also lost (extra services, tooling, overrides, etc.).\n";
echo "Files in .lando/ belong to lenv; the rest of the project is never touched.\n\n";

print_address_changes(file_get_contents($projectDir . '/.lando.yml'), render_lando_file($env, $values));

// Files an older lenv wrote in the project root. lenv cannot know whether they were edited, so
// it leaves them; their current versions now live in .lando/.
$older = array_values(array_filter($env['legacy_files'] ?? [], fn ($file) => is_file($projectDir . '/' . $file)));
if ($older !== []) {
    echo "ℹ  An older lenv wrote these files in the project root. lenv no longer updates them\n";
    echo "   (the current ones are in .lando/). If you did not edit them, you can delete them:\n";
    foreach ($older as $file) {
        echo "     {$file}\n";
    }
    echo "\n";
}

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
