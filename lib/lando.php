<?php
// Calling Lando for a project.

function destroy_lando_app(string $projectDir, string $appName): void
{
    passthru(
        'cd ' . escapeshellarg($projectDir) . ' && lando destroy -y 2>/dev/null',
        $exitCode
    );

    // lando destroy only removes the volumes of the services the .lando.yml still lists. A
    // service dropped by lenv update or lenv rebuild (e.g. the old mail catcher) leaves its
    // home volume behind; remove what is left with the app's Compose label.
    $label = escapeshellarg('label=com.docker.compose.project=' . lando_compose_project($appName));
    shell_exec("docker volume ls -q --filter {$label} 2>/dev/null | xargs -r docker volume rm -f >/dev/null 2>&1");
}

/**
 * The Docker Compose project name Lando gives an app: lowercase, without dashes, dots and underscores.
 */
function lando_compose_project(string $appName): string
{
    return preg_replace('/[-_.]+/', '', strtolower($appName));
}

/**
 * The certificates Lando made for the services of an app, which `lando destroy` keeps:
 * ~/.lando/certs/<service>.<compose project>.crt and .key.
 */
function lando_cert_files(string $appName): array
{
    $home = getenv('HOME') ?: (string) ($_SERVER['HOME'] ?? '');

    return glob($home . '/.lando/certs/*.' . lando_compose_project($appName) . '.{crt,key}', GLOB_BRACE) ?: [];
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
