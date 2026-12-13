<?php
// The host: Linux distribution, macOS, WSL, and running host commands.

function is_wsl(): bool
{
    return file_exists('/proc/version')
        && str_contains((string) file_get_contents('/proc/version'), 'microsoft');
}

function is_macos(): bool
{
    return PHP_OS_FAMILY === 'Darwin';
}

function get_linux_os_release(): array
{
    if (!is_file('/etc/os-release')) {
        return [];
    }

    $values = [];
    foreach (file('/etc/os-release', FILE_IGNORE_NEW_LINES) as $line) {
        if (str_contains($line, '=')) {
            [$key, $value] = explode('=', $line, 2);
            $values[trim($key)] = trim($value, '"\'');
        }
    }

    return $values;
}

function get_linux_distro_id(): string
{
    return strtolower(get_linux_os_release()['ID'] ?? '');
}

function get_linux_distro_id_like(): string
{
    return strtolower(get_linux_os_release()['ID_LIKE'] ?? '');
}

function linux_distro_matches(array $ids): bool
{
    if (in_array(get_linux_distro_id(), $ids, true)) {
        return true;
    }

    foreach (explode(' ', get_linux_distro_id_like()) as $id) {
        if (in_array($id, $ids, true)) {
            return true;
        }
    }

    return false;
}

function is_debian_like(): bool
{
    return linux_distro_matches(['debian', 'ubuntu', 'linuxmint', 'pop', 'popos', 'elementary', 'raspbian', 'kali', 'zorin', 'neon']);
}

function is_arch_like(): bool
{
    return linux_distro_matches(['arch', 'archarm', 'endeavouros', 'manjaro', 'cachyos']);
}

function is_rhel_like(): bool
{
    return linux_distro_matches(['fedora', 'rhel', 'centos', 'rocky', 'almalinux', 'ol', 'amzn']);
}

function is_suse_like(): bool
{
    return linux_distro_matches(['suse', 'opensuse', 'opensuse-leap', 'opensuse-tumbleweed', 'sled', 'sles']);
}

function detect_platform_label(): string
{
    if (is_macos()) {
        return 'macOS';
    }

    if (is_wsl()) {
        return 'WSL2 (Linux inside Windows)';
    }

    $id = get_linux_distro_id();

    return $id !== '' ? ucfirst($id) . ' (Linux)' : 'Linux';
}

/**
 * The user's home folder, where Lando keeps its own files (~/.lando).
 */
function home_dir(): string
{
    return getenv('HOME') ?: (string) ($_SERVER['HOME'] ?? '');
}

function command_exists(string $command): bool
{
    $path = trim((string) shell_exec('command -v ' . escapeshellarg($command) . ' 2>/dev/null'));

    return $path !== '';
}

function run_host_command(string $command, ?int $timeoutSeconds = null): array
{
    if ($timeoutSeconds !== null && command_exists('timeout')) {
        $command = 'timeout ' . $timeoutSeconds . ' ' . $command;
    }

    $output = [];
    $exitCode = 0;
    exec($command . ' 2>&1', $output, $exitCode);

    return ['exit' => $exitCode, 'output' => implode("\n", $output)];
}
