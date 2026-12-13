<?php
// Lenv diagnostic page — local development only, do not commit.
// Lando sets LANDO=ON in its containers. Anywhere else (production, if a copy is committed by
// mistake) the page answers 404 and shows nothing.
if (getenv('LANDO') !== 'ON') {
    http_response_code(404);
    exit;
}

phpinfo();
