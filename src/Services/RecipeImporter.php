<?php

declare(strict_types=1);

namespace App\Services;

use PDO;

/**
 * Recipe Importer Service
 *
 * Bridges the gap between AI-generated JSON plans and the structured database.
 * Converts 'generated_day_plans' into real rows in 'recipes', 'recipe_ingredients',
 * 'meal_plan_items', and 'meal_plan_portions'.
 */
class RecipeImporter
{
    private PDO $db;
    private array $categoryCache = [];
    private array $ingredientCache = [];
    private ?int $generatedCategoryId = null;
    private ?int $currentFamilyId = null;

    public function __construct(PDO $db)
    {
        $this->db = $db;
    }

    /**
     * Import a full week plan
     * Converts all linked generated days into structured meal plan items
     */
    public function importWeekPlan(int $mealPlanId): array
    {
        // Get all days linked to this plan
        $stmt = $this->db->prepare("
            SELECT mpd.*, gdp.plan_data, gdp.family_id
            FROM meal_plan_days mpd
            JOIN generated_day_plans gdp ON gdp.id = mpd.generated_day_plan_id
            WHERE mpd.meal_plan_id = :plan_id
        ");
        $stmt->execute(['plan_id' => $mealPlanId]);
        $days = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $results = [
            'total_days' => count($days),
            'recipes_created' => 0,
            'items_created' => 0,
            'ingredients_matched' => 0,
            'ingredients_created' => 0,
            'errors' => []
        ];

        foreach ($days as $day) {
            try {
                $dayResult = $this->importDayPlan($mealPlanId, $day);
                $results['recipes_created'] += $dayResult['recipes_created'];
                $results['items_created'] += $dayResult['items_created'];
                $results['ingredients_matched'] += $dayResult['ingredients_matched'];
                $results['ingredients_created'] += $dayResult['ingredients_created'];
            } catch (\Exception $e) {
                $results['errors'][] = "Day {$day['day_of_week']}: " . $e->getMessage();
            }
        }

        return $results;
    }

    /**
     * Import a single day
     */
    private function importDayPlan(int $mealPlanId, array $dayData): array
    {
        $planData = json_decode($dayData['plan_data'], true);
        if (!$planData || empty($planData['meals'])) {
            return ['recipes_created' => 0, 'items_created' => 0, 'ingredients_matched' => 0, 'ingredients_created' => 0];
        }

        $stats = ['recipes_created' => 0, 'items_created' => 0, 'ingredients_matched' => 0, 'ingredients_created' => 0];
        $this->currentFamilyId = (int) $dayData['family_id'];
        $familyId = $this->currentFamilyId;
        $dayOfWeek = (int) $dayData['day_of_week'];

        foreach ($planData['meals'] as $mealType => $mealJson) {
            // Skip empty meals
            if (empty($mealJson['name']) || $mealJson['name'] === 'NIEMAND') {
                continue;
            }

            // 1. Import/Find Recipe
            $recipeResult = $this->importRecipe($mealJson, $mealType, $familyId);
            $recipeId = $recipeResult['id'];
            if ($recipeResult['created']) {
                $stats['recipes_created']++;
            }
            $stats['ingredients_matched'] += $recipeResult['matched'];
            $stats['ingredients_created'] += $recipeResult['created_ing'];

            // 2. Create Meal Plan Item
            $itemId = $this->createMealPlanItem($mealPlanId, $recipeId, $dayOfWeek, $mealType);
            $stats['items_created']++;

            // 3. Create Portions
            if (!empty($mealJson['portions'])) {
                $this->createPortions($itemId, $mealJson['portions'], $familyId);
            }
        }

        return $stats;
    }

    /**
     * Import or find a recipe
     */
    private function importRecipe(array $mealJson, string $mealType, int $familyId): array
    {
        $name = trim($mealJson['name']);
        
        // Check if recipe exists (exact name match for now)
        // In future: could use hash or fuzzy search
        $stmt = $this->db->prepare("SELECT id FROM recipes WHERE name_de = :name AND is_active = 1");
        $stmt->execute(['name' => $name]);
        $existing = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($existing) {
            return ['id' => (int) $existing['id'], 'created' => false, 'matched' => 0, 'created_ing' => 0];
        }

        // Create new recipe (owned by family)
        $stmt = $this->db->prepare("
            INSERT INTO recipes (
                name, name_de, description_de, meal_type,
                prep_time_min, cook_time_min, total_time_min,
                calories_per_serving, protein_per_serving,
                base_servings, is_active, is_approved, is_budget_friendly,
                family_id
            ) VALUES (
                :name, :name, :desc, :type,
                :prep, :cook, :total,
                :cal, :prot,
                :servings, 1, 1, 1,
                :family_id
            )
        ");

        // Estimate base servings from portions array count, default to 4
        $servings = count($mealJson['portions'] ?? []) ?: 4;

        $stmt->execute([
            'name' => $name,
            'desc' => $mealJson['description'] ?? '',
            'type' => $mealType,
            'prep' => $mealJson['prep_time_min'] ?? 15,
            'cook' => $mealJson['cook_time_min'] ?? 15,
            'total' => ($mealJson['prep_time_min'] ?? 15) + ($mealJson['cook_time_min'] ?? 15),
            'cal' => $mealJson['total_calories'] ? round($mealJson['total_calories'] / $servings) : 0,
            'prot' => 0, // Could calculate from ingredients
            'servings' => $servings,
            'family_id' => $familyId  // Family owns this recipe
        ]);

        $recipeId = (int) $this->db->lastInsertId();

        // Import Ingredients
        $ingStats = $this->importRecipeIngredients($recipeId, $mealJson['ingredients'] ?? []);

        // Recalculate nutrition based on ingredients (more accurate)
        $this->recalculateNutrition($recipeId);

        return [
            'id' => $recipeId, 
            'created' => true, 
            'matched' => $ingStats['matched'], 
            'created_ing' => $ingStats['created']
        ];
    }

    /**
     * Import ingredients for a recipe
     */
    private function importRecipeIngredients(int $recipeId, array $ingredients): array
    {
        $stats = ['matched' => 0, 'created' => 0];
        $sortOrder = 0;

        foreach ($ingredients as $ing) {
            $name = $ing['name'];
            $quantity = (float) ($ing['total_amount'] ?? 100);
            $unit = $ing['unit'] ?? 'g';

            // Find or Create Ingredient
            $ingId = $this->findIngredientId($name, $ing);
            
            if ($ingId['is_new']) {
                $stats['created']++;
            } else {
                $stats['matched']++;
            }

            // Link to Recipe
            $stmt = $this->db->prepare("
                INSERT INTO recipe_ingredients 
                (recipe_id, ingredient_id, quantity, unit, sort_order)
                VALUES (?, ?, ?, ?, ?)
            ");
            $stmt->execute([$recipeId, $ingId['id'], $quantity, $unit, $sortOrder++]);
        }

        return $stats;
    }

    /**
     * Find ingredient ID by name, or create if missing
     */
    private function findIngredientId(string $name, array $ingData = []): array
    {
        $name = trim($name);
        
        // 1. Exact match
        $stmt = $this->db->prepare("SELECT id FROM ingredients WHERE name_de = ? COLLATE NOCASE");
        $stmt->execute([$name]);
        if ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            return ['id' => (int) $row['id'], 'is_new' => false];
        }

        // 2. Fuzzy match (simple LIKE)
        $stmt = $this->db->prepare("SELECT id FROM ingredients WHERE name_de LIKE ? LIMIT 1");
        $stmt->execute(["%{$name}%"]);
        if ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            return ['id' => (int) $row['id'], 'is_new' => false];
        }

        // 3. Create new ingredient (owned by family)
        $categoryId = $this->getGeneratedCategoryId();

        $stmt = $this->db->prepare("
            INSERT INTO ingredients (
                category_id, name, name_de,
                calories_per_100g, protein_per_100g,
                avg_price_per_unit, default_unit,
                family_id
            ) VALUES (?, ?, ?, ?, ?, ?, ?, ?)
        ");

        $stmt->execute([
            $categoryId,
            $name,
            $name,
            $ingData['calories_per_100g'] ?? 0,
            $ingData['protein_per_100g'] ?? 0,
            $ingData['price_per_100g'] ?? 0,
            $ingData['unit'] ?? 'g',
            $this->currentFamilyId  // Family owns this ingredient
        ]);

        return ['id' => (int) $this->db->lastInsertId(), 'is_new' => true];
    }

    /**
     * Get ID of 'Generiert' category, create if needed
     */
    private function getGeneratedCategoryId(): int
    {
        if ($this->generatedCategoryId) {
            return $this->generatedCategoryId;
        }

        $stmt = $this->db->query("SELECT id FROM ingredient_categories WHERE name = 'generated'");
        if ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $this->generatedCategoryId = (int) $row['id'];
            return $this->generatedCategoryId;
        }

        // Create it
        $this->db->exec("
            INSERT INTO ingredient_categories (name, name_de, icon, sort_order) 
            VALUES ('generated', 'Sonstiges', '📦', 99)
        ");
        $this->generatedCategoryId = (int) $this->db->lastInsertId();
        return $this->generatedCategoryId;
    }

    /**
     * Create meal plan item
     */
    private function createMealPlanItem(int $mealPlanId, int $recipeId, int $dayOfWeek, string $mealType): int
    {
        // Delete existing item for this slot if any
        $stmt = $this->db->prepare("
            DELETE FROM meal_plan_items 
            WHERE meal_plan_id = ? AND day_of_week = ? AND meal_type = ?
        ");
        $stmt->execute([$mealPlanId, $dayOfWeek, $mealType]);

        $stmt = $this->db->prepare("
            INSERT INTO meal_plan_items (meal_plan_id, recipe_id, day_of_week, meal_type)
            VALUES (?, ?, ?, ?)
        ");
        $stmt->execute([$mealPlanId, $recipeId, $dayOfWeek, $mealType]);
        
        return (int) $this->db->lastInsertId();
    }

    /**
     * Create portions for an item
     */
    private function createPortions(int $itemId, array $portions, int $familyId): void
    {
        // Get family profiles to map names to IDs
        $stmt = $this->db->prepare("SELECT id, display_name FROM profiles WHERE family_id = ?");
        $stmt->execute([$familyId]);
        $profiles = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $p) {
            $profiles[strtolower($p['display_name'])] = $p['id'];
        }

        $stmt = $this->db->prepare("
            INSERT INTO meal_plan_portions (meal_plan_item_id, profile_id, calculated_calories)
            VALUES (?, ?, ?)
        ");

        foreach ($portions as $p) {
            $name = strtolower($p['name']);
            if (isset($profiles[$name])) {
                $stmt->execute([
                    $itemId, 
                    $profiles[$name], 
                    $p['calories'] ?? 0
                ]);
            }
        }
    }

    /**
     * Recalculate nutrition from ingredients
     */
    private function recalculateNutrition(int $recipeId): void
    {
        $stmt = $this->db->prepare("
            SELECT
                SUM(ri.quantity / 100 * i.calories_per_100g) as calories,
                SUM(ri.quantity / 100 * i.protein_per_100g) as protein,
                SUM(ri.quantity / 100 * i.carbs_per_100g) as carbs,
                SUM(ri.quantity / 100 * i.fat_per_100g) as fat
            FROM recipe_ingredients ri
            JOIN ingredients i ON i.id = ri.ingredient_id
            WHERE ri.recipe_id = :recipe_id
        ");
        $stmt->execute(['recipe_id' => $recipeId]);
        $totals = $stmt->fetch(PDO::FETCH_ASSOC);

        // Get servings
        $stmt = $this->db->prepare("SELECT base_servings FROM recipes WHERE id = ?");
        $stmt->execute([$recipeId]);
        $servings = $stmt->fetchColumn() ?: 4;

        if ($totals && $servings > 0) {
            $update = $this->db->prepare("
                UPDATE recipes SET
                    calories_per_serving = ?,
                    protein_per_serving = ?,
                    carbs_per_serving = ?,
                    fat_per_serving = ?
                WHERE id = ?
            ");
            $update->execute([
                round($totals['calories'] / $servings),
                round($totals['protein'] / $servings, 1),
                round($totals['carbs'] / $servings, 1),
                round($totals['fat'] / $servings, 1),
                $recipeId
            ]);
        }
    }
}
