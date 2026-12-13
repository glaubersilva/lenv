<?php
// lenv update [folder] [--<question>=...] [--yes]

$cli = parse_cli_args(array_slice($argv, 2), array_merge(['yes'], all_question_keys()));

box('Update Environment Settings');

$project    = load_lenv_project($cli['args'][0] ?? null, 'lenv update [folder]');
$projectDir = $project['dir'];
$folder     = $project['folder'];
$env        = load_environment($project['type']);
reject_foreign_options($env, $cli, ['yes']);

echo "Project: {$folder}  (app: {$project['name']})\n\n";
echo "Current settings:\n\n";

$values    = ['type' => $project['type'], 'name' => $project['name']];
// An existing app (lenv new --existing) stays one: its environment may offer it more options.
$values   += ask_environment_questions($env, $cli, $project, array_intersect_key($project, ['existing' => true]));
$questions = environment_questions($env, $values);

$changed = array_filter(array_keys($questions), fn ($key) => $values[$key] !== ($project[$key] ?? null));

if ($changed === []) {
    echo "\nNo changes made.\n\n";
    exit(0);
}

echo "\n";
echo "┌─────────────────────────────────────────────────────────\n";
echo "│  Changes\n";
echo "├─────────────────────────────────────────────────────────\n";
foreach ($changed as $key) {
    echo '│  ' . str_pad($questions[$key]['summary'] . ':', 11) . ($project[$key] ?? '') . "  →  {$values[$key]}\n";
}
echo "└─────────────────────────────────────────────────────────\n\n";

if (isset($env['update_warnings'])) {
    echo $env['update_warnings']($project, $values);
}
print_address_changes(file_get_contents($projectDir . '/.lando.yml'), render_lando_file($env, $values));
print_legacy_files_note($env, $projectDir);

if (!ask_confirm($cli, "Apply changes?")) {
    abort("Aborted.");
}

echo "\n";
// The README and the guides in .lando/ show the answers, so they are rewritten with them.
$extra = ['__PROJECT_IDE_PATH__' => ide_project_path($projectDir)];
foreach (write_project_files($projectDir, $env, $values, ['lando', 'docs'], $extra) as $label) {
    echo "  ✔ {$label}\n";
}

box('Done!');
echo "Run inside the project to apply changes:\n\n";
echo "  lando rebuild -y\n\n";
