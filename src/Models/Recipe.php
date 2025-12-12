<?php

declare(strict_types=1);

namespace App\Models;

class Recipe extends BaseModel
{
    protected string $table = 'recipes';

    /**
     * Get recipe with all ingredients
     */
    public function getWithIngredients(int $recipeId): ?array
    {
        $recipe = $this->find($recipeId);
        if (!$recipe) {
            return null;
        }

        $stmt = $this->db->prepare("
            SELECT
                ri.*,
                i.name,
                i.name_de,
                i.calories_per_100g,
                i.protein_per_100g,
                i.carbs_per_100g,
                i.fat_per_100g,
                i.avg_price_per_unit,
                ic.name as category,
                ic.name_de as category_de
            FROM recipe_ingredients ri
            JOIN ingredients i ON i.id = ri.ingredient_id
            JOIN ingredient_categories ic ON ic.id = i.category_id
            WHERE ri.recipe_id = :recipe_id
            ORDER BY ri.sort_order, ri.component
        ");
        $stmt->execute(['recipe_id' => $recipeId]);
        $recipe['ingredients'] = $stmt->fetchAll(\PDO::FETCH_ASSOC);

        // Get tags
        $stmt = $this->db->prepare("SELECT tag FROM recipe_tags WHERE recipe_id = :recipe_id");
        $stmt->execute(['recipe_id' => $recipeId]);
        $recipe['tags'] = array_column($stmt->fetchAll(\PDO::FETCH_ASSOC), 'tag');

        return $recipe;
    }

    /**
     * Find recipes suitable for a family (respecting bans)
     */
    public function findSuitableForFamily(int $familyId, array $filters = []): array
    {
        // Get banned ingredients for this family
        $bannedSql = "
            SELECT DISTINCT pip.ingredient_id
            FROM profile_ingredient_preferences pip
            JOIN profiles p ON p.id = pip.profile_id
            WHERE p.family_id = :family_id
              AND p.is_active = 1
              AND pip.preference = 'banned'
        ";
        $stmt = $this->db->prepare($bannedSql);
        $stmt->execute(['family_id' => $familyId]);
        $bannedIngredients = array_column($stmt->fetchAll(\PDO::FETCH_ASSOC), 'ingredient_id');

        // Build main query
        $sql = "
            SELECT DISTINCT r.*
            FROM recipes r
            WHERE r.is_active = 1
              AND r.is_approved = 1
        ";
        $params = [];

        // Exclude recipes with banned ingredients
        if (!empty($bannedIngredients)) {
            $sql .= " AND r.id NOT IN (
                SELECT DISTINCT ri.recipe_id
                FROM recipe_ingredients ri
                WHERE ri.ingredient_id IN (" . implode(',', $bannedIngredients) . ")
                  AND ri.is_optional = 0
            )";
        }

        // Apply filters
        if (!empty($filters['meal_type'])) {
            $sql .= " AND r.meal_type = :meal_type";
            $params['meal_type'] = $filters['meal_type'];
        }

        if (!empty($filters['max_time'])) {
            $sql .= " AND r.total_time_min <= :max_time";
            $params['max_time'] = $filters['max_time'];
        }

        if (!empty($filters['difficulty'])) {
            $sql .= " AND r.difficulty = :difficulty";
            $params['difficulty'] = $filters['difficulty'];
        }

        if (!empty($filters['is_vegetarian'])) {
            $sql .= " AND r.is_vegetarian = 1";
        }

        if (!empty($filters['is_vegan'])) {
            $sql .= " AND r.is_vegan = 1";
        }

        // Limit
        $limit = $filters['limit'] ?? 50;
        $sql .= " ORDER BY RANDOM() LIMIT {$limit}";

        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll(\PDO::FETCH_ASSOC);
    }

    /**
     * Calculate portions for different calorie targets
     *
     * This is the CORE LOGIC for "Ein Topf, verschiedene Portionen"
     */
    public function calculatePortionsForProfiles(int $recipeId, array $profiles): array
    {
        $recipe = $this->getWithIngredients($recipeId);
        if (!$recipe) {
            return [];
        }

        $baseCalories = $recipe['calories_per_serving'];
        $baseServings = $recipe['base_servings'];

        $result = [
            'recipe' => $recipe,
            'portions' => [],
            'total_multiplier' => 0,
        ];

        foreach ($profiles as $profile) {
            $targetCalories = $profile['target_calories'] ?? 2000;

            // Calculate what portion of the day this meal represents
            // Assume: Breakfast 25%, Lunch 35%, Dinner 35%, Snacks 5%
            $mealType = $recipe['meal_type'];
            $mealPercentages = [
                'breakfast' => 0.25,
                'lunch' => 0.35,
                'dinner' => 0.35,
                'snack' => 0.05,
            ];
            $mealPercent = $mealPercentages[$mealType] ?? 0.33;
            $targetMealCalories = $targetCalories * $mealPercent;

            // Calculate portion multiplier
            $multiplier = $targetMealCalories / $baseCalories;

            // Clamp to reasonable range (0.5x - 2.0x)
            $multiplier = max(0.5, min(2.0, $multiplier));

            $result['portions'][] = [
                'profile_id' => $profile['id'],
                'display_name' => $profile['display_name'],
                'target_calories' => $targetCalories,
                'meal_calories' => round($targetMealCalories),
                'actual_calories' => round($baseCalories * $multiplier),
                'portion_multiplier' => round($multiplier, 2),
            ];

            $result['total_multiplier'] += $multiplier;
        }

        // Calculate scaled ingredients
        $result['scaled_ingredients'] = $this->scaleIngredients(
            $recipe['ingredients'],
            $result['total_multiplier'],
            $baseServings
        );

        return $result;
    }

