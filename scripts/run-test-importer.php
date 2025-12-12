<?php

require __DIR__ . '/../vendor/autoload.php';

use App\Services\RecipeImporter;

// Load config
$config = require __DIR__ . '/../config/config.php';
if (file_exists(__DIR__ . '/../config/config.local.php')) {
    $localConfig = require __DIR__ . '/../config/config.local.php';
    $config = array_replace_recursive($config, $localConfig);
}

// Connect DB
$dbPath = $config['database']['path'];
$db = new PDO('sqlite:' . $dbPath);
$db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

echo "=== TESTING RECIPE IMPORTER ===\n\n";

try {
    $db->beginTransaction();

    // 1. Setup Test Data
    echo "Creating test family...\n";
    $db->exec("INSERT INTO families (family_name, subscription_status) VALUES ('TestFamily', 'active')");
    $familyId = $db->lastInsertId();

    $db->exec("INSERT INTO profiles (family_id, display_name) VALUES ($familyId, 'TestPerson')");
    
    echo "Creating test meal plan...\n";
    $weekStart = date('Y-m-d', strtotime('monday next week'));
    $weekEnd = date('Y-m-d', strtotime('sunday next week'));
    $db->exec("INSERT INTO meal_plans (family_id, week_start, week_end, status) VALUES ($familyId, '$weekStart', '$weekEnd', 'draft')");
    $mealPlanId = $db->lastInsertId();

    echo "Creating generated day plan (JSON)...";
    $json = json_encode([
        'date' => $weekStart,
        'day_name' => 'Montag',
        'meals' => [
            'breakfast' => [
                'name' => 'Test Pancake',
                'description' => 'Fluffy pancakes',
                'prep_time_min' => 10,
                'cook_time_min' => 10,
                'total_calories' => 500,
                'ingredients' => [
                    ['name' => 'Mehl glatt', 'total_amount' => 200, 'unit' => 'g'], // Should match existing
                    ['name' => 'Unobtainium Dust', 'total_amount' => 5, 'unit' => 'g'] // Should create new
                ],
                'portions' => [
                    ['name' => 'TestPerson', 'amount_g' => 200, 'calories' => 500]
                ]
            ],
            'lunch' => [
                'name' => 'NIEMAND' // Should be skipped
            ]
        ]
    ]);

    $stmt = $db->prepare("INSERT INTO generated_day_plans (family_id, plan_date, plan_data) VALUES (?, ?, ?)");
    $stmt->execute([$familyId, $weekStart, $json]);
    $gdpId = $db->lastInsertId();

    // Link them
    $db->exec("INSERT INTO meal_plan_days (meal_plan_id, generated_day_plan_id, day_of_week) VALUES ($mealPlanId, $gdpId, 1)");

    // 2. Run Importer
    echo "\nRunning Importer...\n";
    $importer = new RecipeImporter($db);
    $result = $importer->importWeekPlan((int)$mealPlanId);

    echo "\nImporter Result:\n";
    print_r($result);

    // 3. Verify DB
    echo "\nVerifying Database:\n";
    
    // Check Recipe
    $stmt = $db->prepare("SELECT id, name, calories_per_serving FROM recipes WHERE name = 'Test Pancake'");
    $stmt->execute();
    $recipe = $stmt->fetch(PDO::FETCH_ASSOC);
    if ($recipe) {
        echo "[PASS] Recipe created: {$recipe['name']} (ID: {$recipe['id']})\n";
        
        // Check Ingredients
        $stmt = $db->prepare("
            SELECT i.name, ri.quantity 
            FROM recipe_ingredients ri
            JOIN ingredients i ON i.id = ri.ingredient_id
            WHERE ri.recipe_id = ?
        ");
        $stmt->execute([$recipe['id']]);
        $ings = $stmt->fetchAll(PDO::FETCH_ASSOC);
        echo "Ingredients:\n";
        foreach ($ings as $ing) {
            echo "- {$ing['name']}: {$ing['quantity']}\n";
        }
        
        if (count($ings) === 2) echo "[PASS] Correct number of ingredients.\n";
        else echo "[FAIL] Expected 2 ingredients, found " . count($ings) . "\n";

    } else {
        echo "[FAIL] Recipe not found!\n";
    }

    // Check Meal Plan Item
    $stmt = $db->prepare("SELECT * FROM meal_plan_items WHERE meal_plan_id = ?");
    $stmt->execute([$mealPlanId]);
    $items = $stmt->fetchAll(PDO::FETCH_ASSOC);
    if (count($items) === 1) {
        echo "[PASS] Meal plan item created.\n";
    } else {
        echo "[FAIL] Expected 1 item, found " . count($items) . "\n";
    }

    // Rollback to keep DB clean
    $db->rollBack();
    echo "\nTest finished (Changes rolled back).\n";

} catch (Exception $e) {
    echo "ERROR: " . $e->getMessage() . "\n";
    if ($db->inTransaction()) {
        $db->rollBack();
    }
}
