<?php
/**
 * FamilyMeal API - Entry Point
 */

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
$dbDir = dirname($dbPath);
if (!is_dir($dbDir)) {
    mkdir($dbDir, 0755, true);
}

$db = new PDO('sqlite:' . $dbPath);
$db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$db->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
$db->exec('PRAGMA foreign_keys = ON');

if (!file_exists($dbPath) || filesize($dbPath) === 0) {
    $schema = file_get_contents(__DIR__ . '/database/schema.sql');
    $db->exec($schema);
}

require_once __DIR__ . '/scripts/migrate.php';

$app = AppFactory::create();
$app->addErrorMiddleware($config['app']['debug'] ?? false, true, true);
$app->addBodyParsingMiddleware();

// CORS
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

// Controllers
$authController = new AuthController($db, $config);
$profileController = new ProfileController($db, $config);
$mealPlanController = new MealPlanController($db, $config);
$paymentController = new PaymentController($db, $config);
$familyTodoController = new FamilyTodoController($db, $config);
$authMiddleware = new AuthMiddleware($config);

// PUBLIC ROUTES
$app->get('/', function ($request, $response) {
    $response->getBody()->write(json_encode(['name' => 'FamilyMeal API', 'status' => 'running']));
    return $response->withHeader('Content-Type', 'application/json');
});

$app->post('/api/auth/register', [$authController, 'register']);
$app->post('/api/auth/login', [$authController, 'login']);
$app->get('/api/auth/verify', [$authController, 'verifyEmail']);
$app->post('/api/auth/forgot-password', [$authController, 'forgotPassword']);
$app->post('/api/auth/reset-password', [$authController, 'resetPassword']);
$app->post('/api/auth/resend-verification', [$authController, 'resendVerification']);
$app->post('/api/auth/check-password', [$authController, 'checkPasswordStrength']);
$app->post('/api/webhooks/stripe', [$paymentController, 'webhook']);
$app->get('/api/plans', [$paymentController, 'plans']);

// PROTECTED ROUTES
$app->group('/api', function (RouteCollectorProxy $group) use (
    $authController, $profileController, $mealPlanController, $paymentController, $familyTodoController
) {
    $group->get('/auth/me', [$authController, 'me']);
    $group->post('/auth/change-password', [$authController, 'changePassword']);

    $group->get('/profiles', [$profileController, 'index']);
    $group->post('/profiles', [$profileController, 'create']);
    $group->get('/profiles/{id}', [$profileController, 'show']);
    $group->put('/profiles/{id}', [$profileController, 'update']);
    $group->delete('/profiles/{id}', [$profileController, 'delete']);
    $group->post('/profiles/{id}/preferences/ingredient', [$profileController, 'setIngredientPreference']);
    $group->post('/profiles/{id}/preferences/category', [$profileController, 'setCategoryPreference']);
    $group->post('/profiles/{id}/preferences/bulk', [$profileController, 'setBulkPreferences']);
    $group->get('/profiles/{id}/weight', [$profileController, 'weightHistory']);
    $group->post('/profiles/{id}/weight', [$profileController, 'recordWeight']);

    $group->post('/meal-plans/generate', [$mealPlanController, 'generate']);
    $group->post('/meal-plans/generate-from-leftovers', [$mealPlanController, 'generateFromLeftovers']);
    $group->get('/meal-plans/current', [$mealPlanController, 'current']);
    $group->get('/meal-plans/history', [$mealPlanController, 'history']);
    $group->get('/meal-plans/day-plans', [$mealPlanController, 'getDayPlans']);
    $group->get('/meal-plans/{id}', [$mealPlanController, 'show']);
    $group->post('/meal-plans/{id}/activate', [$mealPlanController, 'activate']);
    $group->post('/meal-plans/{id}/rate', [$mealPlanController, 'rate']);
    $group->post('/meal-plans/{id}/send-email', [$mealPlanController, 'sendEmail']);
    $group->get('/meal-plans/{id}/shopping-list', [$mealPlanController, 'generateShoppingList']);
    $group->post('/meal-plans/items/{item_id}/cooked', [$mealPlanController, 'markCooked']);

    $group->get('/subscription/status', [$paymentController, 'status']);
    $group->post('/subscription/checkout', [$paymentController, 'createCheckout']);
    $group->post('/subscription/portal', [$paymentController, 'createPortal']);
    $group->post('/subscription/cancel', [$paymentController, 'cancel']);
    $group->get('/payments/history', [$paymentController, 'history']);

    $group->post('/send-email', [$mealPlanController, 'sendPlanEmail']);

    $group->get('/todos', [$familyTodoController, 'index']);
    $group->get('/todos/upcoming', [$familyTodoController, 'upcoming']);
    $group->post('/todos', [$familyTodoController, 'create']);
    $group->get('/todos/{id}', [$familyTodoController, 'show']);
    $group->put('/todos/{id}', [$familyTodoController, 'update']);
    $group->patch('/todos/{id}/status', [$familyTodoController, 'updateStatus']);
    $group->delete('/todos/{id}', [$familyTodoController, 'delete']);
})->add($authMiddleware);

