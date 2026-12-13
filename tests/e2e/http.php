<?php
// HTTP helpers for tests/e2e.php, on PHP's curl extension. TLS is always verified: a Lando site
// must present a certificate the host trusts.

/**
 * @param array{method?: string, post?: array|string, cookies?: string, follow?: bool, timeout?: int, headers?: array} $options
 * @return array{status: int, body: string, url: string, error: string, headers: array<string, string>}
 */
function http_request(string $url, array $options = []): array
{
    $curl = curl_init($url);
    curl_setopt_array($curl, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_FOLLOWLOCATION => $options['follow'] ?? false,
        CURLOPT_TIMEOUT        => $options['timeout'] ?? 30,
        CURLOPT_CONNECTTIMEOUT => 10,
        CURLOPT_SSL_VERIFYPEER => true,
        CURLOPT_SSL_VERIFYHOST => 2,
        CURLOPT_HTTPHEADER     => $options['headers'] ?? [],
    ]);

    $headers = [];
    curl_setopt($curl, CURLOPT_HEADERFUNCTION, function ($curl, string $line) use (&$headers): int {
        if (str_contains($line, ':')) {
            [$name, $value] = explode(':', $line, 2);
            $headers[strtolower(trim($name))] = trim($value);
        }
        return strlen($line);
    });

    if (isset($options['cookies'])) {
        curl_setopt($curl, CURLOPT_COOKIEJAR, $options['cookies']);
        curl_setopt($curl, CURLOPT_COOKIEFILE, $options['cookies']);
    }
    if (isset($options['post'])) {
        curl_setopt($curl, CURLOPT_POST, true);
        curl_setopt($curl, CURLOPT_POSTFIELDS, is_array($options['post']) ? http_build_query($options['post']) : $options['post']);
    }

    $body   = curl_exec($curl);
    $result = [
        'status' => (int) curl_getinfo($curl, CURLINFO_RESPONSE_CODE),
        'body'   => is_string($body) ? $body : '',
        'url'    => (string) curl_getinfo($curl, CURLINFO_EFFECTIVE_URL),
        'error'  => curl_error($curl),
        'headers' => $headers,
    ];
    curl_close($curl);

    return $result;
}

function http_cookie_jar(): string
{
    $jar = tempnam(sys_get_temp_dir(), 'lenv-e2e-cookies-');
    register_shutdown_function(fn () => @unlink($jar));

    return $jar;
}

function html_input_value(string $html, string $name): ?string
{
    if (preg_match('/name="' . preg_quote($name, '/') . '"[^>]*value="([^"]*)"/', $html, $m)
        || preg_match('/value="([^"]*)"[^>]*name="' . preg_quote($name, '/') . '"/', $html, $m)) {
        return html_entity_decode($m[1]);
    }

    return null;
}

/**
 * Lando's phpMyAdmin service signs in by itself (as root). Confirm it is signed in and that the
 * database list shows $database.
 */
function phpmyadmin_lists_database(string $url, string $database): bool
{
    $jar  = http_cookie_jar();
    $list = http_request($url . '/index.php?route=/server/databases', ['cookies' => $jar, 'follow' => true]);

    return $list['status'] === 200
        && str_contains($list['body'], 'route=/logout')
        && preg_match('/data-filter-row="' . preg_quote(strtoupper($database), '/') . '"|>' . preg_quote($database, '/') . '</', $list['body']) === 1;
}

/**
 * Log in to Adminer with its form and confirm the database page shows $expect (a table name).
 * $driver is Adminer's driver name: `server` for MySQL and MariaDB, `pgsql` for PostgreSQL.
 */
function adminer_login(string $url, string $driver, string $user, string $password, string $database, string $expect): bool
{
    $jar   = http_cookie_jar();
    $form  = http_request($url . '/', ['cookies' => $jar]);
    $token = html_input_value(str_replace("'", '"', $form['body']), 'token') ?? '';
    http_request($url . '/', [
        'cookies' => $jar,
        'follow'  => true,
        'post'    => [
            'auth'  => ['driver' => $driver, 'server' => 'database', 'username' => $user, 'password' => $password, 'db' => $database],
            'token' => $token,
        ],
    ]);

    $query = http_build_query([$driver => 'database', 'username' => $user, 'db' => $database]);
    $page  = http_request($url . '/?' . $query, ['cookies' => $jar, 'follow' => true]);

    return $page['status'] === 200
        && !str_contains($page['body'], 'name="auth[password]"')
        && str_contains($page['body'], $expect);
}


/**
 * Open a WebSocket over TLS (verified) to $host:443 and return what the server sends first:
 * the HTTP 101 answer and, for Reverb, its pusher:connection_established message.
 */
function websocket_hello(string $host, string $path): string
{
    $context = stream_context_create(['ssl' => ['verify_peer' => true, 'verify_peer_name' => true, 'peer_name' => $host]]);
    $socket  = @stream_socket_client("ssl://{$host}:443", $errno, $error, 10, STREAM_CLIENT_CONNECT, $context);
    if ($socket === false) {
        throw new E2eFailure("could not open wss://{$host}: {$error}");
    }

    $key = base64_encode(random_bytes(16));
    fwrite($socket, "GET {$path} HTTP/1.1\r\nHost: {$host}\r\nUpgrade: websocket\r\nConnection: Upgrade\r\n"
        . "Sec-WebSocket-Key: {$key}\r\nSec-WebSocket-Version: 13\r\nOrigin: https://{$host}\r\n\r\n");
    stream_set_timeout($socket, 10);

    $data = '';
    while (!feof($socket) && strlen($data) < 8192 && !str_contains($data, 'connection_established')) {
        $chunk = fread($socket, 2048);
        if ($chunk === false || $chunk === '') {
            break;
        }
        $data .= $chunk;
    }
    fclose($socket);

    return $data;
}

/**
 * The page as a browser renders it (headless Chrome, JavaScript run), or null when the machine has
 * no Chrome. Chrome checks HTTPS against the certificates the host trusts.
 */
function browser_dom(string $url): ?string
{
    foreach (['google-chrome', 'google-chrome-stable', 'chromium', 'chromium-browser'] as $binary) {
        $path = trim((string) shell_exec('command -v ' . escapeshellarg($binary) . ' 2>/dev/null'));
        if ($path !== '') {
            $profile = sys_get_temp_dir() . '/lenv-e2e-chrome-' . bin2hex(random_bytes(4));
            $dom     = (string) shell_exec('timeout 90 ' . escapeshellarg($path) . ' --headless=new --disable-gpu --no-first-run '
                . '--user-data-dir=' . escapeshellarg($profile) . ' --virtual-time-budget=10000 --dump-dom ' . escapeshellarg($url) . ' 2>/dev/null');
            shell_exec('rm -rf ' . escapeshellarg($profile));

            return $dom;
        }
    }

    return null;
}
