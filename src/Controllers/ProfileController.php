<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Models\Profile;
use App\Models\Family;
use App\Models\User;
use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;
use PDO;

class ProfileController
{
    private PDO $db;
    private Profile $profileModel;
    private Family $familyModel;
    private User $userModel;
    private array $config;

    public function __construct(PDO $db, array $config)
    {
        $this->db = $db;
        $this->config = $config;
        $this->profileModel = new Profile($db);
        $this->familyModel = new Family($db);
        $this->userModel = new User($db);
    }

    /**
     * List all profiles in family
     */
    public function index(Request $request, Response $response): Response
    {
        $familyId = $request->getAttribute('family_id');
        $profiles = $this->profileModel->getFamilyProfiles($familyId);

        // Add email info for profiles with user accounts
        foreach ($profiles as &$profile) {
            if (!empty($profile['user_id'])) {
                $user = $this->userModel->find($profile['user_id']);
                if ($user && $user['is_active']) {
                    $profile['email'] = $user['email'];
                    $profile['has_login'] = true;
                } else {
                    $profile['has_login'] = false;
                }
            } else {
                $profile['has_login'] = false;
            }
        }

        return $this->json($response, [
            'success' => true,
            'profiles' => $profiles,
        ]);
    }

    /**
     * Create new profile
     */
    public function create(Request $request, Response $response): Response
    {
        $familyId = $request->getAttribute('family_id');
        $data = $request->getParsedBody();

        // Check profile limit
        $limits = $this->familyModel->getSubscriptionLimits($familyId);
        $maxProfiles = $limits['profiles'] ?? 2;

        $currentCount = $this->profileModel->count(['family_id' => $familyId, 'is_active' => 1]);

        if ($currentCount >= $maxProfiles) {
            return $this->json($response, [
                'success' => false,
                'error' => "Maximale Anzahl Profile erreicht ({$maxProfiles})",
            ], 403);
        }

        // Validate
        if (empty($data['display_name'])) {
            return $this->json($response, ['success' => false, 'error' => 'Name erforderlich'], 400);
        }

        // Validate weight (allow from 2kg for babies)
        $weight = $data['weight_kg'] ?? $data['current_weight_kg'] ?? null;
        if ($weight !== null && ($weight < 2 || $weight > 500)) {
            return $this->json($response, ['success' => false, 'error' => 'Gewicht muss zwischen 2 und 500 kg liegen'], 400);
        }

        try {
            // Accept both weight_kg and current_weight_kg
            $weightKg = $data['weight_kg'] ?? $data['current_weight_kg'] ?? null;

            $profileData = [
                'family_id' => $familyId,
                'display_name' => $data['display_name'],
                'gender' => $data['gender'] ?? null,
                'birth_date' => $data['birth_date'] ?? null,
                'height_cm' => $data['height_cm'] ?? null,
                'current_weight_kg' => $weightKg,
                'activity_level' => $data['activity_level'] ?? 'moderate',
                'goal' => $data['goal'] ?? 'hold',
                'goal_intensity' => $data['goal_intensity'] ?? 'moderate',
                'avatar_color' => $data['avatar_color'] ?? $this->randomColor(),
                // Allergien
                'allergy_gluten' => !empty($data['allergy_gluten']) ? 1 : 0,
                'allergy_lactose' => !empty($data['allergy_lactose']) ? 1 : 0,
                'allergy_nuts' => !empty($data['allergy_nuts']) ? 1 : 0,
                'allergy_peanuts' => !empty($data['allergy_peanuts']) ? 1 : 0,
                'allergy_eggs' => !empty($data['allergy_eggs']) ? 1 : 0,
                'allergy_soy' => !empty($data['allergy_soy']) ? 1 : 0,
                'allergy_fish' => !empty($data['allergy_fish']) ? 1 : 0,
                'allergy_shellfish' => !empty($data['allergy_shellfish']) ? 1 : 0,
                'allergy_celery' => !empty($data['allergy_celery']) ? 1 : 0,
                'allergy_mustard' => !empty($data['allergy_mustard']) ? 1 : 0,
                'allergy_sesame' => !empty($data['allergy_sesame']) ? 1 : 0,
                'allergy_sulfites' => !empty($data['allergy_sulfites']) ? 1 : 0,
                'allergy_lupin' => !empty($data['allergy_lupin']) ? 1 : 0,
            ];

            // Handle login credentials if provided
            $userId = null;
            if (!empty($data['email']) && !empty($data['password'])) {
                // Validate email format
                if (!filter_var($data['email'], FILTER_VALIDATE_EMAIL)) {
                    return $this->json($response, ['success' => false, 'error' => 'Ungültige E-Mail-Adresse'], 400);
                }

                // Check if email already exists
                $existingUser = $this->userModel->findByEmail($data['email']);
                if ($existingUser) {
                    return $this->json($response, ['success' => false, 'error' => 'E-Mail wird bereits verwendet'], 400);
                }

                // Validate password (min 6 chars for family members)
                if (strlen($data['password']) < 6) {
                    return $this->json($response, ['success' => false, 'error' => 'Passwort muss mindestens 6 Zeichen haben'], 400);
                }

                // Create pre-verified user account
                $userId = $this->userModel->createVerifiedUser($familyId, $data['email'], $data['password'], 'member');
                $profileData['user_id'] = $userId;
            }

            $profileId = $this->profileModel->createProfile($profileData);
            $profile = $this->profileModel->find($profileId);

            // Add email to response if user was created
            if ($userId) {
                $profile['email'] = strtolower($data['email']);
                $profile['has_login'] = true;
            }

            return $this->json($response, [
                'success' => true,
                'profile' => $profile,
            ], 201);
        } catch (\Exception $e) {
            return $this->json($response, ['success' => false, 'error' => $e->getMessage()], 500);
        }
    }

