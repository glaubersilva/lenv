<?php
// Calling Lando for a project.

/**
 * Make `lando` callable from this process. Its installer puts it in ~/.lando/bin, and a
 * non-interactive shell (a script, an agent) often has no such folder in its PATH. Returns
 * false when there is no `lando` in either place.
 */
function ensure_lando_in_path(): bool
{
    if (command_exists('lando')) {
        return true;
    }

    $bin = home_dir() . '/.lando/bin';
    if (!is_executable($bin . '/lando')) {
        return false;
    }

    putenv('PATH=' . $bin . PATH_SEPARATOR . getenv('PATH'));

    return true;
}

/**
 * Destroy the Lando app of a project, then remove what `lando destroy` leaves on the machine.
 * Returns an error message when the app could not be destroyed; nothing else is touched then.
 */
function destroy_lando_app(string $projectDir, string $appName): ?string
{
    if (!ensure_lando_in_path()) {
        return 'lando was not found in PATH nor at ~/.lando/bin/lando, so the containers and volumes of this app cannot be removed.';
    }

    passthru('cd ' . escapeshellarg($projectDir) . ' && lando destroy -y 2>/dev/null', $exitCode);
    if ($exitCode !== 0) {
        return "lando destroy failed (exit {$exitCode}). Run it inside the project to see why: lando destroy -y";
    }

    $label = escapeshellarg('label=com.docker.compose.project=' . lando_compose_project($appName));

    // lando destroy only removes the volumes of the services the .lando.yml still lists. A
    // service dropped by lenv update or lenv rebuild (e.g. the old mail catcher) leaves its
    // home volume behind; remove what is left with the app's Compose label.
    shell_exec("docker volume ls -q --filter {$label} 2>/dev/null | xargs -r docker volume rm -f >/dev/null 2>&1");

    // It keeps the images built from a Dockerfile: a later app with the same name would start
    // the stale image instead of building its own.
    shell_exec("docker images -q --filter {$label} 2>/dev/null | xargs -r docker rmi -f >/dev/null 2>&1");

    // And the certificates it made for each service.
    foreach (lando_cert_files($appName) as $cert) {
        @unlink($cert);
    }

    return null;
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
    return glob(home_dir() . '/.lando/certs/*.' . lando_compose_project($appName) . '.{crt,key}', GLOB_BRACE) ?: [];
}

/**
 * Delete the project folder. Returns false when something in it could not be deleted (files
 * owned by another user, for example).
 */
function remove_lenv_project(string $projectDir): bool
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
    clearstatcache();

    return !file_exists($projectDir);
}

function run_lando_tooling(string $projectDir, string $tooling): int
{
    passthru('cd ' . escapeshellarg($projectDir) . ' && lando ' . $tooling, $exitCode);

    return $exitCode;
}
