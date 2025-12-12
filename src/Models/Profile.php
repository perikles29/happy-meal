<?php

declare(strict_types=1);

namespace App\Models;

class Profile extends BaseModel
{
    protected string $table = 'profiles';

    /**
     * Create profile and calculate nutritional targets
     */
    public function createProfile(array $data): int
    {
        // Calculate BMR, TDEE, and targets
        $calculated = $this->calculateNutritionalTargets($data);
        $data = array_merge($data, $calculated);

        $profileId = $this->create($data);

        // Record initial weight
        if (isset($data['current_weight_kg'])) {
            $this->recordWeight($profileId, (float) $data['current_weight_kg']);
        }

        return $profileId;
    }

    /**
     * Update profile and recalculate targets if biometrics changed
     */
    public function updateProfile(int $profileId, array $data): bool
    {
        // Check if we need to recalculate
        $biometricFields = ['gender', 'birth_date', 'height_cm', 'current_weight_kg', 'activity_level', 'goal', 'goal_intensity'];
        $needsRecalculation = false;

        foreach ($biometricFields as $field) {
            if (isset($data[$field])) {
                $needsRecalculation = true;
                break;
            }
        }

        if ($needsRecalculation) {
            $current = $this->find($profileId);
            $merged = array_merge($current, $data);
            $calculated = $this->calculateNutritionalTargets($merged);
            $data = array_merge($data, $calculated);
        }

        $data['updated_at'] = date('Y-m-d H:i:s');

        // Record weight change if applicable
        if (isset($data['current_weight_kg'])) {
            $this->recordWeight($profileId, (float) $data['current_weight_kg']);
        }

        return $this->update($profileId, $data);
    }

    /**
     * Calculate BMR using Mifflin-St Jeor equation
     */
    public function calculateBMR(string $gender, int $weightKg, int $heightCm, int $age): int
    {
        // Mifflin-St Jeor Equation (more accurate than Harris-Benedict)
        if ($gender === 'male') {
            return (int) round(10 * $weightKg + 6.25 * $heightCm - 5 * $age + 5);
        } else {
            return (int) round(10 * $weightKg + 6.25 * $heightCm - 5 * $age - 161);
        }
    }

    /**
     * Calculate TDEE (Total Daily Energy Expenditure)
     */
    public function calculateTDEE(int $bmr, string $activityLevel): int
    {
        $config = require __DIR__ . '/../../config/config.php';
        $multiplier = $config['activity_multipliers'][$activityLevel] ?? 1.55;
        return (int) round($bmr * $multiplier);
    }

    /**
     * Calculate all nutritional targets
     */
    public function calculateNutritionalTargets(array $data): array
    {
        $config = require __DIR__ . '/../../config/config.php';

        // Calculate age from birth_date
        $birthDate = $data['birth_date'] ?? null;
        $age = $birthDate ? (int) date_diff(date_create($birthDate), date_create('today'))->y : 30;

        $gender = $data['gender'] ?? 'male';
        $weight = (int) ($data['current_weight_kg'] ?? 70);
        $height = (int) ($data['height_cm'] ?? 170);
        $activityLevel = $data['activity_level'] ?? 'moderate';
        $goal = $data['goal'] ?? 'hold';
        $goalIntensity = $data['goal_intensity'] ?? 'moderate';

        // Calculate BMR and TDEE
        $bmr = $this->calculateBMR($gender, $weight, $height, $age);
        $tdee = $this->calculateTDEE($bmr, $activityLevel);

        // Apply goal adjustment
        $adjustment = $config['goal_adjustments'][$goal][$goalIntensity] ?? 0;
        $targetCalories = max(1200, $tdee + $adjustment); // Never below 1200

        // Calculate macros
        $macros = $config['macro_distribution'][$goal] ?? $config['macro_distribution']['hold'];
        $proteinCals = $targetCalories * $macros['protein'];
        $carbsCals = $targetCalories * $macros['carbs'];
        $fatCals = $targetCalories * $macros['fat'];

        return [
            'bmr' => $bmr,
            'tdee' => $tdee,
            'target_calories' => $targetCalories,
            'target_protein_g' => (int) round($proteinCals / 4),  // 4 cal per gram protein
            'target_carbs_g' => (int) round($carbsCals / 4),      // 4 cal per gram carbs
            'target_fat_g' => (int) round($fatCals / 9),          // 9 cal per gram fat
        ];
    }