    /**
     * Get single profile with preferences
     */
    public function show(Request $request, Response $response, array $args): Response
    {
        $familyId = $request->getAttribute('family_id');
        $profileId = (int) $args['id'];

        $profile = $this->profileModel->getWithPreferences($profileId);

        if (!$profile || $profile['family_id'] !== $familyId) {
            return $this->json($response, ['success' => false, 'error' => 'Profil nicht gefunden'], 404);
        }

        // Add email info if user exists
        if (!empty($profile['user_id'])) {
            $user = $this->userModel->find($profile['user_id']);
            if ($user && $user['is_active']) {
                $profile['email'] = $user['email'];
                $profile['has_login'] = true;
            } else {
                $profile['has_login'] = false;
            }
        } else {
            $profile['has_login'] = false;
        }

        return $this->json($response, [
            'success' => true,
            'profile' => $profile,
        ]);
    }

    /**
     * Update profile
     */
    public function update(Request $request, Response $response, array $args): Response
    {
        $familyId = $request->getAttribute('family_id');
        $profileId = (int) $args['id'];
        $data = $request->getParsedBody();

        $profile = $this->profileModel->find($profileId);

        if (!$profile || $profile['family_id'] !== $familyId) {
            return $this->json($response, ['success' => false, 'error' => 'Profil nicht gefunden'], 404);
        }

        // Accept both weight_kg and current_weight_kg
        if (isset($data['weight_kg']) && !isset($data['current_weight_kg'])) {
            $data['current_weight_kg'] = $data['weight_kg'];
        }

        // Filter allowed fields
        $allowed = ['display_name', 'gender', 'birth_date', 'height_cm', 'current_weight_kg',
                    'activity_level', 'goal', 'goal_intensity', 'avatar_color',
                    // Allergien
                    'allergy_gluten', 'allergy_lactose', 'allergy_nuts', 'allergy_peanuts',
                    'allergy_eggs', 'allergy_soy', 'allergy_fish', 'allergy_shellfish',
                    'allergy_celery', 'allergy_mustard', 'allergy_sesame', 'allergy_sulfites', 'allergy_lupin'];
        $updateData = array_intersect_key($data, array_flip($allowed));

        // Convert boolean allergy values to integers
        foreach ($updateData as $key => $value) {
            if (str_starts_with($key, 'allergy_')) {
                $updateData[$key] = $value ? 1 : 0;
            }
        }

        // Handle login credentials
        if (isset($data['email']) || isset($data['password'])) {
            $existingUserId = $profile['user_id'] ?? null;

            // If email is provided (add/update login)
            if (!empty($data['email'])) {
                // Validate email format
                if (!filter_var($data['email'], FILTER_VALIDATE_EMAIL)) {
                    return $this->json($response, ['success' => false, 'error' => 'Ungültige E-Mail-Adresse'], 400);
                }

                // Check if email is already used by another user
                $existingUser = $this->userModel->findByEmail($data['email']);
                if ($existingUser && (!$existingUserId || $existingUser['id'] !== $existingUserId)) {
                    return $this->json($response, ['success' => false, 'error' => 'E-Mail wird bereits verwendet'], 400);
                }

                if ($existingUserId) {
                    // Update existing user
                    $this->userModel->updateEmail($existingUserId, $data['email']);
                    if (!empty($data['password'])) {
                        if (strlen($data['password']) < 6) {
                            return $this->json($response, ['success' => false, 'error' => 'Passwort muss mindestens 6 Zeichen haben'], 400);
                        }
                        $this->userModel->updatePassword($existingUserId, $data['password']);
                    }
                } else {
                    // Create new user for profile
                    if (empty($data['password'])) {
                        return $this->json($response, ['success' => false, 'error' => 'Passwort erforderlich für neuen Login'], 400);
                    }
                    if (strlen($data['password']) < 6) {
                        return $this->json($response, ['success' => false, 'error' => 'Passwort muss mindestens 6 Zeichen haben'], 400);
                    }
                    $userId = $this->userModel->createVerifiedUser($familyId, $data['email'], $data['password'], 'member');
                    $updateData['user_id'] = $userId;
                }
            } elseif ($data['email'] === '' && $existingUserId) {
                // Remove login (set email to empty string means remove)
                // We soft-delete by setting user inactive, keep user_id reference
                $this->userModel->update($existingUserId, ['is_active' => 0]);
            }
        }

        if (empty($updateData) && !isset($data['email']) && !isset($data['password'])) {
            return $this->json($response, ['success' => false, 'error' => 'Keine gültigen Felder'], 400);
        }

        if (!empty($updateData)) {
            $this->profileModel->updateProfile($profileId, $updateData);
        }

        $updated = $this->profileModel->find($profileId);

        // Add email info if user exists
        if (!empty($updated['user_id'])) {
            $user = $this->userModel->find($updated['user_id']);
            if ($user && $user['is_active']) {
                $updated['email'] = $user['email'];
                $updated['has_login'] = true;
            }
        }

        return $this->json($response, [
            'success' => true,
            'profile' => $updated,
        ]);
    }

