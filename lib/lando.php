<?php
// Calling Lando for a project.

function destroy_lando_app(string $projectDir): void
{
    passthru(
        'cd ' . escapeshellarg($projectDir) . ' && lando destroy -y 2>/dev/null',
        $exitCode
    );
}

function remove_lenv_project(string $projectDir): void
{
    $projectDir = realpath($projectDir);

    if ($projectDir === false || !is_dir($projectDir)) {
        abort('Project directory not found.');
    }

    $parentDir = dirname($projectDir);
    $cwd       = realpath(getcwd());

    if ($cwd === $projectDir || str_starts_with($cwd, $projectDir . DIRECTORY_SEPARATOR)) {
        chdir($parentDir);
    }

    remove_tree($projectDir);
}

function run_lando_tooling(string $projectDir, string $tooling): int
{
    passthru('cd ' . escapeshellarg($projectDir) . ' && lando ' . $tooling, $exitCode);

    return $exitCode;
}
