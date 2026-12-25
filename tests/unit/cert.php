<?php
// lenv cert status: the Lando CA counts as trusted only when the certificate the system trusts is
// the one Lando uses now. Lando makes a new CA when ~/.lando/certs is lost or Lando is reinstalled,
// and the old one stays in the system store under the same file name.

/**
 * Run `lenv cert status` for a home folder whose Lando CA is $ca, with $anchor as the content of
 * the system anchor file (null: no file). $nss is what the browser database holds under Lando's
 * nickname: a PEM text, '' for no such nickname, null for a machine without that database.
 * $anchorMode is the file mode of the anchor. Returns ['exit' => int, 'output' => string].
 */
function cert_status(string $ca, ?string $anchor, ?string $nss = null, int $anchorMode = 0644): array
{
    $home = scratch_dir();
    mkdir($home . '/.lando/certs', 0755, true);
    file_put_contents($home . '/.lando/certs/LandoCA.crt', $ca);
    $anchorFile = scratch_dir() . '/lndo-site-ca.crt';
    if ($anchor !== null) {
        file_put_contents($anchorFile, $anchor);
        chmod($anchorFile, $anchorMode);
    }
    $host = ['home' => $home, 'env' => ['LENV_CA_ANCHOR' => $anchorFile]];
    if ($nss !== null) {
        // Lenv reads the database with `certutil -d sql:<db> -L -a -n <nickname>`.
        mkdir($home . '/.pki/nssdb', 0755, true);
        $host['bin'] = fake_bin(['certutil']);
        file_put_contents($host['bin'] . '/certutil.-d.' . ($nss === '' ? 'exit' : 'out'), $nss === '' ? '255' : $nss);
    }

    return run_lenv(['cert', 'status'], scratch_dir(), '', $host);
}

function fake_pem(string $body): string
{
    return "-----BEGIN CERTIFICATE-----\n" . chunk_split(base64_encode($body), 64, "\n") . "-----END CERTIFICATE-----\n";
}

// The tests below need the path of `lenv cert status` that reads the anchor file. macOS asks the
// keychain. On WSL, and on a distribution Lenv does not recognize, the status is "unknown for this
// platform". Lenv decides which path it takes, so the tests ask it, once.
$certStatusReadsTheAnchor = PHP_OS_FAMILY === 'Linux'
    && !str_contains(cert_status(fake_pem('probe'), fake_pem('probe'))['output'], 'unknown for this platform');

if ($certStatusReadsTheAnchor) {
    test('cert: the CA is trusted when the system anchor holds the certificate Lando uses now', function () {
        $result = cert_status(fake_pem('current CA'), fake_pem('current CA'));

        assert_same(0, $result['exit'], $result['output']);
        assert_contains('installed', $result['output']);
    });

    test('cert: the same certificate with other line breaks still counts', function () {
        $result = cert_status(fake_pem('current CA'), str_replace("\n", "\r\n", fake_pem('current CA')) . "\n");

        assert_same(0, $result['exit'], $result['output']);
    });

    test('cert: an anchor that holds another certificate is not trust: Lando made a new CA since', function () {
        $result = cert_status(fake_pem('current CA'), fake_pem('the CA of an older Lando install'));

        assert_same(1, $result['exit'], $result['output']);
        assert_contains('not fully installed', $result['output']);
        assert_contains('another certificate', $result['output']);
        assert_contains('lenv cert', $result['output']);
    });

    test('cert: no anchor file, no trust', function () {
        $result = cert_status(fake_pem('current CA'), null);

        assert_same(1, $result['exit'], $result['output']);
        assert_contains('not installed', $result['output']);
    });

    // `sudo cp` with a umask of 077 leaves the anchor readable by root only. A file Lenv cannot
    // read is not "another certificate": `lenv cert` would copy over it for ever and change nothing.
    if (function_exists('posix_getuid') && posix_getuid() !== 0) {
        test('cert: an anchor the user cannot read counts as installed: unreadable is not another certificate', function () {
            $result = cert_status(fake_pem('current CA'), fake_pem('current CA'), null, 0000);

            assert_same(0, $result['exit'], $result['output']);
            assert_not_contains('another certificate', $result['output']);
        });
    }

    // Chromium and Edge read their own database. The nickname there is the same for every Lando
    // CA, so a certificate under it is not enough either.
    test('cert: the browser database counts when it holds the certificate Lando uses now', function () {
        $result = cert_status(fake_pem('current CA'), fake_pem('current CA'), fake_pem('current CA'));

        assert_same(0, $result['exit'], $result['output']);
        assert_contains('installed', $result['output']);
    });

    test('cert: the browser database with the certificate of an older Lando install is not trust', function () {
        $result = cert_status(fake_pem('current CA'), fake_pem('current CA'), fake_pem('the CA of an older Lando install'));

        assert_same(1, $result['exit'], $result['output']);
        assert_contains('System trust store:       installed', $result['output']);
        assert_contains('Browser NSS (Chromium/Edge): not installed', $result['output']);
    });

    test('cert: the browser database without Lando\'s nickname is not trust', function () {
        $result = cert_status(fake_pem('current CA'), fake_pem('current CA'), '');

        assert_same(1, $result['exit'], $result['output']);
        assert_contains('Browser NSS (Chromium/Edge): not installed', $result['output']);
    });
}
