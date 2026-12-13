<?php
// Lenv diagnostic page — local development only, do not commit.
// Lando sets LANDO=ON in its containers. Anywhere else (production, if a copy is committed by
// mistake) the page answers 404 and shows nothing.
if (getenv('LANDO') !== 'ON') {
    http_response_code(404);
    exit;
}

if (!extension_loaded('xdebug')) {
    echo '<h2 style="font-family:sans-serif;color:#c00">Xdebug is NOT loaded.</h2>';
    echo '<p style="font-family:sans-serif">Run <code>lenv xdebug on</code> or choose <code>debug</code> in <code>lenv update</code> then <code>lando rebuild -y</code>.</p>';
    exit;
}

xdebug_info();