// FAMILY SETTINGS (with inline auth)
$app->get('/api/family/settings', function ($request, $response) use ($db, $config) {
    $authHeader = $request->getHeader('Authorization')[0] ?? '';
    $token = str_replace('Bearer ', '', $authHeader);
    try {
        $decoded = \Firebase\JWT\JWT::decode($token, new \Firebase\JWT\Key($config['jwt']['secret'], $config['jwt']['algorithm']));
        $familyId = $decoded->family_id ?? null;
        if (!$familyId) throw new \Exception('No family_id');

        $db->exec("CREATE TABLE IF NOT EXISTS family_meal_settings (id INTEGER PRIMARY KEY AUTOINCREMENT, family_id INTEGER NOT NULL UNIQUE, daily_budget REAL DEFAULT 15.00, meal_plan_matrix TEXT DEFAULT '{}', updated_at DATETIME DEFAULT CURRENT_TIMESTAMP)");

        $stmt = $db->prepare("SELECT * FROM family_meal_settings WHERE family_id = ?");
        $stmt->execute([$familyId]);
        $settings = $stmt->fetch();

        $result = $settings ? [
            'family_id' => (int)$settings['family_id'],
            'daily_budget' => (float)$settings['daily_budget'],
            'meal_plan_matrix' => json_decode($settings['meal_plan_matrix'], true) ?: []
        ] : ['family_id' => $familyId, 'daily_budget' => 15.00, 'meal_plan_matrix' => []];

        $response->getBody()->write(json_encode(['success' => true, 'settings' => $result]));
        return $response->withHeader('Content-Type', 'application/json');
    } catch (\Exception $e) {
        $response->getBody()->write(json_encode(['success' => false, 'error' => $e->getMessage()]));
        return $response->withStatus(401)->withHeader('Content-Type', 'application/json');
    }
});

