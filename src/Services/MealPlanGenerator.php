<?php

declare(strict_types=1);

namespace App\Services;

use PDO;

/**
 * AI-powered Meal Plan Generator
 * Generates recipes on-the-fly using Claude API based on:
 * - Family members' caloric needs
 * - Allergies
 * - Preferences
 * - Available ingredients
 *
 * Features:
 * - Batch generation (day by day for week plans)
 * - Database storage for generated plans
 * - Recipe caching for reuse
 */
class MealPlanGenerator
{
    private PDO $db;
    private array $config;
    private string $apiKey;
    private string $model;

    private const API_URL = 'https://api.anthropic.com/v1/messages';

    public function __construct(PDO $db, array $config)
    {
        $this->db = $db;
        $this->config = $config;
        $this->apiKey = $config['anthropic']['api_key'] ?? '';
        $this->model = $config['anthropic']['model'] ?? 'claude-sonnet-4-20250514';
    }

    /**
     * Generate a week plan using batch processing (7 individual day calls)
     * Returns immediately with week_plan_id, days are generated in background or sequentially
     */
    public function generateWeekPlanBatch(int $familyId, string $startDate, bool $saveToDb = true): array
    {
        $weekStart = date('Y-m-d', strtotime('monday this week', strtotime($startDate)));
        $weekEnd = date('Y-m-d', strtotime('sunday this week', strtotime($startDate)));

        // Create meal_plan record first
        $mealPlanId = null;
        if ($saveToDb) {
            $stmt = $this->db->prepare("
                INSERT INTO meal_plans (family_id, week_start, week_end, status, ai_model, generated_by)
                VALUES (?, ?, ?, 'draft', ?, 'ai')
            ");
            $stmt->execute([$familyId, $weekStart, $weekEnd, $this->model]);
            $mealPlanId = (int) $this->db->lastInsertId();
        }

        $days = [];
        $totalCost = 0;
        $errors = [];

        // Get family meal settings (matrix and budget)
        $familySettings = $this->getFamilyMealSettings($familyId);
        $dailyBudget = $familySettings['daily_budget'];
        $mealPlanMatrix = $familySettings['meal_plan_matrix'];

        // Generate each day sequentially
        for ($i = 0; $i < 7; $i++) {
            $date = date('Y-m-d', strtotime($weekStart . " +$i days"));
            $dayOfWeek = $i + 1; // 1 = Monday
            $dayIdx = $i; // 0 = Monday, 6 = Sunday

            try {
                $startTime = microtime(true);
                // Generate skipList for this specific day from the matrix
                $daySkipList = $this->generateSkipListFromMatrix($familyId, $dayIdx, $mealPlanMatrix);
                
                $dayPlan = $this->generateDayPlan($familyId, $date, $daySkipList, (int)$dailyBudget);
                $duration = round(microtime(true) - $startTime, 2);

                // Save to DB
                if ($saveToDb) {
                    $dayPlanId = $this->saveDayPlan($familyId, $date, $dayPlan, $duration);

                    // Link to week plan
                    if ($mealPlanId && $dayPlanId) {
                        $stmt = $this->db->prepare("
                            INSERT INTO meal_plan_days (meal_plan_id, generated_day_plan_id, day_of_week)
                            VALUES (?, ?, ?)
                        ");
                        $stmt->execute([$mealPlanId, $dayPlanId, $dayOfWeek]);
                    }

                    // Cache individual recipes
                    $this->cacheRecipes($familyId, $dayPlan);
                }

                $days[] = $dayPlan;
                $totalCost += $dayPlan['day_summary']['total_cost'] ?? 0;

            } catch (\Exception $e) {
                $errors[] = [
                    'date' => $date,
                    'error' => $e->getMessage()
                ];
                // Continue with next day even if one fails
            }
        }

        // Update meal_plan with final status
        if ($saveToDb && $mealPlanId) {
            $status = empty($errors) ? 'draft' : (count($errors) < 7 ? 'draft' : 'failed');
            $stmt = $this->db->prepare("
                UPDATE meal_plans
                SET status = ?, estimated_cost = ?
                WHERE id = ?
            ");
            $stmt->execute([$status, $totalCost, $mealPlanId]);
        }

        return [
            'meal_plan_id' => $mealPlanId,
            'week_start' => $weekStart,
            'week_end' => $weekEnd,
            'days' => $days,
            'total_cost' => $totalCost,
            'errors' => $errors,
            'days_generated' => count($days),
            'days_failed' => count($errors)
        ];
    }




    /**
     * Save a generated day plan to database
     */
    public function saveDayPlan(int $familyId, string $date, array $planData, float $duration = 0): ?int
    {
        $dayName = $planData['day_name'] ?? $this->getGermanDayName($date);
        $totalCost = $planData['day_summary']['total_cost'] ?? 0;

        $stmt = $this->db->prepare("
            INSERT INTO generated_day_plans
            (family_id, plan_date, day_name, plan_data, total_cost, ai_model, generation_time_seconds, status)
            VALUES (?, ?, ?, ?, ?, ?, ?, 'generated')
            ON CONFLICT(family_id, plan_date) DO UPDATE SET
                plan_data = excluded.plan_data,
                total_cost = excluded.total_cost,
                ai_model = excluded.ai_model,
                generation_time_seconds = excluded.generation_time_seconds,
                status = 'generated',
                created_at = CURRENT_TIMESTAMP
        ");

        $stmt->execute([
            $familyId,
            $date,
            $dayName,
            json_encode($planData, JSON_UNESCAPED_UNICODE),
            $totalCost,
            $this->model,
            $duration
        ]);

        // Get the ID (either new or existing)
        $stmt = $this->db->prepare("SELECT id FROM generated_day_plans WHERE family_id = ? AND plan_date = ?");
        $stmt->execute([$familyId, $date]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return $row ? (int) $row['id'] : null;
    }

    /**
     * Cache individual recipes for future reuse
     */
    private function cacheRecipes(int $familyId, array $dayPlan): void
    {
        if (empty($dayPlan['meals'])) {
            return;
        }

        foreach ($dayPlan['meals'] as $mealType => $recipe) {
            if (empty($recipe['name'])) {
                continue;
            }

            // Create hash for cache lookup
            $hash = $this->createRecipeHash($familyId, $mealType);

            // Check if similar recipe exists
            $stmt = $this->db->prepare("
                SELECT id, times_used FROM generated_recipes
                WHERE hash = ? AND recipe_name = ?
            ");
            $stmt->execute([$hash, $recipe['name']]);
            $existing = $stmt->fetch(PDO::FETCH_ASSOC);

            if ($existing) {
                // Update usage count
                $stmt = $this->db->prepare("
                    UPDATE generated_recipes
                    SET times_used = times_used + 1, last_used_at = CURRENT_TIMESTAMP
                    WHERE id = ?
                ");
                $stmt->execute([$existing['id']]);
            } else {
                // Insert new recipe
                $stmt = $this->db->prepare("
                    INSERT INTO generated_recipes
                    (family_id, recipe_name, recipe_data, meal_type, hash, ai_model, generation_date)
                    VALUES (?, ?, ?, ?, ?, ?, ?)
                ");
                $stmt->execute([
                    $familyId,
                    $recipe['name'],
                    json_encode($recipe, JSON_UNESCAPED_UNICODE),
                    $mealType,
                    $hash,
                    $this->model,
                    $dayPlan['date'] ?? date('Y-m-d')
                ]);
            }
        }
    }

    /**
     * Create hash for recipe cache lookup
     */
    private function createRecipeHash(int $familyId, string $mealType): string
    {
        // Get current allergies for family
        $profiles = $this->getFamilyProfiles($familyId);
        $allergies = $this->collectAllergies($profiles);
        $allergyKey = implode(',', array_keys($allergies['names'] ?? []));

        return md5("f{$familyId}:{$mealType}:{$allergyKey}");
    }

    /**
     * Get cached recipes for suggestions
     */
    public function getCachedRecipes(int $familyId, string $mealType, int $limit = 5): array
    {
        $hash = $this->createRecipeHash($familyId, $mealType);

        $stmt = $this->db->prepare("
            SELECT recipe_name, recipe_data, times_used, avg_rating, last_used_at
            FROM generated_recipes
            WHERE family_id = ? AND meal_type = ?
            ORDER BY COALESCE(avg_rating, 0) DESC, times_used DESC
            LIMIT ?
        ");
        $stmt->execute([$familyId, $mealType, $limit]);

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Get saved day plan from database
     */
    public function getSavedDayPlan(int $familyId, string $date): ?array
    {
        $stmt = $this->db->prepare("
            SELECT * FROM generated_day_plans
            WHERE family_id = ? AND plan_date = ?
        ");
        $stmt->execute([$familyId, $date]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($row) {
            $row['plan_data'] = json_decode($row['plan_data'], true);
            return $row;
        }

        return null;
    }

    /**
     * Get all day plans for a week
     */
    public function getWeekDayPlans(int $familyId, string $weekStart): array
    {
        $stmt = $this->db->prepare("
            SELECT * FROM generated_day_plans
            WHERE family_id = ?
            AND plan_date >= ?
            AND plan_date <= date(?, '+6 days')
            ORDER BY plan_date
        ");
        $stmt->execute([$familyId, $weekStart, $weekStart]);

        $days = [];
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $row['plan_data'] = json_decode($row['plan_data'], true);
            $days[] = $row;
        }

        return $days;
    }

    /**
     * Generate a day's meal plan for a family
     * @param array $skipList - Persons to exclude from certain meals
     * @param int $dailyBudget - Target budget in EUR per day
     */
    public function generateDayPlan(int $familyId, string $date, array $skipList = [], int $dailyBudget = 15): array
    {
        // 1. Get family profiles
        $profiles = $this->getFamilyProfiles($familyId);
        if (empty($profiles)) {
            throw new \Exception('Keine Familienmitglieder gefunden');
        }

        // 2. Filter profiles based on skip list (remove persons who skip ALL meals)
        $activeProfiles = $this->filterActiveProfiles($profiles, $skipList);
        if (empty($activeProfiles)) {
            throw new \Exception('Keine aktiven Personen für diesen Tag');
        }

        // 3. Collect allergies (union of all members)
        $allergies = $this->collectAllergies($activeProfiles);

        // 4. Collect preferences (aggregated for whole family)
        $preferences = $this->collectPreferences($activeProfiles);

        // 5. Get available ingredients (excluding allergens AND all preference ingredients)
        $allPreferenceIngredients = array_merge(
            $preferences['favorites'],
            $preferences['dislikes'],
            $preferences['banned']
        );
        $ingredients = $this->getAvailableIngredients($allergies, $allPreferenceIngredients);

        // 6. Get recipes already used this week (for variety)
        $usedRecipes = $this->getRecentRecipes($familyId, $date);

        // 7. Build prompt with skip list, exclusions and budget
        $prompt = $this->buildDayPrompt($activeProfiles, $allergies, $preferences, $ingredients, $date, $skipList, $usedRecipes, $dailyBudget);

        // 8. Call Claude API
        $response = $this->callClaude($prompt);

        // 8. Parse response
        return $this->parseResponse($response);
    }

    /**
     * Filter profiles to get only those with at least one active meal
     */
    private function filterActiveProfiles(array $profiles, array $skipList): array
    {
        if (empty($skipList)) {
            return $profiles;
        }

        // Build skip lookup: profile_id => [skipped meals]
        $skipLookup = [];
        foreach ($skipList as $skip) {
            $pid = $skip['profile_id'] ?? null;
            $meal = $skip['meal'] ?? null;
            if ($pid && $meal) {
                if (!isset($skipLookup[$pid])) {
                    $skipLookup[$pid] = [];
                }
                $skipLookup[$pid][] = $meal;
            }
        }

        // Filter out profiles that skip ALL meals
        return array_filter($profiles, function ($profile) use ($skipLookup) {
            $skippedMeals = $skipLookup[$profile['id']] ?? [];
            // Keep profile if they have at least one active meal
            return count($skippedMeals) < 3;
        });
    }

    /**
     * Get recently used recipes to avoid repetition
     */
    private function getRecentRecipes(int $familyId, string $date): array
    {
        // Get recipes from the same week
        $weekStart = date('Y-m-d', strtotime('monday this week', strtotime($date)));

        $stmt = $this->db->prepare("
            SELECT plan_data FROM generated_day_plans
            WHERE family_id = ?
            AND plan_date >= ?
            AND plan_date < ?
            ORDER BY plan_date
        ");
        $stmt->execute([$familyId, $weekStart, $date]);

        $usedRecipes = [];
        while ($row = $stmt->fetch(\PDO::FETCH_ASSOC)) {
            $data = json_decode($row['plan_data'], true);
            if (!empty($data['meals'])) {
                foreach ($data['meals'] as $meal) {
                    if (!empty($meal['name'])) {
                        $usedRecipes[] = $meal['name'];
                    }
                }
            }
            // Also consider recipes from the "real" meal_plan_items if they exist for this week
            // (after RecipeImporter has run)
            $stmtItems = $this->db->prepare("
                SELECT r.name_de FROM meal_plan_items mpi
                JOIN meal_plans mp ON mp.id = mpi.meal_plan_id
                JOIN recipes r ON r.id = mpi.recipe_id
                WHERE mp.family_id = ? AND mp.week_start = ?
                AND mpi.day_of_week <= ? -- Only consider past days for variety
            ");
            $stmtItems->execute([$familyId, $weekStart, date('N', strtotime($date)) - 1]);
            while($itemRow = $stmtItems->fetch(\PDO::FETCH_ASSOC)) {
                $usedRecipes[] = $itemRow['name_de'];
            }
        }

        return array_unique($usedRecipes);
    }

    /**
     * Generate a weekly meal plan
     */
    public function generateWeekPlan(int $familyId, string $startDate): array
    {
        $profiles = $this->getFamilyProfiles($familyId);
        if (empty($profiles)) {
            throw new \Exception('Keine Familienmitglieder gefunden');
        }

        $allergies = $this->collectAllergies($profiles);
        $preferences = $this->collectPreferences($profiles);
        $ingredients = $this->getAvailableIngredients($allergies);

        // Get family meal settings (matrix and budget)
        $familySettings = $this->getFamilyMealSettings($familyId);
        $dailyBudget = $familySettings['daily_budget'];
        $mealPlanMatrix = $familySettings['meal_plan_matrix'];
        $dayIdx = (int)date('N', strtotime($startDate)) - 1; // 0 = Mon, 6 = Sun

        $skipList = $this->generateSkipListFromMatrix($familyId, $dayIdx, $mealPlanMatrix);

        $prompt = $this->buildWeekPrompt($profiles, $allergies, $preferences, $ingredients, $startDate);
        $response = $this->callClaude($prompt);

        return $this->parseResponse($response);
    }

    /**
     * Get family profiles with all data
     */
    private function getFamilyProfiles(int $familyId): array
    {
        $stmt = $this->db->prepare("
            SELECT p.*,
                   CAST((julianday('now') - julianday(p.birth_date)) / 365.25 AS INTEGER) as age
            FROM profiles p
            WHERE p.family_id = ? AND p.is_active = 1
            ORDER BY p.birth_date ASC
        ");
        $stmt->execute([$familyId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Collect all allergies from family (union)
     */
    private function collectAllergies(array $profiles): array
    {
        $allergyFields = [
            'allergy_gluten' => ['field' => 'contains_gluten', 'name' => 'Gluten'],
            'allergy_lactose' => ['field' => 'contains_lactose', 'name' => 'Laktose'],
            'allergy_nuts' => ['field' => 'contains_nuts', 'name' => 'Nüsse'],
            'allergy_peanuts' => ['field' => 'contains_nuts', 'name' => 'Erdnüsse'],
            'allergy_eggs' => ['field' => 'contains_eggs', 'name' => 'Eier'],
            'allergy_soy' => ['field' => 'contains_soy', 'name' => 'Soja'],
            'allergy_fish' => ['field' => 'contains_fish', 'name' => 'Fisch'],
            'allergy_shellfish' => ['field' => 'contains_shellfish', 'name' => 'Schalentiere'],
            'allergy_celery' => ['field' => 'contains_celery', 'name' => 'Sellerie'],
            'allergy_mustard' => ['field' => 'contains_mustard', 'name' => 'Senf'],
            'allergy_sesame' => ['field' => 'contains_sesame', 'name' => 'Sesam'],
        ];

        $allergies = [
            'fields' => [],
            'names' => [],
            'by_person' => [],
        ];

        foreach ($profiles as $profile) {
            $personAllergies = [];
            foreach ($allergyFields as $profileField => $info) {
                if (!empty($profile[$profileField])) {
                    $allergies['fields'][$info['field']] = true;
                    $allergies['names'][$info['name']] = true;
                    $personAllergies[] = $info['name'];
                }
            }
            if (!empty($personAllergies)) {
                $allergies['by_person'][$profile['display_name']] = $personAllergies;
            }
        }

        return $allergies;
    }

    /**
     * Collect preferences for all profiles - aggregated for family
     * Returns: ['favorites' => [...], 'dislikes' => [...], 'banned' => [...]]
     */
    private function collectPreferences(array $profiles): array
    {
        $allFavorites = [];
        $allDislikes = [];
        $allBanned = [];

        foreach ($profiles as $profile) {
            $stmt = $this->db->prepare("
                SELECT pip.preference, i.name_de
                FROM profile_ingredient_preferences pip
                JOIN ingredients i ON i.id = pip.ingredient_id
                WHERE pip.profile_id = ?
            ");
            $stmt->execute([$profile['id']]);

            while ($row = $stmt->fetch(\PDO::FETCH_ASSOC)) {
                if ($row['preference'] === 'favorite') {
                    $allFavorites[] = $row['name_de'];
                } elseif ($row['preference'] === 'dislike') {
                    $allDislikes[] = $row['name_de'];
                } elseif ($row['preference'] === 'banned') {
                    $allBanned[] = $row['name_de'];
                }
            }
        }

        return [
            'favorites' => array_unique($allFavorites),
            'dislikes' => array_unique($allDislikes),
            'banned' => array_unique($allBanned),
        ];
    }

    /**
     * Get available ingredients excluding allergens, banned, favorites, and dislikes
     * Returns only "neutral" ingredients (not mentioned in preferences)
     */
    private function getAvailableIngredients(array $allergies, array $allPreferenceIngredients = []): array
    {
        $sql = "SELECT i.name_de, i.calories_per_100g, i.protein_per_100g,
                       i.carbs_per_100g, i.fat_per_100g, i.avg_price_per_unit,
                       ic.name_de as category
                FROM ingredients i
                JOIN ingredient_categories ic ON ic.id = i.category_id
                WHERE i.is_active = 1";

        // Exclude allergens
        foreach (array_keys($allergies['fields'] ?? []) as $field) {
            $sql .= " AND (i.$field = 0 OR i.$field IS NULL)";
        }

        $sql .= " ORDER BY ic.sort_order, i.name_de";

        $stmt = $this->db->query($sql);
        $ingredients = $stmt->fetchAll(\PDO::FETCH_ASSOC);

        // Group by category, excluding ALL preference ingredients (favorites, dislikes, banned)
        $grouped = [];
        foreach ($ingredients as $ing) {
            // Skip any ingredient that's in preferences (already listed separately)
            if (in_array($ing['name_de'], $allPreferenceIngredients)) {
                continue;
            }

            $cat = $ing['category'];
            if (!isset($grouped[$cat])) {
                $grouped[$cat] = [];
            }
            $grouped[$cat][] = $ing;
        }

        return $grouped;
    }

    /**
     * Build prompt for a single day - OPTIMIZED VERSION
     */
    private function buildDayPrompt(array $profiles, array $allergies, array $preferences, array $ingredients, string $date, array $skipList = [], array $usedRecipes = [], int $dailyBudget = 15): string
    {
        $dayName = $this->getGermanDayName($date);

        // Build skip lookup for easy access
        $skipLookup = [];
        foreach ($skipList as $skip) {
            $name = $skip['profile_name'] ?? null;
            $meal = $skip['meal'] ?? null;
            if ($name && $meal) {
                if (!isset($skipLookup[$meal])) {
                    $skipLookup[$meal] = [];
                }
                $skipLookup[$meal][] = $name;
            }
        }

        // Family members section with per-meal info
        $familySection = "FAMILIE:\n";
        foreach ($profiles as $p) {
            $familySection .= sprintf(
                "- %s: %d kcal/Tag, %dg Protein\n",
                $p['display_name'],
                $p['target_calories'] ?? 2000,
                $p['target_protein_g'] ?? 60
            );
        }

        // Build per-meal participant lists
        $mealParticipants = [];
        foreach (['breakfast', 'lunch', 'dinner'] as $meal) {
            $skippedNames = $skipLookup[$meal] ?? [];
            $activeNames = [];
            foreach ($profiles as $p) {
                if (!in_array($p['display_name'], $skippedNames)) {
                    $activeNames[] = $p['display_name'];
                }
            }
            $mealParticipants[$meal] = $activeNames;
        }

        // Build participation section
        $participantSection = "TEILNEHMER PRO MAHLZEIT:\n";
        $participantSection .= "- Frühstück: " . (empty($mealParticipants['breakfast']) ? 'NIEMAND' : implode(', ', $mealParticipants['breakfast'])) . "\n";
        $participantSection .= "- Mittagessen: " . (empty($mealParticipants['lunch']) ? 'NIEMAND' : implode(', ', $mealParticipants['lunch'])) . "\n";
        $participantSection .= "- Abendessen: " . (empty($mealParticipants['dinner']) ? 'NIEMAND' : implode(', ', $mealParticipants['dinner'])) . "\n";

        // Favorites section (shuffled for variety)
        $favSection = "";
        if (!empty($preferences['favorites'])) {
            $favorites = $preferences['favorites'];
            shuffle($favorites);
            $favSection = "BEVORZUGT: " . implode(', ', $favorites) . "\n";
        }

        // Neutral ingredients section (shuffled per category for variety)
        $ingSection = "WEITERE ZUTATEN:\n";
        foreach ($ingredients as $category => $items) {
            shuffle($items); // Random order each time!
            $names = array_map(fn($i) => $i['name_de'], $items);
            $ingSection .= "$category: " . implode(', ', $names) . "\n";
        }

        // Exclusion section (recipes already used this week)
        $excludeSection = "";
        if (!empty($usedRecipes)) {
            $excludeSection = "NICHT WIEDERHOLEN (diese Woche bereits gekocht):\n" . implode(', ', $usedRecipes) . "\n\n";
        }

        // Build the prompt
        $prompt = <<<PROMPT
Familienkoch. Erstelle GÜNSTIGEN Tagesplan für $dayName ($date).

$familySection
$participantSection
$excludeSection$favSection
$ingSection
REGELN:
- NUR obige Zutaten verwenden
- NUR Portionen für die genannten TEILNEHMER pro Mahlzeit erstellen
- Wenn bei einer Mahlzeit "NIEMAND" steht, überspringe diese Mahlzeit komplett
- KEINE Gerichte aus der "NICHT WIEDERHOLEN" Liste verwenden
- EIN Gericht pro Mahlzeit, INDIVIDUELLE Portionen pro Person
- INTERNATIONALE Küche gemischt mit österreichischen Gerichten (italienisch, asiatisch, mexikanisch, etc.)
- GÜNSTIGE Gerichte bevorzugen, realistische österreichische Supermarktpreise
- BUDGET: MAX {$dailyBudget}€ pro Tag für die ganze Familie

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

        return $prompt;
    }

    /**
     * Build prompt for a full week
     */
    private function buildWeekPrompt(array $profiles, array $allergies, array $preferences, array $ingredients, string $startDate): string
    {
        // Similar to day prompt but requesting 7 days
        $dayPrompt = $this->buildDayPrompt($profiles, $allergies, $preferences, $ingredients, $startDate);

        // Modify for week
        $weekPrompt = str_replace(
            "AUFGABE FÜR",
            "AUFGABE FÜR DIE WOCHE AB",
            $dayPrompt
        );

        $weekPrompt = str_replace(
            'Erstelle 3 Mahlzeiten (Frühstück, Mittagessen, Abendessen).',
            'Erstelle einen kompletten Wochenplan mit je 3 Mahlzeiten pro Tag (Montag bis Sonntag).',
            $weekPrompt
        );

        // Modify JSON format for week
        $weekPrompt = preg_replace(
            '/Antworte AUSSCHLIESSLICH mit diesem JSON.*$/s',
            $this->getWeekJsonFormat($startDate),
            $weekPrompt
        );

        return $weekPrompt;
    }

    /**
     * Get week JSON format for prompt
     */
    private function getWeekJsonFormat(string $startDate): string
    {
        return <<<FORMAT
Antworte AUSSCHLIESSLICH mit diesem JSON (kein anderer Text!):
{
  "week_start": "$startDate",
  "days": [
    {
      "date": "YYYY-MM-DD",
      "day_name": "Montag",
      "meals": {
        "breakfast": { /* wie oben */ },
        "lunch": { /* wie oben */ },
        "dinner": { /* wie oben */ }
      }
    }
    /* ... für alle 7 Tage ... */
  ],
  "week_shopping_list": [
    {"name": "Zutat", "total_amount": 2000, "unit": "g", "price": 8.50}
  ],
  "week_summary": {
    "total_cost": 95.00,
    "per_person": [
      {"name": "Personenname", "avg_daily_calories": 1900, "target_calories": 2000, "total_cost": 22.50}
    ]
  }
}
FORMAT;
    }

    /**
     * Call Claude API
     */
    private function callClaude(string $prompt): string
    {
        if (empty($this->apiKey)) {
            throw new \Exception('Anthropic API Key nicht konfiguriert. Bitte in config/config.local.php setzen.');
        }

        $data = [
            'model' => $this->model,
            'max_tokens' => 8192,
            'messages' => [
                ['role' => 'user', 'content' => $prompt]
            ]
        ];

        $ch = curl_init(self::API_URL);
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => json_encode($data),
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 180,
            CURLOPT_HTTPHEADER => [
                'Content-Type: application/json',
                'x-api-key: ' . $this->apiKey,
                'anthropic-version: 2023-06-01'
            ],
        ]);

        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $error = curl_error($ch);
        curl_close($ch);

        if ($error) {
            throw new \Exception("API Verbindungsfehler: $error");
        }

        if ($httpCode !== 200) {
            $errorData = json_decode($response, true);
            $errorMsg = $errorData['error']['message'] ?? "HTTP $httpCode";
            throw new \Exception("Claude API Fehler: $errorMsg");
        }

        $result = json_decode($response, true);
        if (!isset($result['content'][0]['text'])) {
            throw new \Exception('Ungültige API-Antwort');
        }

        return $result['content'][0]['text'];
    }

    /**
     * Parse Claude response to structured data
     */
    private function parseResponse(string $response): array
    {
        // Extract JSON from response
        if (preg_match('/\{[\s\S]*\}/m', $response, $matches)) {
            $json = $matches[0];
        } else {
            throw new \Exception('Kein JSON in der Antwort gefunden');
        }

        $data = json_decode($json, true);
        if (json_last_error() !== JSON_ERROR_NONE) {
            throw new \Exception('JSON Parse-Fehler: ' . json_last_error_msg());
        }

        // Recalculate totals (AI often makes math errors)
        $data = $this->recalculateTotals($data);

        return $data;
    }

    /**
     * Recalculate day summary totals from actual meal prices
     * AI often makes calculation errors, so we fix them here
     */
    private function recalculateTotals(array $data): array
    {
        if (empty($data['meals'])) {
            return $data;
        }

        $totalCost = 0;
        $personTotals = [];

        foreach ($data['meals'] as $mealType => $meal) {
            if (empty($meal)) continue;

            // Recalculate meal total from portions
            $mealCost = 0;
            if (!empty($meal['portions'])) {
                foreach ($meal['portions'] as $portion) {
                    $portionPrice = (float)($portion['price'] ?? 0);
                    $mealCost += $portionPrice;

                    // Track per-person totals
                    $name = $portion['name'] ?? 'Unknown';
                    if (!isset($personTotals[$name])) {
                        $personTotals[$name] = ['calories' => 0, 'protein' => 0, 'cost' => 0];
                    }
                    $personTotals[$name]['calories'] += (int)($portion['calories'] ?? 0);
                    $personTotals[$name]['protein'] += (int)($portion['protein_g'] ?? 0);
                    $personTotals[$name]['cost'] += $portionPrice;
                }
            }

            // Use calculated meal cost or fall back to total_price
            if ($mealCost > 0) {
                $data['meals'][$mealType]['total_price'] = round($mealCost, 2);
            }

            $totalCost += (float)($data['meals'][$mealType]['total_price'] ?? 0);
        }

        // Update day summary
        if (!isset($data['day_summary'])) {
            $data['day_summary'] = [];
        }
        $data['day_summary']['total_cost'] = round($totalCost, 2);

        // Update per-person summary
        if (!empty($personTotals)) {
            $data['day_summary']['per_person'] = [];
            foreach ($personTotals as $name => $totals) {
                $data['day_summary']['per_person'][] = [
                    'name' => $name,
                    'total_calories' => $totals['calories'],
                    'total_protein_g' => $totals['protein'],
                    'total_cost' => round($totals['cost'], 2)
                ];
            }
        }

        return $data;
    }

    /**
     * Get German day name
     */
    private function getGermanDayName(string $date): string
    {
        $days = [
            'Monday' => 'Montag',
            'Tuesday' => 'Dienstag',
            'Wednesday' => 'Mittwoch',
            'Thursday' => 'Donnerstag',
            'Friday' => 'Freitag',
            'Saturday' => 'Samstag',
            'Sunday' => 'Sonntag'
        ];
        $dayEn = date('l', strtotime($date));
        return $days[$dayEn] ?? $dayEn;
    }
}

