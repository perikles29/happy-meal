<?php
ini_set('display_errors', 1);
error_reporting(E_ALL);

require __DIR__ . '/vendor/autoload.php';

use Slim\Factory\AppFactory;
use Slim\Routing\RouteCollectorProxy;

echo "Starting route test...<br>";

$config = require __DIR__ . '/config/config.php';
if (file_exists(__DIR__ . '/config/config.local.php')) {
    $localConfig = require __DIR__ . '/config/config.local.php';
    $config = array_replace_recursive($config, $localConfig);
}

$db = new PDO('sqlite:' . $config['database']['path']);
$db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

$app = AppFactory::create();

echo "1. App created<br>";

// Test health route
$app->get('/api/health', function ($request, $response) {
    $response->getBody()->write(json_encode(['status' => 'ok']));
    return $response->withHeader('Content-Type', 'application/json');
});

echo "2. Health route OK<br>";

// Test family settings route
try {
    $app->get('/api/family/settings', function ($request, $response) use ($db, $config) {
        $response->getBody()->write(json_encode(['test' => 'ok']));
        return $response->withHeader('Content-Type', 'application/json');
    });
    echo "3. Family settings GET route OK<br>";
} catch (Throwable $e) {
    echo "3. Family settings GET route ERROR: " . $e->getMessage() . "<br>";
}

try {
    $app->post('/api/family/settings', function ($request, $response) use ($db, $config) {
        $response->getBody()->write(json_encode(['test' => 'ok']));
        return $response->withHeader('Content-Type', 'application/json');
    });
    echo "4. Family settings POST route OK<br>";
} catch (Throwable $e) {
    echo "4. Family settings POST route ERROR: " . $e->getMessage() . "<br>";
}

try {
    $app->get('/api/family/week-plan', function ($request, $response) use ($db, $config) {
        $response->getBody()->write(json_encode(['test' => 'ok']));
        return $response->withHeader('Content-Type', 'application/json');
    });
    echo "5. Week plan route OK<br>";
} catch (Throwable $e) {
    echo "5. Week plan route ERROR: " . $e->getMessage() . "<br>";
}

// Test loading controllers
try {
    require_once __DIR__ . '/src/Controllers/AuthController.php';
    echo "6. AuthController OK<br>";
} catch (Throwable $e) {
    echo "6. AuthController ERROR: " . $e->getMessage() . "<br>";
}

try {
    require_once __DIR__ . '/src/Controllers/ProfileController.php';
    echo "7. ProfileController OK<br>";
} catch (Throwable $e) {
    echo "7. ProfileController ERROR: " . $e->getMessage() . "<br>";
}

try {
    require_once __DIR__ . '/src/Controllers/MealPlanController.php';
    echo "8. MealPlanController OK<br>";
} catch (Throwable $e) {
    echo "8. MealPlanController ERROR: " . $e->getMessage() . "<br>";
}

try {
    require_once __DIR__ . '/src/Controllers/PaymentController.php';
    echo "9. PaymentController OK<br>";
} catch (Throwable $e) {
    echo "9. PaymentController ERROR: " . $e->getMessage() . "<br>";
}

try {
    require_once __DIR__ . '/src/Controllers/FamilyTodoController.php';
    echo "10. FamilyTodoController OK<br>";
} catch (Throwable $e) {
    echo "10. FamilyTodoController ERROR: " . $e->getMessage() . "<br>";
}

try {
    require_once __DIR__ . '/src/Middleware/AuthMiddleware.php';
    echo "11. AuthMiddleware OK<br>";
} catch (Throwable $e) {
    echo "11. AuthMiddleware ERROR: " . $e->getMessage() . "<br>";
}

echo "<br>All route tests passed!";
