<?php

declare(strict_types=1);

namespace App\Services;

use PDO;

/**
 * Shopping List Generator
 *
 * Generates consolidated shopping lists from meal plans,
 * considering existing inventory
 */
class ShoppingListGenerator
{
    private PDO $db;

    public function __construct(PDO $db)
    {
        $this->db = $db;
    }

    /**
     * Generate shopping list from a meal plan
     */
    public function generateFromMealPlan(int $mealPlanId): array
    {
        // Get meal plan with family info
        $stmt = $this->db->prepare("
            SELECT mp.*, f.id as family_id
            FROM meal_plans mp
            JOIN families f ON f.id = mp.family_id
            WHERE mp.id = :id
        ");
        $stmt->execute(['id' => $mealPlanId]);
        $mealPlan = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$mealPlan) {
            throw new \Exception('Meal Plan nicht gefunden');
        }

        // Calculate total ingredients needed
        $ingredientsNeeded = $this->calculateIngredientsNeeded($mealPlanId);

        // Get current inventory
        $inventory = $this->getInventory($mealPlan['family_id']);

        // Create shopping list
        $listId = $this->createShoppingList($mealPlan['family_id'], $mealPlanId);

        // Add items
        $totalCost = 0;
        foreach ($ingredientsNeeded as $ing) {
            $inStock = $inventory[$ing['ingredient_id']] ?? 0;
            $toBuy = max(0, $ing['total_quantity'] - $inStock);

            if ($toBuy > 0 || $ing['total_quantity'] > 0) {
                $estimatedPrice = $ing['avg_price'] ? ($toBuy / 100 * $ing['avg_price']) : null;
                $totalCost += $estimatedPrice ?? 0;

                $this->addItem($listId, [
                    'ingredient_id' => $ing['ingredient_id'],
                    'quantity_needed' => $ing['total_quantity'],
                    'unit' => $ing['unit'],
                    'quantity_in_inventory' => $inStock,
                    'quantity_to_buy' => $toBuy,
                    'estimated_price' => $estimatedPrice,
                ]);
            }
        }

        // Update list with estimated cost
        $this->updateList($listId, ['estimated_cost' => $totalCost]);

        return $this->getShoppingList($listId);
    }