$app->post('/api/family/settings', function ($request, $response) use ($db, $config) {
    $authHeader = $request->getHeader('Authorization')[0] ?? '';
    $token = str_replace('Bearer ', '', $authHeader);
    try {
        $decoded = \Firebase\JWT\JWT::decode($token, new \Firebase\JWT\Key($config['jwt']['secret'], $config['jwt']['algorithm']));
        $familyId = $decoded->family_id ?? null;
        if (!$familyId) throw new \Exception('No family_id');

        $input = $request->getParsedBody();
        $db->exec("CREATE TABLE IF NOT EXISTS family_meal_settings (id INTEGER PRIMARY KEY AUTOINCREMENT, family_id INTEGER NOT NULL UNIQUE, daily_budget REAL DEFAULT 15.00, meal_plan_matrix TEXT DEFAULT '{}', updated_at DATETIME DEFAULT CURRENT_TIMESTAMP)");

        $stmt = $db->prepare("SELECT id FROM family_meal_settings WHERE family_id = ?");
        $stmt->execute([$familyId]);

        if ($stmt->fetch()) {
            $updates = []; $params = [];
            if (isset($input['daily_budget'])) { $updates[] = "daily_budget = ?"; $params[] = max(5, min(100, (float)$input['daily_budget'])); }
            if (isset($input['meal_plan_matrix'])) { $updates[] = "meal_plan_matrix = ?"; $params[] = json_encode($input['meal_plan_matrix']); }
            if ($updates) { $params[] = $familyId; $db->prepare("UPDATE family_meal_settings SET " . implode(", ", $updates) . ", updated_at = CURRENT_TIMESTAMP WHERE family_id = ?")->execute($params); }
        } else {
            $db->prepare("INSERT INTO family_meal_settings (family_id, daily_budget, meal_plan_matrix) VALUES (?, ?, ?)")->execute([
                $familyId, isset($input['daily_budget']) ? max(5, min(100, (float)$input['daily_budget'])) : 15.00, isset($input['meal_plan_matrix']) ? json_encode($input['meal_plan_matrix']) : '{}'
            ]);
        }
        $response->getBody()->write(json_encode(['success' => true]));
        return $response->withHeader('Content-Type', 'application/json');
    } catch (\Exception $e) {
        $response->getBody()->write(json_encode(['success' => false, 'error' => $e->getMessage()]));
        return $response->withStatus(401)->withHeader('Content-Type', 'application/json');
    }
});

$app->get('/api/family/week-plan', function ($request, $response) use ($db, $config) {
    $authHeader = $request->getHeader('Authorization')[0] ?? '';
    $token = str_replace('Bearer ', '', $authHeader);
    try {
        $decoded = \Firebase\JWT\JWT::decode($token, new \Firebase\JWT\Key($config['jwt']['secret'], $config['jwt']['algorithm']));
        $familyId = $decoded->family_id ?? null;
        if (!$familyId) throw new \Exception('No family_id');

        $params = $request->getQueryParams();
        $weekStart = $params['week_start'] ?? date('Y-m-d', strtotime('monday this week'));
        $weekEnd = date('Y-m-d', strtotime($weekStart . ' +6 days'));

        $stmt = $db->prepare("SELECT id, plan_date, plan_data, created_at FROM generated_day_plans WHERE family_id = ? AND plan_date >= ? AND plan_date <= ? ORDER BY plan_date ASC");
        $stmt->execute([$familyId, $weekStart, $weekEnd]);

        $days = [];
        foreach ($stmt->fetchAll() as $row) {
            $planData = json_decode($row['plan_data'], true);
            if ($planData) { $planData['id'] = $row['id']; $planData['generated_at'] = $row['created_at']; $days[] = $planData; }
        }

        $response->getBody()->write(json_encode(['success' => true, 'week_start' => $weekStart, 'week_end' => $weekEnd, 'days' => $days], JSON_UNESCAPED_UNICODE));
        return $response->withHeader('Content-Type', 'application/json');
    } catch (\Exception $e) {
        $response->getBody()->write(json_encode(['success' => false, 'error' => $e->getMessage()]));
        return $response->withStatus(401)->withHeader('Content-Type', 'application/json');
    }
});

