<?php

// Las pruebas usan una base PostgreSQL propia (las migraciones usan CHECK, índices
// parciales y tsvector, que SQLite no soporta) y nunca deben tocar la de desarrollo.
// Las variables DB_* del contenedor tienen prioridad sobre phpunit.xml, por eso se fijan aquí.
const TEST_DATABASE = 'riesgo_academico_test';

$settings = ['DB_CONNECTION' => 'pgsql', 'DB_DATABASE' => TEST_DATABASE, 'DB_URL' => ''];
foreach ($settings as $key => $value) {
    putenv("$key=$value");
    $_ENV[$key] = $value;
    $_SERVER[$key] = $value;
}

// Crea la base de pruebas si todavía no existe.
$host = getenv('DB_HOST') ?: 'db';
$port = getenv('DB_PORT') ?: '5432';
$admin = new PDO("pgsql:host={$host};port={$port};dbname=postgres", getenv('DB_USERNAME') ?: 'riesgo', getenv('DB_PASSWORD') ?: 'riesgo');
$exists = $admin->query("SELECT 1 FROM pg_database WHERE datname = '".TEST_DATABASE."'")->fetchColumn();
if (! $exists) {
    $admin->exec('CREATE DATABASE '.TEST_DATABASE);
}
unset($admin);

require __DIR__.'/../vendor/autoload.php';
