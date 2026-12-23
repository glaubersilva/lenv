<?php
// lenv cert status: the Lando CA counts as trusted only when the certificate the system trusts is
// the one Lando uses now. Lando makes a new CA when ~/.lando/certs is lost or Lando is reinstalled,
// and the old one stays in the system store under the same file name.

/**
 * Run `lenv cert status` for a home folder whose Lando CA is $ca, with $anchor as the content of
 * the system anchor file (null: no file). $nss is what the browser database holds under Lando's
 * nickname: a PEM text, '' for no such nickname, null for a machine without that database.
 * Returns ['exit' => int, 'output' => string].
 */
function cert_status(string $ca, ?string $anchor, ?string $nss = null): array
{
    $home = scratch_dir();
    mkdir($home . '/.lando/certs', 0755, true);
    file_put_contents($home . '/.lando/certs/LandoCA.crt', $ca);
    $anchorFile = scratch_dir() . '/lndo-site-ca.crt';
    if ($anchor !== null) {
        file_put_contents($anchorFile, $anchor);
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

if (PHP_OS_FAMILY === 'Linux' && !getenv('WSL_DISTRO_NAME')) {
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
