<?php

declare(strict_types=1);

/**
 * FamilyMeal API - Entry Point
 *
 * Version für flache Struktur (alles in public_html)
 */

require __DIR__ . '/vendor/autoload.php';

use Slim\Factory\AppFactory;
use Slim\Routing\RouteCollectorProxy;
use App\Middleware\AuthMiddleware;
use App\Controllers\AuthController;
use App\Controllers\ProfileController;
use App\Controllers\MealPlanController;
use App\Controllers\PaymentController;

// Load config
$config = require __DIR__ . '/config/config.php';
if (file_exists(__DIR__ . '/config/config.local.php')) {
    $localConfig = require __DIR__ . '/config/config.local.php';
    $config = array_replace_recursive($config, $localConfig);
}

// Set timezone
date_default_timezone_set($config['app']['timezone'] ?? 'Europe/Berlin');

// Database connection
$dbPath = $config['database']['path'];
$dbDir = dirname($dbPath);

if (!is_dir($dbDir)) {
    mkdir($dbDir, 0755, true);
}

$db = new PDO('sqlite:' . $dbPath);
$db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$db->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
$db->exec('PRAGMA foreign_keys = ON');

// Initialize database if needed
if (!file_exists($dbPath) || filesize($dbPath) === 0) {
    $schema = file_get_contents(__DIR__ . '/database/schema.sql');
    $db->exec($schema);
}

// Auto-run migrations
require_once __DIR__ . '/scripts/migrate.php';

// Create Slim app
$app = AppFactory::create();

// Add error middleware
$app->addErrorMiddleware($config['app']['debug'], true, true);

// Add body parsing middleware
$app->addBodyParsingMiddleware();

// CORS middleware
$app->add(function ($request, $handler) {
    $response = $handler->handle($request);
    return $response
        ->withHeader('Access-Control-Allow-Origin', '*')
        ->withHeader('Access-Control-Allow-Headers', 'Content-Type, Authorization')
        ->withHeader('Access-Control-Allow-Methods', 'GET, POST, PUT, DELETE, OPTIONS');
});

// Handle preflight
$app->options('/{routes:.+}', function ($request, $response) {
    return $response;
});

// Initialize controllers
$authController = new AuthController($db, $config);
$profileController = new ProfileController($db, $config);
$mealPlanController = new MealPlanController($db, $config);
$paymentController = new PaymentController($db, $config);

// Auth middleware
$authMiddleware = new AuthMiddleware($config);

// ==========================================
// PUBLIC ROUTES
// ==========================================

$app->get('/', function ($request, $response) {
    $response->getBody()->write(json_encode([
        'name' => 'FamilyMeal API',
        'version' => '1.0.0',
        'status' => 'running',
    ]));
    return $response->withHeader('Content-Type', 'application/json');
});

// Auth routes (public)
$app->post('/api/auth/register', [$authController, 'register']);
$app->post('/api/auth/login', [$authController, 'login']);
$app->get('/api/auth/verify', [$authController, 'verifyEmail']);
$app->post('/api/auth/forgot-password', [$authController, 'forgotPassword']);
$app->post('/api/auth/reset-password', [$authController, 'resetPassword']);
$app->post('/api/auth/resend-verification', [$authController, 'resendVerification']);
$app->post('/api/auth/check-password', [$authController, 'checkPasswordStrength']);

// Stripe webhook (public, but verified via signature)
$app->post('/api/webhooks/stripe', [$paymentController, 'webhook']);

// Payment plans (public)
$app->get('/api/plans', [$paymentController, 'plans']);

