<?php

declare(strict_types=1);

namespace App\Models;

class User extends BaseModel
{
    protected string $table = 'users';

    /**
     * Find user by email
     */
    public function findByEmail(string $email): ?array
    {
        return $this->findBy(['email' => strtolower($email)]);
    }

    /**
     * Create new user with hashed password
     */
    public function createUser(int $familyId, string $email, string $password, string $role = 'member'): int
    {
        return $this->create([
            'family_id' => $familyId,
            'email' => strtolower($email),
            'password_hash' => password_hash($password, PASSWORD_ARGON2ID),
            'role' => $role,
            'verification_token' => bin2hex(random_bytes(32)),
        ]);
    }

    /**
     * Verify password
     */
    public function verifyPassword(array $user, string $password): bool
    {
        return password_verify($password, $user['password_hash']);
    }

    /**
     * Mark email as verified
     */
    public function verifyEmail(int $userId): bool
    {
        return $this->update($userId, [
            'email_verified_at' => date('Y-m-d H:i:s'),
            'verification_token' => null,
        ]);
    }

    /**
     * Update last login
     */
    public function recordLogin(int $userId): bool
    {
        return $this->update($userId, [
            'last_login_at' => date('Y-m-d H:i:s'),
        ]);
    }

    /**
     * Generate password reset token
     */
    public function createPasswordResetToken(int $userId): string
    {
        $token = bin2hex(random_bytes(32));
        $this->update($userId, [
            'password_reset_token' => $token,
            'password_reset_expires' => date('Y-m-d H:i:s', strtotime('+1 hour')),
        ]);
        return $token;
    }

    /**
     * Reset password with token
     */
    public function resetPassword(string $token, string $newPassword): bool
    {
        $user = $this->findBy(['password_reset_token' => $token]);
        if (!$user) {
            return false;
        }

        if (strtotime($user['password_reset_expires']) < time()) {
            return false;
        }

        return $this->update($user['id'], [
            'password_hash' => password_hash($newPassword, PASSWORD_ARGON2ID),
            'password_reset_token' => null,
            'password_reset_expires' => null,
        ]);
    }

    /**
     * Get user with family and profile
     */
    public function getWithDetails(int $userId): ?array
    {
        $sql = "
            SELECT
                u.*,
                f.family_name,
                f.subscription_status,
                f.subscription_plan,
                p.id as profile_id,
                p.display_name,
                p.target_calories
            FROM users u
            JOIN families f ON f.id = u.family_id
            LEFT JOIN profiles p ON p.user_id = u.id AND p.is_active = 1
            WHERE u.id = :user_id
        ";
        $stmt = $this->db->prepare($sql);
        $stmt->execute(['user_id' => $userId]);
        $result = $stmt->fetch(\PDO::FETCH_ASSOC);
        return $result ?: null;
    }

    /**
     * Get all users in a family
     */
    public function getFamilyUsers(int $familyId): array
    {
        return $this->findAllBy(['family_id' => $familyId]);
    }

    /**
     * Create a pre-verified user (for family profiles created by admin)
     * These users can login immediately without email verification
     */
    public function createVerifiedUser(int $familyId, string $email, string $password, string $role = 'member'): int
    {
        return $this->create([
            'family_id' => $familyId,
            'email' => strtolower($email),
            'password_hash' => password_hash($password, PASSWORD_ARGON2ID),
            'role' => $role,
            'is_active' => 1,
            'email_verified_at' => date('Y-m-d H:i:s'), // Pre-verified!
            'verification_token' => null,
        ]);
    }

    /**
     * Update user password
     */
    public function updatePassword(int $userId, string $newPassword): bool
    {
        return $this->update($userId, [
            'password_hash' => password_hash($newPassword, PASSWORD_ARGON2ID),
        ]);
    }

    /**
     * Update user email
     */
    public function updateEmail(int $userId, string $newEmail): bool
    {
        return $this->update($userId, [
            'email' => strtolower($newEmail),
        ]);
    }
}