// MY INGREDIENTS & RECIPES
$app->group('/api/my', function (RouteCollectorProxy $group) use ($db) {
    $group->get('/ingredients', function ($request, $response) use ($db) {
        $familyId = $request->getAttribute('family_id');
        $params = $request->getQueryParams();
        $onlyMine = ($params['only_mine'] ?? '') === '1';
        $sql = "SELECT i.*, ic.name_de as category_name, CASE WHEN i.family_id IS NULL THEN 0 ELSE 1 END as is_editable FROM ingredients i JOIN ingredient_categories ic ON ic.id = i.category_id WHERE i.is_active = 1";
        if ($onlyMine) { $sql .= " AND i.family_id = :family_id"; } else { $sql .= " AND (i.family_id IS NULL OR i.family_id = :family_id)"; }
        $sql .= " ORDER BY i.family_id DESC, i.name_de LIMIT 500";
        $stmt = $db->prepare($sql); $stmt->execute(['family_id' => $familyId]);
        $response->getBody()->write(json_encode(['success' => true, 'ingredients' => $stmt->fetchAll()]));
        return $response->withHeader('Content-Type', 'application/json');
    });
    $group->post('/ingredients', function ($request, $response) use ($db) {
        $familyId = $request->getAttribute('family_id');
        $data = $request->getParsedBody();
        if (empty($data['name_de'])) { $response->getBody()->write(json_encode(['success' => false, 'error' => 'Name erforderlich'])); return $response->withStatus(400)->withHeader('Content-Type', 'application/json'); }
        $stmt = $db->prepare("INSERT INTO ingredients (family_id, category_id, name, name_de, calories_per_100g, protein_per_100g, carbs_per_100g, fat_per_100g, avg_price_per_unit, default_unit, is_active) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 1)");
        $stmt->execute([$familyId, $data['category_id'] ?? 1, $data['name_de'], $data['name_de'], $data['calories_per_100g'] ?? 0, $data['protein_per_100g'] ?? 0, $data['carbs_per_100g'] ?? 0, $data['fat_per_100g'] ?? 0, $data['avg_price_per_unit'] ?? 0, $data['default_unit'] ?? 'g']);
        $response->getBody()->write(json_encode(['success' => true, 'id' => $db->lastInsertId()]));
        return $response->withHeader('Content-Type', 'application/json');
    });
    $group->put('/ingredients/{id}', function ($request, $response, $args) use ($db) {
        $familyId = $request->getAttribute('family_id');
        $id = (int)$args['id'];
        $data = $request->getParsedBody();
        $stmt = $db->prepare("SELECT family_id FROM ingredients WHERE id = ?"); $stmt->execute([$id]); $ing = $stmt->fetch();
        if (!$ing || $ing['family_id'] != $familyId) { $response->getBody()->write(json_encode(['success' => false, 'error' => 'Nicht berechtigt'])); return $response->withStatus(403)->withHeader('Content-Type', 'application/json'); }
        $stmt = $db->prepare("UPDATE ingredients SET name_de = ?, name = ?, category_id = ?, calories_per_100g = ?, protein_per_100g = ?, carbs_per_100g = ?, fat_per_100g = ?, avg_price_per_unit = ?, default_unit = ? WHERE id = ? AND family_id = ?");
        $stmt->execute([$data['name_de'], $data['name_de'], $data['category_id'] ?? 1, $data['calories_per_100g'] ?? 0, $data['protein_per_100g'] ?? 0, $data['carbs_per_100g'] ?? 0, $data['fat_per_100g'] ?? 0, $data['avg_price_per_unit'] ?? 0, $data['default_unit'] ?? 'g', $id, $familyId]);
        $response->getBody()->write(json_encode(['success' => true]));
        return $response->withHeader('Content-Type', 'application/json');
    });
    $group->delete('/ingredients/{id}', function ($request, $response, $args) use ($db) {
        $familyId = $request->getAttribute('family_id');
        $stmt = $db->prepare("DELETE FROM ingredients WHERE id = ? AND family_id = ?"); $stmt->execute([(int)$args['id'], $familyId]);
        $response->getBody()->write(json_encode(['success' => $stmt->rowCount() > 0]));
        return $response->withHeader('Content-Type', 'application/json');
    });
    $group->get('/recipes', function ($request, $response) use ($db) {
        $familyId = $request->getAttribute('family_id');
        $params = $request->getQueryParams();
        $onlyMine = ($params['only_mine'] ?? '') === '1';
        $sql = "SELECT r.*, CASE WHEN r.family_id IS NULL THEN 0 ELSE 1 END as is_editable FROM recipes r WHERE r.is_active = 1";
        if ($onlyMine) { $sql .= " AND r.family_id = :family_id"; } else { $sql .= " AND (r.family_id IS NULL OR r.family_id = :family_id)"; }
        $sql .= " ORDER BY r.family_id DESC, r.name_de LIMIT 100";
        $stmt = $db->prepare($sql); $stmt->execute(['family_id' => $familyId]);
        $response->getBody()->write(json_encode(['success' => true, 'recipes' => $stmt->fetchAll()]));
        return $response->withHeader('Content-Type', 'application/json');
    });
    $group->post('/recipes', function ($request, $response) use ($db) {
        $familyId = $request->getAttribute('family_id');
        $data = $request->getParsedBody();
        if (empty($data['name_de'])) { $response->getBody()->write(json_encode(['success' => false, 'error' => 'Name erforderlich'])); return $response->withStatus(400)->withHeader('Content-Type', 'application/json'); }
        $prep = $data['prep_time_min'] ?? 15; $cook = $data['cook_time_min'] ?? 15;
        $stmt = $db->prepare("INSERT INTO recipes (family_id, name, name_de, description_de, meal_type, prep_time_min, cook_time_min, total_time_min, calories_per_serving, base_servings, is_active, is_approved) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 1, 1)");
        $stmt->execute([$familyId, $data['name_de'], $data['name_de'], $data['description_de'] ?? '', $data['meal_type'] ?? 'lunch', $prep, $cook, $prep + $cook, $data['calories_per_serving'] ?? 0, $data['base_servings'] ?? 4]);
        $response->getBody()->write(json_encode(['success' => true, 'id' => $db->lastInsertId()]));
        return $response->withHeader('Content-Type', 'application/json');
    });
    $group->put('/recipes/{id}', function ($request, $response, $args) use ($db) {
        $familyId = $request->getAttribute('family_id');
        $id = (int)$args['id'];
        $data = $request->getParsedBody();
        $stmt = $db->prepare("SELECT family_id FROM recipes WHERE id = ?"); $stmt->execute([$id]); $recipe = $stmt->fetch();
        if (!$recipe || $recipe['family_id'] != $familyId) { $response->getBody()->write(json_encode(['success' => false, 'error' => 'Nicht berechtigt'])); return $response->withStatus(403)->withHeader('Content-Type', 'application/json'); }
        $prep = $data['prep_time_min'] ?? 15; $cook = $data['cook_time_min'] ?? 15;
        $stmt = $db->prepare("UPDATE recipes SET name_de = ?, name = ?, description_de = ?, meal_type = ?, prep_time_min = ?, cook_time_min = ?, total_time_min = ?, calories_per_serving = ?, base_servings = ? WHERE id = ? AND family_id = ?");
        $stmt->execute([$data['name_de'], $data['name_de'], $data['description_de'] ?? '', $data['meal_type'] ?? 'lunch', $prep, $cook, $prep + $cook, $data['calories_per_serving'] ?? 0, $data['base_servings'] ?? 4, $id, $familyId]);
        $response->getBody()->write(json_encode(['success' => true]));
        return $response->withHeader('Content-Type', 'application/json');
    });
    $group->delete('/recipes/{id}', function ($request, $response, $args) use ($db) {
        $familyId = $request->getAttribute('family_id');
        $stmt = $db->prepare("DELETE FROM recipes WHERE id = ? AND family_id = ?"); $stmt->execute([(int)$args['id'], $familyId]);
        $response->getBody()->write(json_encode(['success' => $stmt->rowCount() > 0]));
        return $response->withHeader('Content-Type', 'application/json');
    });
})->add($authMiddleware);

