<?php
ini_set('display_errors', 1);
error_reporting(E_ALL);

// Simulate a POST to /api/auth/login
$_SERVER['REQUEST_METHOD'] = 'POST';
$_SERVER['REQUEST_URI'] = '/api/auth/login';
$_SERVER['CONTENT_TYPE'] = 'application/json';

require __DIR__ . '/vendor/autoload.php';

use Slim\Factory\AppFactory;
use Slim\Routing\RouteCollectorProxy;
use App\Middleware\AuthMiddleware;
use App\Controllers\AuthController;
use App\Controllers\ProfileController;
use App\Controllers\MealPlanController;
use App\Controllers\PaymentController;
use App\Controllers\FamilyTodoController;

$config = require __DIR__ . '/config/config.php';
if (file_exists(__DIR__ . '/config/config.local.php')) {
    $localConfig = require __DIR__ . '/config/config.local.php';
    $config = array_replace_recursive($config, $localConfig);
}

date_default_timezone_set($config['app']['timezone'] ?? 'Europe/Berlin');

$dbPath = $config['database']['path'];
$db = new PDO('sqlite:' . $dbPath);
$db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$db->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
$db->exec('PRAGMA foreign_keys = ON');

try {
    require_once __DIR__ . '/scripts/migrate.php';
} catch (Throwable $e) {
    die("Migrate error: " . $e->getMessage());
}

$app = AppFactory::create();

$app->addErrorMiddleware(true, true, true);
$app->addBodyParsingMiddleware();

// CORS middleware
$app->add(function ($request, $handler) {
    $response = $handler->handle($request);
    return $response
        ->withHeader('Access-Control-Allow-Origin', '*')
        ->withHeader('Access-Control-Allow-Headers', 'Content-Type, Authorization')
        ->withHeader('Access-Control-Allow-Methods', 'GET, POST, PUT, DELETE, OPTIONS');
});

$app->options('/{routes:.+}', function ($request, $response) {
    return $response;
});

$authController = new AuthController($db, $config);
$profileController = new ProfileController($db, $config);
$mealPlanController = new MealPlanController($db, $config);
$paymentController = new PaymentController($db, $config);
$familyTodoController = new FamilyTodoController($db, $config);

$authMiddleware = new AuthMiddleware($config);

// Public routes
$app->get('/', function ($request, $response) {
    $response->getBody()->write(json_encode(['status' => 'running']));
    return $response->withHeader('Content-Type', 'application/json');
});

$app->post('/api/auth/login', [$authController, 'login']);
$app->post('/api/auth/register', [$authController, 'register']);

// Protected group
$app->group('/api', function (RouteCollectorProxy $group) use (
    $authController,
    $profileController,
    $mealPlanController,
    $paymentController,
    $familyTodoController
) {
    $group->get('/auth/me', [$authController, 'me']);
    $group->get('/profiles', [$profileController, 'index']);
    $group->get('/todos', [$familyTodoController, 'index']);
})->add($authMiddleware);

// Family settings routes
$app->get('/api/family/settings', function ($request, $response) use ($db, $config) {
    $response->getBody()->write(json_encode(['success' => true, 'settings' => []]));
    return $response->withHeader('Content-Type', 'application/json');
});

$app->post('/api/family/settings', function ($request, $response) use ($db, $config) {
    $response->getBody()->write(json_encode(['success' => true]));
    return $response->withHeader('Content-Type', 'application/json');
});

$app->get('/api/family/week-plan', function ($request, $response) use ($db, $config) {
    $response->getBody()->write(json_encode(['success' => true, 'days' => []]));
    return $response->withHeader('Content-Type', 'application/json');
});

// 404
$app->map(['GET', 'POST', 'PUT', 'DELETE'], '/{routes:.+}', function ($request, $response) {
    $response->getBody()->write(json_encode(['error' => 'Not found']));
    return $response->withStatus(404)->withHeader('Content-Type', 'application/json');
});

echo "App configured, about to run...<br>";

try {
    $app->run();
} catch (Throwable $e) {
    echo "RUN ERROR: " . $e->getMessage() . "<br>";
    echo "File: " . $e->getFile() . "<br>";
    echo "Line: " . $e->getLine() . "<br>";
    echo "Trace: <pre>" . $e->getTraceAsString() . "</pre>";
}
