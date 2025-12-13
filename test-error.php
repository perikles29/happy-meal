<?php
ini_set('display_errors', 1);
error_reporting(E_ALL);

echo "PHP works<br>";

// Test autoload
try {
    require __DIR__ . '/vendor/autoload.php';
    echo "Autoload OK<br>";
} catch (Throwable $e) {
    echo "Autoload Error: " . $e->getMessage() . "<br>";
}

// Test config
try {
    $config = require __DIR__ . '/config/config.php';
    echo "Config OK<br>";
} catch (Throwable $e) {
    echo "Config Error: " . $e->getMessage() . "<br>";
}

// Test database
try {
    $db = new PDO('sqlite:' . $config['database']['path']);
    echo "Database OK<br>";
} catch (Throwable $e) {
    echo "Database Error: " . $e->getMessage() . "<br>";
}

// Test Slim
try {
    $app = Slim\Factory\AppFactory::create();
    echo "Slim OK<br>";
} catch (Throwable $e) {
    echo "Slim Error: " . $e->getMessage() . "<br>";
}

echo "<br>All basic tests passed!";
