<?php
/**
 * Get week meal plan from database
 * Returns all generated day plans for the given week
 *
 * Usage: /scripts/get-week-plan.php?week_start=2024-12-16&family_id=1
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

    // Get parameters
    $weekStart = $_GET['week_start'] ?? date('Y-m-d', strtotime('monday this week'));
    $familyId = (int) ($_GET['family_id'] ?? 1);

    // Validate date format
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $weekStart)) {
        throw new Exception('Invalid date format. Use YYYY-MM-DD');
    }

    // Calculate week end (Sunday)
    $weekEnd = date('Y-m-d', strtotime($weekStart . ' +6 days'));

    // Get all day plans for this week
    $stmt = $db->prepare("
        SELECT id, plan_date, plan_data, generation_time_ms, created_at
        FROM generated_day_plans
        WHERE family_id = :family_id
          AND plan_date >= :week_start
          AND plan_date <= :week_end
        ORDER BY plan_date ASC
    ");
    $stmt->execute([
        'family_id' => $familyId,
        'week_start' => $weekStart,
        'week_end' => $weekEnd
    ]);

    $dayPlans = $stmt->fetchAll();

    // Parse plan_data JSON for each day
    $days = [];
    foreach ($dayPlans as $row) {
        $planData = json_decode($row['plan_data'], true);
        if ($planData) {
            $planData['id'] = $row['id'];
            $planData['generated_at'] = $row['created_at'];
            $days[] = $planData;
        }
    }

    echo json_encode([
        'success' => true,
        'week_start' => $weekStart,
        'week_end' => $weekEnd,
        'days_count' => count($days),
        'days' => $days
    ], JSON_UNESCAPED_UNICODE);

} catch (Exception $e) {
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'error' => $e->getMessage()
    ], JSON_UNESCAPED_UNICODE);
}
