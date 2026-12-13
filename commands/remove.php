<?php
// lenv remove [folder] [--yes]

$cli = parse_cli_args(array_slice($argv, 2), ['yes']);

box('Remove Project');

$project = load_lenv_project($cli['args'][0] ?? null, 'lenv remove [folder]');

echo "Folder:   {$project['folder']}\n";
echo "Path:     {$project['dir']}\n";
echo "App name: {$project['name']}\n\n";
echo "This will:\n";
echo "  • run lando destroy (remove containers, networks, and Lando app state)\n";
echo "  • delete the project folder and all files inside it\n\n";

if (!ask_confirm($cli, 'Remove this project permanently?', 'n')) {
    abort('Aborted.');
}

echo "\nRemoving...\n";

destroy_lando_app($project['dir'], $project['name']);
echo "  ✔ lando destroy\n";

remove_lenv_project($project['dir']);
echo "  ✔ {$project['folder']}/ deleted\n\n";
