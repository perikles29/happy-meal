<?php

declare(strict_types=1);

namespace App\Models;

class MealPlan extends BaseModel
{
    protected string $table = 'meal_plans';

    /**
     * Get or create meal plan for a week
     */
    public function getOrCreateForWeek(int $familyId, string $weekStart): array
    {
        // Normalize to Monday
        $monday = date('Y-m-d', strtotime('monday this week', strtotime($weekStart)));
        $sunday = date('Y-m-d', strtotime('sunday this week', strtotime($weekStart)));

        $existing = $this->findBy([
            'family_id' => $familyId,
            'week_start' => $monday,
        ]);

        if ($existing) {
            return $existing;
        }

        $id = $this->create([
            'family_id' => $familyId,
            'week_start' => $monday,
            'week_end' => $sunday,
            'status' => 'draft',
        ]);

        return $this->find($id);
    }

    /**
     * Get full meal plan with all items and portions
     */
    public function getFullPlan(int $mealPlanId): ?array
    {
        $plan = $this->find($mealPlanId);
        if (!$plan) {
            return null;
        }

        // Get all items with recipe details
        $stmt = $this->db->prepare("
            SELECT
                mpi.*,
                r.name_de as recipe_name,
                r.image_url,
                r.total_time_min,
                r.difficulty,
                r.calories_per_serving,
                r.base_servings
            FROM meal_plan_items mpi
            JOIN recipes r ON r.id = mpi.recipe_id
            WHERE mpi.meal_plan_id = :meal_plan_id
            ORDER BY mpi.day_of_week, mpi.meal_type, mpi.sort_order
        ");
        $stmt->execute(['meal_plan_id' => $mealPlanId]);
        $items = $stmt->fetchAll(\PDO::FETCH_ASSOC);

        // Get portions for each item
        foreach ($items as &$item) {
            $stmt = $this->db->prepare("
                SELECT
                    mpp.*,
                    p.display_name,
                    p.target_calories
                FROM meal_plan_portions mpp
                JOIN profiles p ON p.id = mpp.profile_id
                WHERE mpp.meal_plan_item_id = :item_id
            ");
            $stmt->execute(['item_id' => $item['id']]);
            $item['portions'] = $stmt->fetchAll(\PDO::FETCH_ASSOC);
        }

        // Organize by day
        $plan['days'] = [];
        $dayNames = [1 => 'Montag', 2 => 'Dienstag', 3 => 'Mittwoch', 4 => 'Donnerstag', 5 => 'Freitag', 6 => 'Samstag', 7 => 'Sonntag'];

        foreach ($items as $item) {
            $day = $item['day_of_week'];
            if (!isset($plan['days'][$day])) {
                $plan['days'][$day] = [
                    'day_number' => $day,
                    'day_name' => $dayNames[$day],
                    'date' => date('Y-m-d', strtotime($plan['week_start'] . " + " . ($day - 1) . " days")),
                    'meals' => [],
                ];
            }
            $plan['days'][$day]['meals'][$item['meal_type']][] = $item;
        }

        return $plan;
    }

    /**
     * Add item to meal plan
     */
    public function addItem(int $mealPlanId, int $recipeId, int $dayOfWeek, string $mealType): int
    {
        $stmt = $this->db->prepare("
            INSERT INTO meal_plan_items (meal_plan_id, recipe_id, day_of_week, meal_type)
            VALUES (:meal_plan_id, :recipe_id, :day_of_week, :meal_type)
        ");
        $stmt->execute([
            'meal_plan_id' => $mealPlanId,
            'recipe_id' => $recipeId,
            'day_of_week' => $dayOfWeek,
            'meal_type' => $mealType,
        ]);
        return (int) $this->db->lastInsertId();
    }

    /**
     * Set portions for a meal plan item
     */
    public function setPortions(int $itemId, array $profilePortions): bool
    {
        // Delete existing portions
        $stmt = $this->db->prepare("DELETE FROM meal_plan_portions WHERE meal_plan_item_id = :item_id");
        $stmt->execute(['item_id' => $itemId]);

        // Insert new portions
        $stmt = $this->db->prepare("
            INSERT INTO meal_plan_portions (meal_plan_item_id, profile_id, portion_multiplier, calculated_calories)
            VALUES (:item_id, :profile_id, :multiplier, :calories)
        ");

        foreach ($profilePortions as $portion) {
            $stmt->execute([
                'item_id' => $itemId,
                'profile_id' => $portion['profile_id'],
                'multiplier' => $portion['portion_multiplier'],
                'calories' => $portion['calculated_calories'] ?? null,
            ]);
        }

        return true;
    }

    /**
     * Remove item from meal plan
     */
    public function removeItem(int $itemId): bool
    {
        $stmt = $this->db->prepare("DELETE FROM meal_plan_items WHERE id = :id");
        return $stmt->execute(['id' => $itemId]);
    }

    /**
     * Mark meal as cooked
     */
    public function markAsCooked(int $itemId): bool
    {
        $stmt = $this->db->prepare("
            UPDATE meal_plan_items
            SET is_cooked = 1, cooked_at = CURRENT_TIMESTAMP
            WHERE id = :id
        ");
        return $stmt->execute(['id' => $itemId]);
    }

    /**
     * Mark portion as eaten
     */
    public function markPortionAsEaten(int $portionId, ?int $rating = null): bool
    {
        $stmt = $this->db->prepare("
            UPDATE meal_plan_portions
            SET is_eaten = 1, eaten_at = CURRENT_TIMESTAMP, rating = :rating
            WHERE id = :id
        ");
        return $stmt->execute(['id' => $portionId, 'rating' => $rating]);
    }

    /**
     * Activate meal plan
     */
    public function activate(int $mealPlanId): bool
    {
        return $this->update($mealPlanId, ['status' => 'active']);
    }

    /**
     * Get upcoming meal plans for email sending
     */
    public function getPendingEmailPlans(): array
    {
        $stmt = $this->db->prepare("
            SELECT mp.*, f.family_name, u.email
            FROM meal_plans mp
            JOIN families f ON f.id = mp.family_id
            JOIN users u ON u.family_id = f.id AND u.role = 'admin'
            WHERE mp.status = 'active'
              AND mp.email_sent_at IS NULL
              AND mp.week_start <= DATE('now', '+7 days')
        ");
        $stmt->execute();
        return $stmt->fetchAll(\PDO::FETCH_ASSOC);
    }

    /**
     * Mark email as sent
     */
    public function markEmailSent(int $mealPlanId, string $status = 'sent'): bool
    {
        return $this->update($mealPlanId, [
            'email_sent_at' => date('Y-m-d H:i:s'),
            'email_status' => $status,
        ]);
    }

    /**
     * Get family's meal plan history
     */
    public function getFamilyHistory(int $familyId, int $limit = 12): array
    {
        $stmt = $this->db->prepare("
            SELECT * FROM meal_plans
            WHERE family_id = :family_id
            ORDER BY week_start DESC
            LIMIT :limit
        ");
        $stmt->bindValue(':family_id', $familyId, \PDO::PARAM_INT);
        $stmt->bindValue(':limit', $limit, \PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll(\PDO::FETCH_ASSOC);
    }

    /**
     * Calculate estimated cost
     */
    public function calculateEstimatedCost(int $mealPlanId): float
    {
        $stmt = $this->db->prepare("
            SELECT SUM(
                ri.quantity / 100 * i.avg_price_per_unit *
                (SELECT SUM(mpp.portion_multiplier)
                 FROM meal_plan_portions mpp
                 WHERE mpp.meal_plan_item_id = mpi.id)
            ) as total_cost
            FROM meal_plan_items mpi
            JOIN recipe_ingredients ri ON ri.recipe_id = mpi.recipe_id
            JOIN ingredients i ON i.id = ri.ingredient_id
            WHERE mpi.meal_plan_id = :meal_plan_id
              AND i.avg_price_per_unit IS NOT NULL
        ");
        $stmt->execute(['meal_plan_id' => $mealPlanId]);
        $result = $stmt->fetch(\PDO::FETCH_ASSOC);

        $cost = $result['total_cost'] ?? 0;

        // Update the meal plan
        $this->update($mealPlanId, ['estimated_cost' => $cost]);

        return (float) $cost;
    }
}