// TEMP: Send email as public route for testing
$app->post('/api/send-email-test', function ($request, $response) use ($mealPlanController, $config) {
    // Manual auth check
    $authHeader = $request->getHeader('Authorization')[0] ?? '';
    $token = str_replace('Bearer ', '', $authHeader);

    try {
        $decoded = \Firebase\JWT\JWT::decode(
            $token,
            new \Firebase\JWT\Key($config['jwt']['secret'], $config['jwt']['algorithm'])
        );
        $request = $request->withAttribute('user_id', $decoded->user_id ?? null);
        $request = $request->withAttribute('family_id', $decoded->family_id ?? null);
        return $mealPlanController->sendPlanEmail($request, $response);
    } catch (\Exception $e) {
        $response->getBody()->write(json_encode(['success' => false, 'error' => 'Auth failed: ' . $e->getMessage()]));
        return $response->withStatus(401)->withHeader('Content-Type', 'application/json');
    }
});

// ==========================================
// PROTECTED ROUTES (require auth)
// ==========================================

$app->group('/api', function (RouteCollectorProxy $group) use (
    $authController,
    $profileController,
    $mealPlanController,
    $paymentController
) {
    // Current user
    $group->get('/auth/me', [$authController, 'me']);
    $group->post('/auth/change-password', [$authController, 'changePassword']);

    // Profiles
    $group->get('/profiles', [$profileController, 'index']);
    $group->post('/profiles', [$profileController, 'create']);
    $group->get('/profiles/{id}', [$profileController, 'show']);
    $group->put('/profiles/{id}', [$profileController, 'update']);
    $group->delete('/profiles/{id}', [$profileController, 'delete']);

    // Profile preferences
    $group->post('/profiles/{id}/preferences/ingredient', [$profileController, 'setIngredientPreference']);
    $group->post('/profiles/{id}/preferences/category', [$profileController, 'setCategoryPreference']);
    $group->post('/profiles/{id}/preferences/bulk', [$profileController, 'setBulkPreferences']);

    // Profile weight
    $group->get('/profiles/{id}/weight', [$profileController, 'weightHistory']);
    $group->post('/profiles/{id}/weight', [$profileController, 'recordWeight']);

    // Meal Plans
    $group->post('/meal-plans/generate', [$mealPlanController, 'generate']);
    $group->get('/meal-plans/current', [$mealPlanController, 'current']);
    $group->get('/meal-plans/history', [$mealPlanController, 'history']);
    $group->get('/meal-plans/{id}', [$mealPlanController, 'show']);
    $group->post('/meal-plans/{id}/activate', [$mealPlanController, 'activate']);
    $group->post('/meal-plans/{id}/rate', [$mealPlanController, 'rate']);
    $group->post('/meal-plans/{id}/send-email', [$mealPlanController, 'sendEmail']);
    $group->get('/meal-plans/{id}/shopping-list', [$mealPlanController, 'generateShoppingList']);
    $group->post('/meal-plans/items/{item_id}/cooked', [$mealPlanController, 'markCooked']);

    // Payments
    $group->get('/subscription/status', [$paymentController, 'status']);
    $group->post('/subscription/checkout', [$paymentController, 'createCheckout']);
    $group->post('/subscription/portal', [$paymentController, 'createPortal']);
    $group->post('/subscription/cancel', [$paymentController, 'cancel']);
    $group->get('/payments/history', [$paymentController, 'history']);

    // Send email with meal plan or shopping list
    $group->post('/send-email', [$mealPlanController, 'sendPlanEmail']);

})->add($authMiddleware);

// ==========================================
// INGREDIENT & RECIPE DATA (protected)
// ==========================================

