<?php

declare(strict_types=1);

namespace App\Models;

class Family extends BaseModel
{
    protected string $table = 'families';

    /**
     * Create a new family with default trial subscription
     */
    public function createFamily(string $familyName): int
    {
        return $this->create([
            'family_name' => $familyName,
            'subscription_status' => 'trial',
            'subscription_plan' => 'free',
            'trial_ends_at' => date('Y-m-d H:i:s', strtotime('+14 days')),
        ]);
    }

    /**
     * Get family with all profiles
     */
    public function getWithProfiles(int $familyId): ?array
    {
        $family = $this->find($familyId);
        if (!$family) {
            return null;
        }

        $stmt = $this->db->prepare(
            "SELECT * FROM profiles WHERE family_id = :family_id AND is_active = 1"
        );
        $stmt->execute(['family_id' => $familyId]);
        $family['profiles'] = $stmt->fetchAll(\PDO::FETCH_ASSOC);

        return $family;
    }

    /**
     * Get family's banned ingredients (hard bans from all profiles)
     */
    public function getBannedIngredients(int $familyId): array
    {
        $sql = "
            SELECT DISTINCT i.id, i.name, i.name_de
            FROM profile_ingredient_preferences pip
            JOIN profiles p ON p.id = pip.profile_id
            JOIN ingredients i ON i.id = pip.ingredient_id
            WHERE p.family_id = :family_id
              AND p.is_active = 1
              AND pip.preference = 'banned'
        ";
        $stmt = $this->db->prepare($sql);
        $stmt->execute(['family_id' => $familyId]);
        return $stmt->fetchAll(\PDO::FETCH_ASSOC);
    }

    /**
     * Get family's favorite ingredients (favorites from all profiles)
     */
    public function getFavoriteIngredients(int $familyId): array
    {
        $sql = "
            SELECT i.id, i.name, i.name_de, COUNT(*) as favorite_count
            FROM profile_ingredient_preferences pip
            JOIN profiles p ON p.id = pip.profile_id
            JOIN ingredients i ON i.id = pip.ingredient_id
            WHERE p.family_id = :family_id
              AND p.is_active = 1
              AND pip.preference = 'favorite'
            GROUP BY i.id
            ORDER BY favorite_count DESC
        ";
        $stmt = $this->db->prepare($sql);
        $stmt->execute(['family_id' => $familyId]);
        return $stmt->fetchAll(\PDO::FETCH_ASSOC);
    }

    /**
     * Update Stripe customer ID
     */
    public function setStripeCustomer(int $familyId, string $customerId): bool
    {
        return $this->update($familyId, [
            'stripe_customer_id' => $customerId,
            'updated_at' => date('Y-m-d H:i:s'),
        ]);
    }

    /**
     * Update subscription status
     */
    public function updateSubscription(int $familyId, string $plan, string $status, ?string $subscriptionId = null): bool
    {
        $data = [
            'subscription_plan' => $plan,
            'subscription_status' => $status,
            'updated_at' => date('Y-m-d H:i:s'),
        ];
        if ($subscriptionId) {
            $data['stripe_subscription_id'] = $subscriptionId;
        }
        return $this->update($familyId, $data);
    }

    /**
     * Check if subscription is active
     */
    public function hasActiveSubscription(int $familyId): bool
    {
        $family = $this->find($familyId);
        if (!$family) {
            return false;
        }

        // Check for active paid subscription
        if ($family['subscription_status'] === 'active') {
            return true;
        }

        // Check if still in trial period
        if ($family['subscription_status'] === 'trial' && $family['trial_ends_at']) {
            return strtotime($family['trial_ends_at']) > time();
        }

        return false;
    }

    /**
     * Get subscription limits based on plan
     */
    public function getSubscriptionLimits(int $familyId): array
    {
        $family = $this->find($familyId);
        $config = require __DIR__ . '/../../config/config.php';

        $plan = $family['subscription_plan'] ?? 'free';
        return $config['plans'][$plan]['features'] ?? $config['plans']['free']['features'];
    }
}