    /**
     * Delete profile
     */
    public function delete(Request $request, Response $response, array $args): Response
    {
        $familyId = $request->getAttribute('family_id');
        $profileId = (int) $args['id'];

        $profile = $this->profileModel->find($profileId);

        if (!$profile || $profile['family_id'] !== $familyId) {
            return $this->json($response, ['success' => false, 'error' => 'Profil nicht gefunden'], 404);
        }

        // Check if it's the last profile
        $count = $this->profileModel->count(['family_id' => $familyId, 'is_active' => 1]);
        if ($count <= 1) {
            return $this->json($response, ['success' => false, 'error' => 'Mindestens ein Profil erforderlich'], 400);
        }

        // Soft delete
        $this->profileModel->update($profileId, ['is_active' => 0]);

        return $this->json($response, ['success' => true, 'message' => 'Profil gelöscht']);
    }

    /**
     * Set ingredient preference for profile
     */
    public function setIngredientPreference(Request $request, Response $response, array $args): Response
    {
        $familyId = $request->getAttribute('family_id');
        $profileId = (int) $args['id'];
        $data = $request->getParsedBody();

        $profile = $this->profileModel->find($profileId);

        if (!$profile || $profile['family_id'] !== $familyId) {
            return $this->json($response, ['success' => false, 'error' => 'Profil nicht gefunden'], 404);
        }

        if (empty($data['ingredient_id']) || empty($data['preference'])) {
            return $this->json($response, ['success' => false, 'error' => 'ingredient_id und preference erforderlich'], 400);
        }

        $validPreferences = ['favorite', 'neutral', 'dislike', 'banned'];
        if (!in_array($data['preference'], $validPreferences)) {
            return $this->json($response, ['success' => false, 'error' => 'Ungültige Präferenz'], 400);
        }

        $this->profileModel->setIngredientPreference(
            $profileId,
            (int) $data['ingredient_id'],
            $data['preference'],
            $data['reason'] ?? null
        );

        return $this->json($response, ['success' => true, 'message' => 'Präferenz gespeichert']);
    }

