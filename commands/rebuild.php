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
echo "\nKept unless you opt in below:\n";
echo "  ○  README.md        — default: keep your existing file\n\n";
echo "Custom edits in .lando.yml are also lost (extra services, tooling, overrides, etc.).\n\n";

print_address_changes(file_get_contents($projectDir . '/.lando.yml'), render_lando_file($env, $values));

$keepReadme = ask_confirm(
    $cli,
    "Keep existing README.md? (answer n to replace it with the template)",
    'y'
);

if (!ask_confirm($cli, "Proceed?")) {
    abort("Aborted.");
}

echo "\nRebuilding...\n";

$groups = $keepReadme ? ['lando', 'docs'] : ['lando', 'docs', 'readme'];
foreach (write_project_files($projectDir, $env, $values, $groups) as $label) {
    echo "  ✔ {$label}\n";
}
if ($keepReadme) {
    echo "  ○ README.md (kept existing file)\n";
}

box('Done!');
echo "Run inside the project to apply changes:\n\n";
echo "  lando rebuild -y\n\n";