    /**
     * Record weight in history
     */
    public function recordWeight(int $profileId, float $weight, ?string $notes = null): int
    {
        $stmt = $this->db->prepare("
            INSERT INTO weight_history (profile_id, weight_kg, notes, recorded_at)
            VALUES (:profile_id, :weight_kg, :notes, :recorded_at)
        ");
        $stmt->execute([
            'profile_id' => $profileId,
            'weight_kg' => $weight,
            'notes' => $notes,
            'recorded_at' => date('Y-m-d'),
        ]);
        return (int) $this->db->lastInsertId();
    }

    /**
     * Get weight history
     */
    public function getWeightHistory(int $profileId, int $limit = 30): array
    {
        $stmt = $this->db->prepare("
            SELECT * FROM weight_history
            WHERE profile_id = :profile_id
            ORDER BY recorded_at DESC
            LIMIT :limit
        ");
        $stmt->bindValue(':profile_id', $profileId, \PDO::PARAM_INT);
        $stmt->bindValue(':limit', $limit, \PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll(\PDO::FETCH_ASSOC);
    }

    /**
     * Get profile with all preferences
     */
    public function getWithPreferences(int $profileId): ?array
    {
        $profile = $this->find($profileId);
        if (!$profile) {
            return null;
        }

        // Get ingredient preferences
        $stmt = $this->db->prepare("
            SELECT pip.*, i.name, i.name_de, ic.name as category_name
            FROM profile_ingredient_preferences pip
            JOIN ingredients i ON i.id = pip.ingredient_id
            JOIN ingredient_categories ic ON ic.id = i.category_id
            WHERE pip.profile_id = :profile_id
            ORDER BY pip.preference, i.name_de
        ");
        $stmt->execute(['profile_id' => $profileId]);
        $profile['ingredient_preferences'] = $stmt->fetchAll(\PDO::FETCH_ASSOC);

        // Get category preferences
        $stmt = $this->db->prepare("
            SELECT pcp.*, ic.name, ic.name_de
            FROM profile_category_preferences pcp
            JOIN ingredient_categories ic ON ic.id = pcp.category_id
            WHERE pcp.profile_id = :profile_id
        ");
        $stmt->execute(['profile_id' => $profileId]);
        $profile['category_preferences'] = $stmt->fetchAll(\PDO::FETCH_ASSOC);

        return $profile;
    }

    /**
     * Set ingredient preference
     */
    public function setIngredientPreference(int $profileId, int $ingredientId, string $preference, ?string $reason = null): bool
    {
        $stmt = $this->db->prepare("
            INSERT INTO profile_ingredient_preferences (profile_id, ingredient_id, preference, reason)
            VALUES (:profile_id, :ingredient_id, :preference, :reason)
            ON CONFLICT(profile_id, ingredient_id) DO UPDATE SET
                preference = :preference,
                reason = :reason,
                updated_at = CURRENT_TIMESTAMP
        ");
        return $stmt->execute([
            'profile_id' => $profileId,
            'ingredient_id' => $ingredientId,
            'preference' => $preference,
            'reason' => $reason,
        ]);
    }

    /**
     * Set category preference
     */
    public function setCategoryPreference(int $profileId, int $categoryId, string $preference, ?string $reason = null): bool
    {
        $stmt = $this->db->prepare("
            INSERT INTO profile_category_preferences (profile_id, category_id, preference, reason)
            VALUES (:profile_id, :category_id, :preference, :reason)
            ON CONFLICT(profile_id, category_id) DO UPDATE SET
                preference = :preference,
                reason = :reason
        ");
        return $stmt->execute([
            'profile_id' => $profileId,
            'category_id' => $categoryId,
            'preference' => $preference,
            'reason' => $reason,
        ]);
    }

    /**
     * Get all profiles for a family
     */
    public function getFamilyProfiles(int $familyId): array
    {
        return $this->findAllBy(['family_id' => $familyId, 'is_active' => 1]);
    }
}