    /**
     * Scale ingredients based on multiplier
     */
    private function scaleIngredients(array $ingredients, float $totalMultiplier, int $baseServings): array
    {
        $scaleFactor = $totalMultiplier / $baseServings;

        return array_map(function ($ing) use ($scaleFactor) {
            // Only scale if not in 'sauce' or 'garnish' component
            $scalable = !in_array($ing['component'], ['sauce', 'garnish']);

            return [
                'ingredient_id' => $ing['ingredient_id'],
                'name_de' => $ing['name_de'],
                'original_quantity' => $ing['quantity'],
                'scaled_quantity' => $scalable ? round($ing['quantity'] * $scaleFactor, 1) : $ing['quantity'],
                'unit' => $ing['unit'],
                'component' => $ing['component'],
                'was_scaled' => $scalable,
            ];
        }, $ingredients);
    }

    /**
     * Search recipes
     */
    public function search(string $query, int $limit = 20): array
    {
        $stmt = $this->db->prepare("
            SELECT r.*, GROUP_CONCAT(rt.tag) as tags
            FROM recipes r
            LEFT JOIN recipe_tags rt ON rt.recipe_id = r.id
            WHERE r.is_active = 1
              AND r.is_approved = 1
              AND (r.name_de LIKE :query OR r.description_de LIKE :query)
            GROUP BY r.id
            LIMIT :limit
        ");
        $stmt->bindValue(':query', "%{$query}%");
        $stmt->bindValue(':limit', $limit, \PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll(\PDO::FETCH_ASSOC);
    }

    /**
     * Get recipes by meal type
     */
    public function getByMealType(string $mealType, int $limit = 10): array
    {
        return $this->findAllBy([
            'meal_type' => $mealType,
            'is_active' => 1,
            'is_approved' => 1,
        ], $limit);
    }

    /**
     * Add ingredient to recipe
     */
    public function addIngredient(int $recipeId, array $data): int
    {
        $stmt = $this->db->prepare("
            INSERT INTO recipe_ingredients
            (recipe_id, ingredient_id, quantity, unit, component, is_optional, preparation_note, sort_order)
            VALUES
            (:recipe_id, :ingredient_id, :quantity, :unit, :component, :is_optional, :preparation_note, :sort_order)
        ");
        $stmt->execute([
            'recipe_id' => $recipeId,
            'ingredient_id' => $data['ingredient_id'],
            'quantity' => $data['quantity'],
            'unit' => $data['unit'] ?? 'g',
            'component' => $data['component'] ?? 'main',
            'is_optional' => $data['is_optional'] ?? 0,
            'preparation_note' => $data['preparation_note'] ?? null,
            'sort_order' => $data['sort_order'] ?? 0,
        ]);
        return (int) $this->db->lastInsertId();
    }

    /**
     * Add tag to recipe
     */
    public function addTag(int $recipeId, string $tag): bool
    {
        $stmt = $this->db->prepare("
            INSERT OR IGNORE INTO recipe_tags (recipe_id, tag) VALUES (:recipe_id, :tag)
        ");
        return $stmt->execute(['recipe_id' => $recipeId, 'tag' => strtolower($tag)]);
    }

    /**
     * Recalculate nutrition from ingredients
     */
    public function recalculateNutrition(int $recipeId): bool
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
        $totals = $stmt->fetch(\PDO::FETCH_ASSOC);

        $recipe = $this->find($recipeId);
        $servings = $recipe['base_servings'] ?: 4;

        return $this->update($recipeId, [
            'calories_per_serving' => (int) round($totals['calories'] / $servings),
            'protein_per_serving' => round($totals['protein'] / $servings, 1),
            'carbs_per_serving' => round($totals['carbs'] / $servings, 1),
            'fat_per_serving' => round($totals['fat'] / $servings, 1),
            'updated_at' => date('Y-m-d H:i:s'),
        ]);
    }
}
