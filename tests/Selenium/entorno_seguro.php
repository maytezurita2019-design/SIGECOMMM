<?php

// Protección reconstruida durante la recuperación; no es la versión eliminada.
// Este archivo no inicia Laravel ni abre una conexión PostgreSQL.
$sigecomTestUrl = rtrim((string) getenv('SIGECOM_TEST_URL'), '/');
$sigecomTestDb = (string) getenv('SIGECOM_TEST_DB');
$sigecomUrlParts = parse_url($sigecomTestUrl);

if (
    getenv('SIGECOM_SELENIUM_ALLOW_WRITES') !== '1'
    || !is_array($sigecomUrlParts)
    || !in_array($sigecomUrlParts['scheme'] ?? '', ['http', 'https'], true)
    || !in_array($sigecomUrlParts['host'] ?? '', ['localhost', '127.0.0.1', '::1'], true)
    || !isset($sigecomUrlParts['port'])
    || in_array($sigecomUrlParts['port'], [80, 443, 8000], true)
    || isset($sigecomUrlParts['user']) || isset($sigecomUrlParts['pass'])
    || isset($sigecomUrlParts['query']) || isset($sigecomUrlParts['fragment'])
    || !preg_match('/^(sigecom_ci_[a-z0-9_]+|sigecom_pruebas|combustible_gams_pruebas)$/', $sigecomTestDb)
    || !getenv('SIGECOM_TEST_EMAIL')
    || !getenv('SIGECOM_TEST_PASSWORD')
) {
    fwrite(STDERR, "Selenium bloqueado: configura un servidor y una base exclusivos de pruebas, credenciales y autorización explícita. Consulta README.md de esta carpeta.\n");
    exit(1);
}

function sigecomSeleniumUrl(string $path = ''): string
{
    return rtrim((string) getenv('SIGECOM_TEST_URL'), '/') . $path;
}