// INVENTORY
$app->group('/api/inventory', function (RouteCollectorProxy $group) use ($db) {
    $group->get('', function ($request, $response) use ($db) {
        $familyId = $request->getAttribute('family_id');
        $sql = "SELECT inv.*, i.name_de, i.calories_per_100g, i.protein_per_100g, i.carbs_per_100g, i.fat_per_100g, ic.name_de as category_name, ic.icon as category_icon FROM inventory inv JOIN ingredients i ON i.id = inv.ingredient_id LEFT JOIN ingredient_categories ic ON ic.id = i.category_id WHERE inv.family_id = :family_id AND inv.quantity > 0 ORDER BY inv.expires_at ASC NULLS LAST, i.name_de";
        $stmt = $db->prepare($sql); $stmt->execute(['family_id' => $familyId]);
        $items = $stmt->fetchAll();
        $today = new DateTime();
        foreach ($items as &$item) {
            if ($item['expires_at']) { $expires = new DateTime($item['expires_at']); $diff = $today->diff($expires); $item['days_until_expiry'] = $diff->invert ? -$diff->days : $diff->days; }
            else { $item['days_until_expiry'] = null; }
        }
        $response->getBody()->write(json_encode(['success' => true, 'items' => $items]));
        return $response->withHeader('Content-Type', 'application/json');
    });
    $group->post('', function ($request, $response) use ($db) {
        $familyId = $request->getAttribute('family_id');
        $data = $request->getParsedBody();
        if (empty($data['ingredient_id']) || !isset($data['quantity'])) { $response->getBody()->write(json_encode(['success' => false, 'error' => 'ingredient_id und quantity erforderlich'])); return $response->withStatus(400)->withHeader('Content-Type', 'application/json'); }
        $stmt = $db->prepare("INSERT INTO inventory (family_id, ingredient_id, quantity, unit, expires_at, storage_location, updated_at) VALUES (:family_id, :ingredient_id, :quantity, :unit, :expires_at, :storage, CURRENT_TIMESTAMP) ON CONFLICT(family_id, ingredient_id) DO UPDATE SET quantity = quantity + :quantity, unit = :unit, expires_at = COALESCE(:expires_at, expires_at), storage_location = COALESCE(:storage, storage_location), updated_at = CURRENT_TIMESTAMP");
        $stmt->execute(['family_id' => $familyId, 'ingredient_id' => (int)$data['ingredient_id'], 'quantity' => (float)$data['quantity'], 'unit' => $data['unit'] ?? 'g', 'expires_at' => $data['expires_at'] ?? null, 'storage' => $data['storage_location'] ?? null]);
        $response->getBody()->write(json_encode(['success' => true]));
        return $response->withHeader('Content-Type', 'application/json');
    });
    $group->put('/{ingredient_id}', function ($request, $response, $args) use ($db) {
        $familyId = $request->getAttribute('family_id');
        $ingredientId = (int)$args['ingredient_id'];
        $data = $request->getParsedBody();
        $stmt = $db->prepare("UPDATE inventory SET quantity = :quantity, unit = COALESCE(:unit, unit), expires_at = COALESCE(:expires_at, expires_at), storage_location = COALESCE(:storage, storage_location), updated_at = CURRENT_TIMESTAMP WHERE family_id = :family_id AND ingredient_id = :ingredient_id");
        $stmt->execute(['family_id' => $familyId, 'ingredient_id' => $ingredientId, 'quantity' => (float)($data['quantity'] ?? 0), 'unit' => $data['unit'] ?? null, 'expires_at' => $data['expires_at'] ?? null, 'storage' => $data['storage_location'] ?? null]);
        if ($stmt->rowCount() === 0) {
            $stmt = $db->prepare("INSERT INTO inventory (family_id, ingredient_id, quantity, unit, expires_at, storage_location) VALUES (?, ?, ?, ?, ?, ?)");
            $stmt->execute([$familyId, $ingredientId, (float)($data['quantity'] ?? 0), $data['unit'] ?? 'g', $data['expires_at'] ?? null, $data['storage_location'] ?? null]);
        }
        $response->getBody()->write(json_encode(['success' => true]));
        return $response->withHeader('Content-Type', 'application/json');
    });
    $group->delete('/{ingredient_id}', function ($request, $response, $args) use ($db) {
        $familyId = $request->getAttribute('family_id');
        $stmt = $db->prepare("DELETE FROM inventory WHERE family_id = ? AND ingredient_id = ?"); $stmt->execute([$familyId, (int)$args['ingredient_id']]);
        $response->getBody()->write(json_encode(['success' => true]));
        return $response->withHeader('Content-Type', 'application/json');
    });
    $group->get('/search-ingredients', function ($request, $response) use ($db) {
        $familyId = $request->getAttribute('family_id');
        $search = $request->getQueryParams()['q'] ?? '';
        if (strlen($search) < 2) { $response->getBody()->write(json_encode(['success' => true, 'ingredients' => []])); return $response->withHeader('Content-Type', 'application/json'); }
        $stmt = $db->prepare("SELECT i.id, i.name_de, i.default_unit, i.calories_per_100g, ic.name_de as category_name FROM ingredients i LEFT JOIN ingredient_categories ic ON ic.id = i.category_id WHERE i.is_active = 1 AND (i.family_id IS NULL OR i.family_id = :family_id) AND i.name_de LIKE :search ORDER BY i.name_de LIMIT 20");
        $stmt->execute(['family_id' => $familyId, 'search' => "%{$search}%"]);
        $response->getBody()->write(json_encode(['success' => true, 'ingredients' => $stmt->fetchAll()]));
        return $response->withHeader('Content-Type', 'application/json');
    });
})->add($authMiddleware);

