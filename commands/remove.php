<?php
// lenv remove [folder] [--yes]

$cli = parse_cli_args(array_slice($argv, 2), ['yes']);

box('Remove Project');

$project = load_lenv_project($cli['args'][0] ?? null, 'lenv remove [folder]');

$composeProject = lando_compose_project($project['name']);
// An app that existed before Lenv (lenv new --existing): its folder is not Lenv's to delete.
$existing     = ($project['existing'] ?? '') === 'yes';
$originalFile = $project['dir'] . '/.lando/original.lando.yml';
$landoFile    = lando_file_name($project);

echo "Folder:   {$project['folder']}\n";
echo "Path:     {$project['dir']}\n";
echo "App name: {$project['name']}\n\n";
echo "This will:\n";
echo "  • run lando destroy (remove containers, networks, and Lando app state)\n";
echo "  • remove what lando destroy leaves: the Docker volumes and built images of the\n";
echo "    Compose project \"{$composeProject}\", and the app's certificates in ~/.lando/certs\n";
if ($existing) {
    echo "  • remove Lenv's files ({$landoFile} and what Lenv wrote in .lando/) and keep the app's files"
        . ($landoFile === LANDO_OVERLAY_FILE ? ", its own .lando.yml included" : '') . "\n";
    if (is_file($originalFile)) {
        echo "  • put back the app's own .lando.yml, from .lando/original.lando.yml\n";
    }
    echo "\n";
} else {
    echo "  • delete the project folder and all files inside it\n\n";
}

if (!ask_confirm($cli, 'Remove this project permanently?', 'n')) {
    abort('Aborted.');
}

echo "\nRemoving...\n";

$error = destroy_lando_app($project['dir'], $project['name']);
if ($error !== null && $existing) {
    // The folder holds the app's own files, maybe work not in git: never suggest deleting it.
    abort("{$error}\n\n"
        . "  Nothing was deleted: Lenv's files are how Lando finds the app, and the folder has the app's own files.\n"
        . "  Fix Lando and run lenv remove again. If the app never started, or is already gone, take only\n"
        . "  Lenv's files out by hand: " . lando_file_name($project) . " and what Lenv wrote in .lando/ (a file of\n"
        . "  the app's in .lando/ stays). When .lando/original.lando.yml is there, put it back as .lando.yml.");
}
if ($error !== null) {
    abort("{$error}\n\n"
        . "  Nothing was deleted: the folder is how Lando finds the app.\n"
        . "  If the app never started, or is already gone, delete the folder yourself:\n"
        . "    rm -rf " . escapeshellarg($project['dir']));
}
echo "  ✔ lando destroy, leftover volumes, images and certificates\n";

if ($existing) {
    $team = is_file($originalFile) ? file_get_contents($originalFile) : null;
    @unlink($originalFile);
    remove_project_files($project['dir'], load_environment($project['type']), $project);
    if ($team !== null) {
        file_put_contents($project['dir'] . '/.lando.yml', $team);
    }
    echo "  ✔ Lenv's files removed" . ($team !== null ? ", the app's own .lando.yml put back" : '') . "\n";
    echo "  ✔ {$project['folder']}/ kept: the app was there before Lenv\n\n";
    exit(0);
}

if (!remove_lenv_project($project['dir'])) {
    abort("{$project['folder']}/ could not be deleted completely (files owned by another user?).\n"
        . "  The Lando app is gone. Remove what is left of the folder:\n"
        . "    sudo rm -rf " . escapeshellarg($project['dir']));
}
echo "  ✔ {$project['folder']}/ deleted\n\n";
