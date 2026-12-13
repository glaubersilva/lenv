<?php
// lenv remove [folder] [--yes]

$cli = parse_cli_args(array_slice($argv, 2), ['yes']);

box('Remove Project');

$project = load_lenv_project($cli['args'][0] ?? null, 'lenv remove [folder]');

$composeProject = lando_compose_project($project['name']);

echo "Folder:   {$project['folder']}\n";
echo "Path:     {$project['dir']}\n";
echo "App name: {$project['name']}\n\n";
echo "This will:\n";
echo "  • run lando destroy (remove containers, networks, and Lando app state)\n";
echo "  • remove what lando destroy leaves: the Docker volumes and built images of the\n";
echo "    Compose project \"{$composeProject}\", and the app's certificates in ~/.lando/certs\n";
echo "  • delete the project folder and all files inside it\n\n";

if (!ask_confirm($cli, 'Remove this project permanently?', 'n')) {
    abort('Aborted.');
}

echo "\nRemoving...\n";

$error = destroy_lando_app($project['dir'], $project['name']);
if ($error !== null) {
    abort("{$error}\n\n"
        . "  Nothing was deleted: the folder is how Lando finds the app.\n"
        . "  If the app never started, or is already gone, delete the folder yourself:\n"
        . "    rm -rf " . escapeshellarg($project['dir']));
}
echo "  ✔ lando destroy, leftover volumes, images and certificates\n";

if (!remove_lenv_project($project['dir'])) {
    abort("{$project['folder']}/ could not be deleted completely (files owned by another user?).\n"
        . "  The Lando app is gone. Remove what is left of the folder:\n"
        . "    sudo rm -rf " . escapeshellarg($project['dir']));
}
echo "  ✔ {$project['folder']}/ deleted\n\n";
