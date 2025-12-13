<?php
/**
 * Family Meal Settings API
 * GET: Retrieve settings
 * POST: Save settings
 *
 * Usage:
 * GET  /scripts/family-settings.php?family_id=1
 * POST /scripts/family-settings.php (JSON body: {family_id, daily_budget, meal_plan_matrix})
 */
header('Content-Type: application/json');
error_reporting(E_ALL);
ini_set('display_errors', 0);

$config = require __DIR__ . '/../config/config.php';
if (file_exists(__DIR__ . '/../config/config.local.php')) {
    $localConfig = require __DIR__ . '/../config/config.local.php';
    $config = array_replace_recursive($config, $localConfig);
}

try {
    $db = new PDO('sqlite:' . $config['database']['path']);
    $db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $db->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);

    // Ensure table exists
    $db->exec("
        CREATE TABLE IF NOT EXISTS family_meal_settings (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            family_id INTEGER NOT NULL UNIQUE,
            daily_budget REAL DEFAULT 15.00,
            meal_plan_matrix TEXT DEFAULT '{}',
            updated_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            FOREIGN KEY (family_id) REFERENCES families(id) ON DELETE CASCADE
        )
    ");

    $method = $_SERVER['REQUEST_METHOD'];

    if ($method === 'GET') {
        // Get settings
        $familyId = (int) ($_GET['family_id'] ?? 0);

        if ($familyId <= 0) {
            throw new Exception('family_id required');
        }

        $stmt = $db->prepare("SELECT * FROM family_meal_settings WHERE family_id = ?");
        $stmt->execute([$familyId]);
        $settings = $stmt->fetch();

        if (!$settings) {
            // Return defaults if no settings exist
            echo json_encode([
                'success' => true,
                'settings' => [
                    'family_id' => $familyId,
                    'daily_budget' => 15.00,
                    'meal_plan_matrix' => []
                ]
            ], JSON_UNESCAPED_UNICODE);
        } else {
            echo json_encode([
                'success' => true,
                'settings' => [
                    'family_id' => $settings['family_id'],
                    'daily_budget' => (float) $settings['daily_budget'],
                    'meal_plan_matrix' => json_decode($settings['meal_plan_matrix'], true) ?: []
                ]
            ], JSON_UNESCAPED_UNICODE);
        }

    } elseif ($method === 'POST') {
        // Save settings
        $input = json_decode(file_get_contents('php://input'), true);

        $familyId = (int) ($input['family_id'] ?? 0);
        if ($familyId <= 0) {
            throw new Exception('family_id required');
        }

        $dailyBudget = isset($input['daily_budget']) ? (float) $input['daily_budget'] : null;
        $mealPlanMatrix = isset($input['meal_plan_matrix']) ? $input['meal_plan_matrix'] : null;

        // Check if settings exist
        $stmt = $db->prepare("SELECT id FROM family_meal_settings WHERE family_id = ?");
        $stmt->execute([$familyId]);
        $existing = $stmt->fetch();

        if ($existing) {
            // Update existing
            $updates = [];
            $params = [];

            if ($dailyBudget !== null) {
                $updates[] = "daily_budget = ?";
                $params[] = max(5, min(100, $dailyBudget)); // Clamp 5-100
            }

            if ($mealPlanMatrix !== null) {
                $updates[] = "meal_plan_matrix = ?";
                $params[] = json_encode($mealPlanMatrix);
            }

            if (!empty($updates)) {
                $updates[] = "updated_at = CURRENT_TIMESTAMP";
                $params[] = $familyId;

                $sql = "UPDATE family_meal_settings SET " . implode(", ", $updates) . " WHERE family_id = ?";
                $stmt = $db->prepare($sql);
                $stmt->execute($params);
            }
        } else {
            // Insert new
            $stmt = $db->prepare("
                INSERT INTO family_meal_settings (family_id, daily_budget, meal_plan_matrix)
                VALUES (?, ?, ?)
            ");
            $stmt->execute([
                $familyId,
                $dailyBudget !== null ? max(5, min(100, $dailyBudget)) : 15.00,
                $mealPlanMatrix !== null ? json_encode($mealPlanMatrix) : '{}'
            ]);
        }

        echo json_encode([
            'success' => true,
            'message' => 'Settings saved'
        ], JSON_UNESCAPED_UNICODE);

    } else {
        throw new Exception('Method not allowed');
    }

} catch (Exception $e) {
    http_response_code(400);
    echo json_encode([
        'success' => false,
        'error' => $e->getMessage()
    ], JSON_UNESCAPED_UNICODE);
}
