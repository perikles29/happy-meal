<?php
/**
 * Test meal plan generation
 */
error_reporting(E_ALL);
ini_set('display_errors', 1);
set_time_limit(300); // 5 minutes timeout

$config = require __DIR__ . '/../config/config.php';
if (file_exists(__DIR__ . '/../config/config.local.php')) {
    $localConfig = require __DIR__ . '/../config/config.local.php';
    $config = array_replace_recursive($config, $localConfig);
}

require __DIR__ . '/../vendor/autoload.php';

use App\Services\MealPlanGenerator;

$db = new PDO('sqlite:' . $config['database']['path']);
$db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

echo "<pre style='font-family: monospace; font-size: 12px;'>";
echo "=== MEAL PLAN GENERATOR TEST ===\n\n";

// Get first family
$stmt = $db->query("SELECT id, family_name FROM families LIMIT 1");
$family = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$family) {
    die("Keine Familie gefunden!\n");
}

echo "Familie: {$family['family_name']} (ID: {$family['id']})\n\n";

// Check API key
if (empty($config['anthropic']['api_key']) || $config['anthropic']['api_key'] === 'sk-ant-xxxxx') {
    die("ERROR: Anthropic API Key nicht konfiguriert!\nBitte in config/config.local.php setzen:\n'anthropic' => ['api_key' => 'sk-ant-...'],\n");
}

echo "API Key: " . substr($config['anthropic']['api_key'], 0, 15) . "...\n";
echo "Model: " . ($config['anthropic']['model'] ?? 'claude-sonnet-4-20250514') . "\n\n";

try {
    $generator = new MealPlanGenerator($db, $config);

    echo "Generiere Tagesplan für heute (" . date('Y-m-d') . ")...\n";
    echo "Dies kann 30-60 Sekunden dauern...\n\n";

    $startTime = microtime(true);
    $plan = $generator->generateDayPlan($family['id'], date('Y-m-d'));
    $duration = round(microtime(true) - $startTime, 2);

    echo "Generierung abgeschlossen in {$duration}s!\n\n";
    echo "=== ERGEBNIS ===\n\n";

    echo json_encode($plan, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);

} catch (Exception $e) {
    echo "ERROR: " . $e->getMessage() . "\n\n";
    echo "Stack trace:\n" . $e->getTraceAsString() . "\n";
}

echo "\n\n=== DONE ===\n";
echo "</pre>";
