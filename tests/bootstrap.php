<?php

use Illuminate\Database\Connection;

require_once dirname(__DIR__).'/vendor/autoload.php';

// Laravel también consulta $_SERVER, que puede conservar los valores del proceso padre.
foreach (['APP_ENV', 'APP_CONFIG_CACHE', 'APP_MAINTENANCE_DRIVER', 'BCRYPT_ROUNDS',
    'BROADCAST_CONNECTION', 'CACHE_STORE', 'DB_CONNECTION', 'DB_DATABASE', 'DB_URL',
    'MAIL_MAILER', 'QUEUE_CONNECTION', 'SESSION_DRIVER'] as $variable) {
    if (isset($_ENV[$variable])) {
        $_SERVER[$variable] = $_ENV[$variable];
    }
}

if (!in_array('sqlite', PDO::getAvailableDrivers(), true)) {
    throw new RuntimeException('Habilita pdo_sqlite en el PHP que ejecuta PHPUnit.');
}

if (is_file(dirname(__DIR__).'/bootstrap/cache/config.testing.php')) {
    throw new RuntimeException('Retira bootstrap/cache/config.testing.php para ejecutar PHPUnit sin configuración en caché.');
}

Connection::resolverFor('pgsql', static function (): never {
    throw new LogicException('El entorno PHPUnit de SIGECOM bloquea las conexiones PostgreSQL. Usa SQLite en memoria.');
});