    /**
     * Calculate all ingredients needed for a meal plan
     */
    private function calculateIngredientsNeeded(int $mealPlanId): array
    {
        $sql = "
            SELECT
                i.id as ingredient_id,
                i.name_de,
                i.avg_price_per_unit as avg_price,
                ri.unit,
                ic.name_de as category,
                SUM(
                    ri.quantity *
                    (SELECT SUM(mpp.portion_multiplier)
                     FROM meal_plan_portions mpp
                     WHERE mpp.meal_plan_item_id = mpi.id)
                    / r.base_servings
                ) as total_quantity
            FROM meal_plan_items mpi
            JOIN recipes r ON r.id = mpi.recipe_id
            JOIN recipe_ingredients ri ON ri.recipe_id = r.id
            JOIN ingredients i ON i.id = ri.ingredient_id
            JOIN ingredient_categories ic ON ic.id = i.category_id
            WHERE mpi.meal_plan_id = :meal_plan_id
              AND ri.is_optional = 0
            GROUP BY i.id, ri.unit
            ORDER BY ic.sort_order, i.name_de
        ";
        $stmt = $this->db->prepare($sql);
        $stmt->execute(['meal_plan_id' => $mealPlanId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Get family inventory as ingredient_id => quantity map
     */
    private function getInventory(int $familyId): array
    {
        $stmt = $this->db->prepare("
            SELECT ingredient_id, quantity FROM inventory WHERE family_id = :family_id
        ");
        $stmt->execute(['family_id' => $familyId]);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $map = [];
        foreach ($rows as $row) {
            $map[$row['ingredient_id']] = (float) $row['quantity'];
        }
        return $map;
    }

    /**
     * Create new shopping list
     */
    private function createShoppingList(int $familyId, ?int $mealPlanId = null): int
    {
        $stmt = $this->db->prepare("
            INSERT INTO shopping_lists (family_id, meal_plan_id, name, status)
            VALUES (:family_id, :meal_plan_id, :name, 'active')
        ");
        $stmt->execute([
            'family_id' => $familyId,
            'meal_plan_id' => $mealPlanId,
            'name' => 'Einkaufsliste ' . date('d.m.Y'),
        ]);
        return (int) $this->db->lastInsertId();
    }

    /**
     * Add item to shopping list
     */
    private function addItem(int $listId, array $data): int
    {
        $stmt = $this->db->prepare("
            INSERT INTO shopping_list_items
            (shopping_list_id, ingredient_id, quantity_needed, unit, quantity_in_inventory, quantity_to_buy, estimated_price)
            VALUES
            (:list_id, :ingredient_id, :quantity_needed, :unit, :quantity_in_inventory, :quantity_to_buy, :estimated_price)
        ");
        $stmt->execute([
            'list_id' => $listId,
            'ingredient_id' => $data['ingredient_id'],
            'quantity_needed' => $data['quantity_needed'],
            'unit' => $data['unit'],
            'quantity_in_inventory' => $data['quantity_in_inventory'],
            'quantity_to_buy' => $data['quantity_to_buy'],
            'estimated_price' => $data['estimated_price'],
        ]);
        return (int) $this->db->lastInsertId();
    }

    /**
     * Update shopping list
     */
    private function updateList(int $listId, array $data): bool
    {
        $set = [];
        foreach (array_keys($data) as $key) {
            $set[] = "{$key} = :{$key}";
        }
        $data['id'] = $listId;
        $sql = "UPDATE shopping_lists SET " . implode(', ', $set) . " WHERE id = :id";
        $stmt = $this->db->prepare($sql);
        return $stmt->execute($data);
    }

    /**
     * Get full shopping list with items grouped by category
     */
    public function getShoppingList(int $listId): array
    {
        $stmt = $this->db->prepare("SELECT * FROM shopping_lists WHERE id = :id");
        $stmt->execute(['id' => $listId]);
        $list = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$list) {
            return [];
        }

        // Get items grouped by category
        $stmt = $this->db->prepare("
            SELECT
                sli.*,
                i.name_de as ingredient_name,
                ic.name_de as category_name,
                ic.icon as category_icon,
                ic.sort_order as category_order
            FROM shopping_list_items sli
            JOIN ingredients i ON i.id = sli.ingredient_id
            JOIN ingredient_categories ic ON ic.id = i.category_id
            WHERE sli.shopping_list_id = :list_id
            ORDER BY ic.sort_order, i.name_de
        ");
        $stmt->execute(['list_id' => $listId]);
        $items = $stmt->fetchAll(PDO::FETCH_ASSOC);

        // Group by category
        $byCategory = [];
        foreach ($items as $item) {
            $cat = $item['category_name'];
            if (!isset($byCategory[$cat])) {
                $byCategory[$cat] = [
                    'name' => $cat,
                    'icon' => $item['category_icon'],
                    'items' => [],
                ];
            }
            $byCategory[$cat]['items'][] = $item;
        }

        $list['categories'] = array_values($byCategory);
        $list['total_items'] = count($items);
        $list['items_to_buy'] = count(array_filter($items, fn($i) => $i['quantity_to_buy'] > 0));

        return $list;
    }

    /**
     * Mark item as purchased
     */
    public function markItemPurchased(int $itemId, ?float $actualPrice = null): bool
    {
        $stmt = $this->db->prepare("
            UPDATE shopping_list_items
            SET is_purchased = 1, purchased_at = CURRENT_TIMESTAMP, actual_price = :price
            WHERE id = :id
        ");
        return $stmt->execute(['id' => $itemId, 'price' => $actualPrice]);
    }

    /**
     * Complete shopping list and update inventory
     */
    public function completeList(int $listId): bool
    {
        // Get list info
        $stmt = $this->db->prepare("SELECT * FROM shopping_lists WHERE id = :id");
        $stmt->execute(['id' => $listId]);
        $list = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$list) {
            return false;
        }

        // Get purchased items
        $stmt = $this->db->prepare("
            SELECT * FROM shopping_list_items
            WHERE shopping_list_id = :list_id AND is_purchased = 1
        ");
        $stmt->execute(['list_id' => $listId]);
        $items = $stmt->fetchAll(PDO::FETCH_ASSOC);

        // Update inventory
        foreach ($items as $item) {
            $this->updateInventory(
                $list['family_id'],
                $item['ingredient_id'],
                $item['quantity_to_buy'],
                $item['unit']
            );
        }

        // Calculate actual cost
        $stmt = $this->db->prepare("
            SELECT SUM(actual_price) as total FROM shopping_list_items
            WHERE shopping_list_id = :list_id AND actual_price IS NOT NULL
        ");
        $stmt->execute(['list_id' => $listId]);
        $totalCost = $stmt->fetch(PDO::FETCH_ASSOC)['total'] ?? 0;

        // Mark list as completed
        $stmt = $this->db->prepare("
            UPDATE shopping_lists
            SET status = 'completed', completed_at = CURRENT_TIMESTAMP, actual_cost = :cost
            WHERE id = :id
        ");
        return $stmt->execute(['id' => $listId, 'cost' => $totalCost]);
    }

    /**
     * Update inventory quantity
     */
    private function updateInventory(int $familyId, int $ingredientId, float $quantity, string $unit): void
    {
        $stmt = $this->db->prepare("
            INSERT INTO inventory (family_id, ingredient_id, quantity, unit, updated_at)
            VALUES (:family_id, :ingredient_id, :quantity, :unit, CURRENT_TIMESTAMP)
            ON CONFLICT(family_id, ingredient_id) DO UPDATE SET
                quantity = quantity + :quantity,
                updated_at = CURRENT_TIMESTAMP
        ");
        $stmt->execute([
            'family_id' => $familyId,
            'ingredient_id' => $ingredientId,
            'quantity' => $quantity,
            'unit' => $unit,
        ]);
    }

    /**
     * Deduct ingredients from inventory after cooking
     */
    public function deductFromInventory(int $mealPlanItemId): void
    {
        // Get meal plan item with recipe ingredients
        $stmt = $this->db->prepare("
            SELECT
                mp.family_id,
                ri.ingredient_id,
                ri.unit,
                (ri.quantity *
                    (SELECT SUM(mpp.portion_multiplier)
                     FROM meal_plan_portions mpp
                     WHERE mpp.meal_plan_item_id = mpi.id)
                    / r.base_servings
                ) as quantity_used
            FROM meal_plan_items mpi
            JOIN meal_plans mp ON mp.id = mpi.meal_plan_id
            JOIN recipes r ON r.id = mpi.recipe_id
            JOIN recipe_ingredients ri ON ri.recipe_id = r.id
            WHERE mpi.id = :item_id
        ");
        $stmt->execute(['item_id' => $mealPlanItemId]);
        $ingredients = $stmt->fetchAll(PDO::FETCH_ASSOC);

        // Deduct each ingredient
        foreach ($ingredients as $ing) {
            $stmt = $this->db->prepare("
                UPDATE inventory
                SET quantity = MAX(0, quantity - :quantity), updated_at = CURRENT_TIMESTAMP
                WHERE family_id = :family_id AND ingredient_id = :ingredient_id
            ");
            $stmt->execute([
                'family_id' => $ing['family_id'],
                'ingredient_id' => $ing['ingredient_id'],
                'quantity' => $ing['quantity_used'],
            ]);
        }
    }
}
