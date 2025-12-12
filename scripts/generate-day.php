<?php
/**
 * Generate ONE day meal plan
 * Call this via AJAX for each day separately
 *
 * Usage: /generate-day.php?date=2024-12-16
 */
header('Content-Type: application/json');
error_reporting(E_ALL);
ini_set('display_errors', 0);
set_time_limit(120); // 2 minutes max per day

$config = require __DIR__ . '/../config/config.php';
if (file_exists(__DIR__ . '/../config/config.local.php')) {
    $localConfig = require __DIR__ . '/../config/config.local.php';
    $config = array_replace_recursive($config, $localConfig);
}

require __DIR__ . '/../vendor/autoload.php';

use App\Services\MealPlanGenerator;

try {
    $db = new PDO('sqlite:' . $config['database']['path']);
    $db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

    // Get date from request
    $date = $_GET['date'] ?? date('Y-m-d');
    $familyId = (int) ($_GET['family_id'] ?? 1);

    // Get skip list (persons to exclude from certain meals)
    $skipList = [];
    if (!empty($_GET['skip'])) {
        $skipList = json_decode($_GET['skip'], true) ?: [];
    }

    // Get daily budget (default 15€)
    $dailyBudget = (int) ($_GET['budget'] ?? 15);
    $dailyBudget = max(10, min(50, $dailyBudget)); // Clamp between 10-50

    // Validate date format
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
        throw new Exception('Invalid date format. Use YYYY-MM-DD');
    }

    // Check if already generated
    $stmt = $db->prepare("SELECT id, plan_data FROM generated_day_plans WHERE family_id = ? AND plan_date = ?");
    $stmt->execute([$familyId, $date]);
    $existing = $stmt->fetch(PDO::FETCH_ASSOC);

    if ($existing && !isset($_GET['force'])) {
        echo json_encode([
            'success' => true,
            'cached' => true,
            'date' => $date,
            'plan' => json_decode($existing['plan_data'], true)
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }

    // Generate new plan
    $generator = new MealPlanGenerator($db, $config);

    $startTime = microtime(true);
    $plan = $generator->generateDayPlan($familyId, $date, $skipList, $dailyBudget);
    $duration = round(microtime(true) - $startTime, 2);

    // Save to DB
    $generator->saveDayPlan($familyId, $date, $plan, $duration);

    echo json_encode([
        'success' => true,
        'cached' => false,
        'date' => $date,
        'duration' => $duration,
        'plan' => $plan
    ], JSON_UNESCAPED_UNICODE);

} catch (Exception $e) {
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'error' => $e->getMessage(),
        'date' => $date ?? null
    ], JSON_UNESCAPED_UNICODE);
}