// DATA ROUTES
$app->group('/api/data', function (RouteCollectorProxy $group) use ($db) {
    $group->get('/categories', function ($request, $response) use ($db) {
        $stmt = $db->query("SELECT * FROM ingredient_categories ORDER BY sort_order");
        $response->getBody()->write(json_encode(['success' => true, 'categories' => $stmt->fetchAll()]));
        return $response->withHeader('Content-Type', 'application/json');
    });
    $group->get('/ingredients', function ($request, $response) use ($db) {
        $params = $request->getQueryParams();
        $search = $params['search'] ?? '';
        $sql = "SELECT i.*, ic.name_de as category_name FROM ingredients i JOIN ingredient_categories ic ON ic.id = i.category_id WHERE i.is_active = 1";
        $bindings = [];
        if ($search) { $sql .= " AND (i.name_de LIKE :search OR i.aliases LIKE :search)"; $bindings['search'] = "%{$search}%"; }
        $sql .= " ORDER BY i.name_de LIMIT 50";
        $stmt = $db->prepare($sql); $stmt->execute($bindings);
        $response->getBody()->write(json_encode(['success' => true, 'ingredients' => $stmt->fetchAll()]));
        return $response->withHeader('Content-Type', 'application/json');
    });
    $group->get('/recipes', function ($request, $response) use ($db) {
        $params = $request->getQueryParams();
        $search = $params['search'] ?? '';
        $sql = "SELECT * FROM recipes WHERE is_active = 1 AND is_approved = 1";
        $bindings = [];
        if ($search) { $sql .= " AND (name_de LIKE :search OR description_de LIKE :search)"; $bindings['search'] = "%{$search}%"; }
        $sql .= " ORDER BY name_de LIMIT 20";
        $stmt = $db->prepare($sql); $stmt->execute($bindings);
        $response->getBody()->write(json_encode(['success' => true, 'recipes' => $stmt->fetchAll()]));
        return $response->withHeader('Content-Type', 'application/json');
    });
})->add($authMiddleware);

// 404
$app->map(['GET', 'POST', 'PUT', 'DELETE'], '/{routes:.+}', function ($request, $response) {
    $response->getBody()->write(json_encode(['success' => false, 'error' => 'Endpoint nicht gefunden']));
    return $response->withStatus(404)->withHeader('Content-Type', 'application/json');
});

$app->run();
