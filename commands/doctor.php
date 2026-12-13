<?php
// lenv doctor [folder]

box('Lando / WSL Doctor');

$project = null;
$folder  = $argv[2] ?? null;

if ($folder) {
    $project = load_lenv_project($folder, 'lenv doctor [folder]');
} else {
    $current = detect_current_project();
    if ($current) {
        $project = $current;
    }
}

exit(run_lando_doctor_checks($project));
