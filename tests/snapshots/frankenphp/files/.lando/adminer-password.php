<?php
// Mounted into Adminer's plugins-enabled/ by Lenv. Lando's Postgres accepts any password, and
// Adminer refuses to log in to such a server. With this plugin the password "lenv" is checked
// here and the connection is made without a password. Other credentials (admin/admin on MySQL
// and MariaDB) work as usual.
return new Adminer\Password(password_hash('lenv', PASSWORD_DEFAULT));
