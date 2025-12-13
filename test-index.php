<?php
ini_set('display_errors', 1);
error_reporting(E_ALL);

echo "Testing index.php step by step...<br><br>";

require __DIR__ . '/vendor/autoload.php';

use Slim\Factory\AppFactory;
use Slim\Routing\RouteCollectorProxy;
use App\Middleware\AuthMiddleware;
use App\Controllers\AuthController;
use App\Controllers\ProfileController;
use App\Controllers\MealPlanController;
use App\Controllers\PaymentController;
use App\Controllers\FamilyTodoController;

echo "1. Imports OK<br>";

$config = require __DIR__ . '/config/config.php';
if (file_exists(__DIR__ . '/config/config.local.php')) {
    $localConfig = require __DIR__ . '/config/config.local.php';
    $config = array_replace_recursive($config, $localConfig);
}
echo "2. Config OK<br>";

date_default_timezone_set($config['app']['timezone'] ?? 'Europe/Berlin');

$dbPath = $config['database']['path'];
$db = new PDO('sqlite:' . $dbPath);
$db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$db->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
$db->exec('PRAGMA foreign_keys = ON');
echo "3. Database OK<br>";

// Test migrate script
try {
    require_once __DIR__ . '/scripts/migrate.php';
    echo "4. Migrate OK<br>";
} catch (Throwable $e) {
    die("4. Migrate FAILED: " . $e->getMessage());
}

$app = AppFactory::create();
echo "5. App created OK<br>";

$app->addErrorMiddleware($config['app']['debug'], true, true);
$app->addBodyParsingMiddleware();
echo "6. Middleware OK<br>";

// Controllers
try {
    $authController = new AuthController($db, $config);
    $profileController = new ProfileController($db, $config);
    $mealPlanController = new MealPlanController($db, $config);
    $paymentController = new PaymentController($db, $config);
    $familyTodoController = new FamilyTodoController($db, $config);
    echo "7. Controllers OK<br>";
} catch (Throwable $e) {
    die("7. Controllers FAILED: " . $e->getMessage() . " in " . $e->getFile() . ":" . $e->getLine());
}

$authMiddleware = new AuthMiddleware($config);
echo "8. AuthMiddleware OK<br>";

// Add a test route
$app->post('/api/auth/login', [$authController, 'login']);
echo "9. Login route OK<br>";

echo "<br><b>All index.php components work!</b>";