    /**
     * Set category preference for profile
     */
    public function setCategoryPreference(Request $request, Response $response, array $args): Response
    {
        $familyId = $request->getAttribute('family_id');
        $profileId = (int) $args['id'];
        $data = $request->getParsedBody();

        $profile = $this->profileModel->find($profileId);

        if (!$profile || $profile['family_id'] !== $familyId) {
            return $this->json($response, ['success' => false, 'error' => 'Profil nicht gefunden'], 404);
        }

        if (empty($data['category_id']) || empty($data['preference'])) {
            return $this->json($response, ['success' => false, 'error' => 'category_id und preference erforderlich'], 400);
        }

        $this->profileModel->setCategoryPreference(
            $profileId,
            (int) $data['category_id'],
            $data['preference'],
            $data['reason'] ?? null
        );

        return $this->json($response, ['success' => true, 'message' => 'Präferenz gespeichert']);
    }

    /**
     * Bulk set preferences
     */
    public function setBulkPreferences(Request $request, Response $response, array $args): Response
    {
        $familyId = $request->getAttribute('family_id');
        $profileId = (int) $args['id'];
        $data = $request->getParsedBody();

        $profile = $this->profileModel->find($profileId);

        if (!$profile || $profile['family_id'] !== $familyId) {
            return $this->json($response, ['success' => false, 'error' => 'Profil nicht gefunden'], 404);
        }

        $count = 0;

        // Process ingredient preferences
        if (!empty($data['ingredients']) && is_array($data['ingredients'])) {
            foreach ($data['ingredients'] as $pref) {
                if (!empty($pref['ingredient_id']) && !empty($pref['preference'])) {
                    $this->profileModel->setIngredientPreference(
                        $profileId,
                        (int) $pref['ingredient_id'],
                        $pref['preference'],
                        $pref['reason'] ?? null
                    );
                    $count++;
                }
            }
        }

        // Process category preferences
        if (!empty($data['categories']) && is_array($data['categories'])) {
            foreach ($data['categories'] as $pref) {
                if (!empty($pref['category_id']) && !empty($pref['preference'])) {
                    $this->profileModel->setCategoryPreference(
                        $profileId,
                        (int) $pref['category_id'],
                        $pref['preference'],
                        $pref['reason'] ?? null
                    );
                    $count++;
                }
            }
        }

        return $this->json($response, [
            'success' => true,
            'message' => "{$count} Präferenzen gespeichert",
        ]);
    }

    /**
     * Get weight history
     */
    public function weightHistory(Request $request, Response $response, array $args): Response
    {
        $familyId = $request->getAttribute('family_id');
        $profileId = (int) $args['id'];

        $profile = $this->profileModel->find($profileId);

        if (!$profile || $profile['family_id'] !== $familyId) {
            return $this->json($response, ['success' => false, 'error' => 'Profil nicht gefunden'], 404);
        }

        $limit = (int) ($request->getQueryParams()['limit'] ?? 30);
        $history = $this->profileModel->getWeightHistory($profileId, $limit);

        return $this->json($response, [
            'success' => true,
            'weight_history' => $history,
        ]);
    }

    /**
     * Record new weight
     */
    public function recordWeight(Request $request, Response $response, array $args): Response
    {
        $familyId = $request->getAttribute('family_id');
        $profileId = (int) $args['id'];
        $data = $request->getParsedBody();

        $profile = $this->profileModel->find($profileId);

        if (!$profile || $profile['family_id'] !== $familyId) {
            return $this->json($response, ['success' => false, 'error' => 'Profil nicht gefunden'], 404);
        }

        if (empty($data['weight'])) {
            return $this->json($response, ['success' => false, 'error' => 'Gewicht erforderlich'], 400);
        }

        $weight = (float) $data['weight'];
        if ($weight < 20 || $weight > 500) {
            return $this->json($response, ['success' => false, 'error' => 'Ungültiges Gewicht'], 400);
        }

        // Update profile and record history
        $this->profileModel->updateProfile($profileId, ['current_weight_kg' => $weight]);
        $historyId = $this->profileModel->recordWeight($profileId, $weight, $data['notes'] ?? null);

        $updated = $this->profileModel->find($profileId);

        return $this->json($response, [
            'success' => true,
            'profile' => $updated,
            'history_id' => $historyId,
        ]);
    }

    private function randomColor(): string
    {
        $colors = ['#3B82F6', '#10B981', '#F59E0B', '#EF4444', '#8B5CF6', '#EC4899', '#06B6D4'];
        return $colors[array_rand($colors)];
    }

    private function json(Response $response, array $data, int $status = 200): Response
    {
        $response->getBody()->write(json_encode($data, JSON_UNESCAPED_UNICODE));
        return $response
            ->withStatus($status)
            ->withHeader('Content-Type', 'application/json');
    }
}