$app->group('/api/data', function (RouteCollectorProxy $group) use ($db) {
    // Get ingredient categories
    $group->get('/categories', function ($request, $response) use ($db) {
        $stmt = $db->query("SELECT * FROM ingredient_categories ORDER BY sort_order");
        $categories = $stmt->fetchAll();

        $response->getBody()->write(json_encode(['success' => true, 'categories' => $categories]));
        return $response->withHeader('Content-Type', 'application/json');
    });

    // Get ingredients (with search)
    $group->get('/ingredients', function ($request, $response) use ($db) {
        $params = $request->getQueryParams();
        $search = $params['search'] ?? '';
        $categoryId = $params['category_id'] ?? null;
        $limit = min(500, (int) ($params['limit'] ?? 50));

        $sql = "SELECT i.*, ic.name_de as category_name
                FROM ingredients i
                JOIN ingredient_categories ic ON ic.id = i.category_id
                WHERE i.is_active = 1";
        $bindings = [];

        if ($search) {
            $sql .= " AND (i.name_de LIKE :search OR i.aliases LIKE :search)";
            $bindings['search'] = "%{$search}%";
        }
        if ($categoryId) {
            $sql .= " AND i.category_id = :category_id";
            $bindings['category_id'] = $categoryId;
        }

        $sql .= " ORDER BY i.name_de LIMIT {$limit}";

        $stmt = $db->prepare($sql);
        $stmt->execute($bindings);
        $ingredients = $stmt->fetchAll();

        $response->getBody()->write(json_encode(['success' => true, 'ingredients' => $ingredients]));
        return $response->withHeader('Content-Type', 'application/json');
    });

    // Search recipes
    $group->get('/recipes', function ($request, $response) use ($db) {
        $params = $request->getQueryParams();
        $search = $params['search'] ?? '';
        $mealType = $params['meal_type'] ?? null;
        $limit = min(50, (int) ($params['limit'] ?? 20));

        $sql = "SELECT * FROM recipes WHERE is_active = 1 AND is_approved = 1";
        $bindings = [];

        if ($search) {
            $sql .= " AND (name_de LIKE :search OR description_de LIKE :search)";
            $bindings['search'] = "%{$search}%";
        }
        if ($mealType) {
            $sql .= " AND meal_type = :meal_type";
            $bindings['meal_type'] = $mealType;
        }

        $sql .= " ORDER BY name_de LIMIT {$limit}";

        $stmt = $db->prepare($sql);
        $stmt->execute($bindings);
        $recipes = $stmt->fetchAll();

        $response->getBody()->write(json_encode(['success' => true, 'recipes' => $recipes]));
        return $response->withHeader('Content-Type', 'application/json');
    });

    // Get single recipe with ingredients
    $group->get('/recipes/{id}', function ($request, $response, array $args) use ($db) {
        $recipeId = (int) $args['id'];

        $stmt = $db->prepare("SELECT * FROM recipes WHERE id = :id AND is_active = 1");
        $stmt->execute(['id' => $recipeId]);
        $recipe = $stmt->fetch();

        if (!$recipe) {
            $response->getBody()->write(json_encode(['success' => false, 'error' => 'Nicht gefunden']));
            return $response->withStatus(404)->withHeader('Content-Type', 'application/json');
        }

        // Get ingredients
        $stmt = $db->prepare("
            SELECT ri.*, i.name_de, i.calories_per_100g, ic.name_de as category
            FROM recipe_ingredients ri
            JOIN ingredients i ON i.id = ri.ingredient_id
            JOIN ingredient_categories ic ON ic.id = i.category_id
            WHERE ri.recipe_id = :recipe_id
            ORDER BY ri.sort_order
        ");
        $stmt->execute(['recipe_id' => $recipeId]);
        $recipe['ingredients'] = $stmt->fetchAll();

        // Get tags
        $stmt = $db->prepare("SELECT tag FROM recipe_tags WHERE recipe_id = :recipe_id");
        $stmt->execute(['recipe_id' => $recipeId]);
        $recipe['tags'] = array_column($stmt->fetchAll(), 'tag');

        $response->getBody()->write(json_encode(['success' => true, 'recipe' => $recipe]));
        return $response->withHeader('Content-Type', 'application/json');
    });
})->add($authMiddleware);

// Catch-all for 404
$app->map(['GET', 'POST', 'PUT', 'DELETE'], '/{routes:.+}', function ($request, $response) {
    $response->getBody()->write(json_encode([
        'success' => false,
        'error' => 'Endpoint nicht gefunden',
    ]));
    return $response->withStatus(404)->withHeader('Content-Type', 'application/json');
});

$app->run();
