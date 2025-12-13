<?php
ini_set('display_errors', 1);
error_reporting(E_ALL);

echo "Testing migrate.php...<br>";

$config = require __DIR__ . '/config/config.php';
if (file_exists(__DIR__ . '/config/config.local.php')) {
    $localConfig = require __DIR__ . '/config/config.local.php';
    $config = array_replace_recursive($config, $localConfig);
}

$db = new PDO('sqlite:' . $config['database']['path']);
$db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

echo "DB connected<br>";

try {
    require_once __DIR__ . '/scripts/migrate.php';
    echo "Migrate script OK<br>";
} catch (Throwable $e) {
    echo "Migrate ERROR: " . $e->getMessage() . "<br>";
    echo "File: " . $e->getFile() . "<br>";
    echo "Line: " . $e->getLine() . "<br>";
}

echo "<br>Done!";
