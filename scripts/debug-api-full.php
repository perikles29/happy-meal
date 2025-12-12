<?php
/**
 * Debug - show the prompt being sent to Claude
 */
error_reporting(E_ALL);
ini_set('display_errors', 1);

$config = require __DIR__ . '/../config/config.php';
if (file_exists(__DIR__ . '/../config/config.local.php')) {
    $localConfig = require __DIR__ . '/../config/config.local.php';
    $config = array_replace_recursive($config, $localConfig);
}

$db = new PDO('sqlite:' . $config['database']['path']);
$db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

echo "<pre style='font-family: monospace; font-size: 11px; white-space: pre-wrap;'>";

$familyId = 1;
$date = $_GET['date'] ?? '2025-12-08';

echo "=== PROMPT DEBUG FOR $date ===\n\n";

// Get profiles
$stmt = $db->prepare("
    SELECT p.*,
           CAST((julianday('now') - julianday(p.birth_date)) / 365.25 AS INTEGER) as age
    FROM profiles p
    WHERE p.family_id = ? AND p.is_active = 1
    ORDER BY p.birth_date ASC
");
$stmt->execute([$familyId]);
$profiles = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Build family section (compact)
$familySection = "FAMILIE:\n";
foreach ($profiles as $p) {
    $familySection .= sprintf(
        "- %s: %d kcal/Tag, %dg Protein\n",
        $p['display_name'],
        $p['target_calories'] ?? 2000,
        $p['target_protein_g'] ?? 60
    );
}

// Allergies
$allergyFields = [
    'allergy_gluten' => 'Gluten',
    'allergy_lactose' => 'Laktose',
    'allergy_nuts' => 'Nüsse',
    'allergy_eggs' => 'Eier',
    'allergy_fish' => 'Fisch',
    'allergy_shellfish' => 'Schalentiere',
    'allergy_soy' => 'Soja',
];

$allergies = [];
foreach ($profiles as $p) {
    foreach ($allergyFields as $field => $name) {
        if (!empty($p[$field])) {
            $allergies[$name] = true;
        }
    }
}

$allergySection = "";
if (!empty($allergies)) {
    $allergySection = "\n⚠️ ALLERGIEN (DIESE ZUTATEN NIEMALS VERWENDEN!):\n";
    $allergySection .= implode(', ', array_keys($allergies)) . "\n";
}

// Preferences (aggregated across family)
$allFavorites = [];
$allDislikes = [];
$allBanned = [];

foreach ($profiles as $p) {
    $stmt = $db->prepare("
        SELECT pip.preference, i.name_de
        FROM profile_ingredient_preferences pip
        JOIN ingredients i ON i.id = pip.ingredient_id
        WHERE pip.profile_id = ?
    ");
    $stmt->execute([$p['id']]);

    while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
        if ($row['preference'] === 'favorite') {
            $allFavorites[] = $row['name_de'];
        } elseif ($row['preference'] === 'dislike') {
            $allDislikes[] = $row['name_de'];
        } elseif ($row['preference'] === 'banned') {
            $allBanned[] = $row['name_de'];
        }
    }
}

$allFavorites = array_unique($allFavorites);
$allDislikes = array_unique($allDislikes);
$allBanned = array_unique($allBanned);

$favSection = "";
if (!empty($allFavorites)) {
    shuffle($allFavorites); // Random order for variety!
    $favSection = "BEVORZUGT: " . implode(', ', $allFavorites) . "\n";
}

// Ingredients (only NEUTRAL - not in favorites, dislikes, or banned)
$stmt = $db->query("
    SELECT i.name_de, ic.name_de as category
    FROM ingredients i
    JOIN ingredient_categories ic ON ic.id = i.category_id
    WHERE i.is_active = 1
    ORDER BY ic.sort_order, i.name_de
");
$ingredients = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Merge all preference ingredients to exclude
$allPreferenceIngredients = array_merge($allFavorites, $allDislikes, $allBanned);

$grouped = [];
foreach ($ingredients as $ing) {
    // Skip ANY ingredient that's in preferences (already listed separately)
    if (in_array($ing['name_de'], $allPreferenceIngredients)) {
        continue;
    }
    $cat = $ing['category'];
    if (!isset($grouped[$cat])) {
        $grouped[$cat] = [];
    }
    $grouped[$cat][] = $ing['name_de'];
}

$ingSection = "WEITERE ZUTATEN:\n";
foreach ($grouped as $category => $items) {
    shuffle($items); // Random order for variety!
    $ingSection .= "$category: " . implode(', ', $items) . "\n";
}

// Exclude recipes
$weekStart = date('Y-m-d', strtotime('monday this week', strtotime($date)));
$stmt = $db->prepare("
    SELECT plan_data FROM generated_day_plans
    WHERE family_id = ? AND plan_date >= ? AND plan_date < ?
");
$stmt->execute([$familyId, $weekStart, $date]);

$excludeRecipes = [];
while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
    $data = json_decode($row['plan_data'], true);
    if (!empty($data['meals'])) {
        foreach ($data['meals'] as $meal) {
            if (!empty($meal['name'])) {
                $excludeRecipes[] = $meal['name'];
            }
        }
    }
}

$dayNames = ['Monday' => 'Montag', 'Tuesday' => 'Dienstag', 'Wednesday' => 'Mittwoch', 'Thursday' => 'Donnerstag', 'Friday' => 'Freitag', 'Saturday' => 'Samstag', 'Sunday' => 'Sonntag'];
$dayName = $dayNames[date('l', strtotime($date))] ?? date('l', strtotime($date));

// Build full prompt (OPTIMIZED)
$prompt = <<<PROMPT
Österreichischer Familienkoch. Erstelle Tagesplan für $dayName ($date).

$familySection
$favSection
$ingSection
REGELN:
- NUR obige Zutaten verwenden
- EIN Gericht pro Mahlzeit, INDIVIDUELLE Portionen pro Person
- Österreichische Hausmannskost, realistische Preise

Antworte AUSSCHLIESSLICH mit diesem JSON (kein anderer Text!):
{
  "date": "$date",
  "day_name": "$dayName",
  "meals": {
    "breakfast": {
      "name": "Rezeptname",
      "description": "Kurze Beschreibung",
      "prep_time_min": 15,
      "cook_time_min": 10,
      "ingredients": [
        {"name": "Zutat1", "total_amount": 400, "unit": "g", "price_per_100g": 0.50, "calories_per_100g": 150, "protein_per_100g": 10}
      ],
      "portions": [
        {"name": "Personenname", "amount_g": 150, "calories": 320, "protein_g": 18, "carbs_g": 35, "fat_g": 12, "price": 1.20}
      ],
      "instructions": ["Schritt 1...", "Schritt 2..."],
      "total_price": 4.50,
      "total_calories": 1200
    },
    "lunch": { /* gleiches Format */ },
    "dinner": { /* gleiches Format */ }
  },
  "shopping_list": [
    {"name": "Zutat", "total_amount": 500, "unit": "g", "price": 2.50}
  ],
  "day_summary": {
    "total_cost": 15.50,
    "per_person": [
      {"name": "Personenname", "total_calories": 1850, "target_calories": 2000, "total_protein_g": 85, "total_cost": 3.50}
    ]
  }
}
PROMPT;

echo "=== FULL PROMPT ===\n\n";
echo $prompt;

echo "\n\n=== STATS ===\n";
echo "Prompt length: " . strlen($prompt) . " characters\n";
echo "Profiles: " . count($profiles) . "\n";
echo "Allergies (filtered out): " . count($allergies) . "\n";
echo "Favorites: " . count($allFavorites) . "\n";
echo "Dislikes (filtered out): " . count($allDislikes) . "\n";
echo "Banned (filtered out): " . count($allBanned) . "\n";
echo "Neutral ingredients: " . count($ingredients) . "\n";

echo "\n</pre>";
