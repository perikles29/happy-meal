<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Models\User;
use App\Models\Family;
use App\Models\Profile;
use App\Services\EmailService;
use App\Middleware\AuthMiddleware;
use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;
use PDO;

class AuthController
{
    private PDO $db;
    private User $userModel;
    private Family $familyModel;
    private Profile $profileModel;
    private EmailService $emailService;
    private array $config;

    public function __construct(PDO $db, array $config)
    {
        $this->db = $db;
        $this->config = $config;
        $this->userModel = new User($db);
        $this->familyModel = new Family($db);
        $this->profileModel = new Profile($db);
        $this->emailService = new EmailService($db);
    }

    /**
     * Register new family and user
     */
    public function register(Request $request, Response $response): Response
    {
        $data = $request->getParsedBody();

        // Validate
        $errors = [];
        if (empty($data['email'])) {
            $errors[] = 'E-Mail ist erforderlich';
        } elseif (!filter_var($data['email'], FILTER_VALIDATE_EMAIL)) {
            $errors[] = 'Ungültige E-Mail-Adresse';
        }

        // Password validation
        $password = $data['password'] ?? '';
        if (empty($password)) {
            $errors[] = 'Passwort ist erforderlich';
        } else {
            $passwordErrors = $this->validatePasswordStrength($password);
            $errors = array_merge($errors, $passwordErrors);
        }

        if (empty($data['family_name'])) {
            $errors[] = 'Familienname ist erforderlich';
        }
        if (empty($data['display_name'])) {
            $errors[] = 'Anzeigename ist erforderlich';
        }

        if (!empty($errors)) {
            return $this->json($response, ['success' => false, 'errors' => $errors], 400);
        }

        // Check if email exists
        $existingUser = $this->userModel->findByEmail($data['email']);
        if ($existingUser) {
            return $this->json($response, ['success' => false, 'error' => 'E-Mail bereits registriert'], 400);
        }

        try {
            $this->db->beginTransaction();

            // Create family
            $familyId = $this->familyModel->createFamily($data['family_name']);

            // Create user
            $userId = $this->userModel->createUser(
                $familyId,
                $data['email'],
                $data['password'],
                'admin' // First user is admin
            );

            // Create profile for user
            $profileData = [
                'family_id' => $familyId,
                'user_id' => $userId,
                'display_name' => $data['display_name'],
                'gender' => $data['gender'] ?? null,
                'birth_date' => $data['birth_date'] ?? null,
                'height_cm' => $data['height_cm'] ?? null,
                'current_weight_kg' => $data['current_weight_kg'] ?? null,
                'activity_level' => $data['activity_level'] ?? 'moderate',
                'goal' => $data['goal'] ?? 'hold',
            ];
            $profileId = $this->profileModel->createProfile($profileData);

            $this->db->commit();

            // Get user for token
            $user = $this->userModel->find($userId);

            // Send verification email immediately
            $verificationUrl = $this->config['app']['url'] . '/verify?token=' . $user['verification_token'];
            $emailHtml = $this->emailService->generateWelcomeEmail($data['display_name'], $verificationUrl);
            $this->emailService->sendAndLog($data['email'], 'Willkommen bei Super Family - Bitte bestätige deine E-Mail', $emailHtml, 'welcome', $userId);

            // Generate token
            $token = AuthMiddleware::generateToken([
                'user_id' => $userId,
                'family_id' => $familyId,
                'email' => $data['email'],
                'role' => 'admin',
            ], $this->config);

            return $this->json($response, [
                'success' => true,
                'token' => $token,
                'user' => [
                    'id' => $userId,
                    'email' => $data['email'],
                    'family_id' => $familyId,
                    'profile_id' => $profileId,
                ],
            ], 201);
        } catch (\Exception $e) {
            $this->db->rollBack();
            return $this->json($response, ['success' => false, 'error' => $e->getMessage()], 500);
        }
    }

    /**
     * Login
     */
    public function login(Request $request, Response $response): Response
    {
        $data = $request->getParsedBody();

        if (empty($data['email']) || empty($data['password'])) {
            return $this->json($response, ['success' => false, 'error' => 'E-Mail und Passwort erforderlich'], 400);
        }

        $user = $this->userModel->findByEmail($data['email']);

        if (!$user || !$this->userModel->verifyPassword($user, $data['password'])) {
            return $this->json($response, ['success' => false, 'error' => 'Ungültige Anmeldedaten'], 401);
        }

        if (!$user['is_active']) {
            return $this->json($response, ['success' => false, 'error' => 'Account deaktiviert'], 403);
        }

        if (empty($user['email_verified_at'])) {
            return $this->json($response, [
                'success' => false,
                'error' => 'E-Mail noch nicht bestätigt. Bitte prüfe dein Postfach.',
                'email_not_verified' => true,
            ], 403);
        }

        // Update last login
        $this->userModel->recordLogin($user['id']);

        // Get family info
        $family = $this->familyModel->find($user['family_id']);

        // Generate token
        $token = AuthMiddleware::generateToken([
            'user_id' => $user['id'],
            'family_id' => $user['family_id'],
            'email' => $user['email'],
            'role' => $user['role'],
        ], $this->config);

        return $this->json($response, [
            'success' => true,
            'token' => $token,
            'user' => [
                'id' => $user['id'],
                'email' => $user['email'],
                'role' => $user['role'],
                'family_id' => $user['family_id'],
                'family_name' => $family['family_name'],
                'subscription_plan' => $family['subscription_plan'],
                'subscription_status' => $family['subscription_status'],
            ],
        ]);
    }

    /**
     * Get current user info
     */
    public function me(Request $request, Response $response): Response
    {
        $userId = $request->getAttribute('user_id');
        $user = $this->userModel->getWithDetails($userId);

        if (!$user) {
            return $this->json($response, ['success' => false, 'error' => 'User nicht gefunden'], 404);
        }

        // Remove sensitive data
        unset($user['password_hash'], $user['verification_token'], $user['password_reset_token']);

        return $this->json($response, ['success' => true, 'user' => $user]);
    }

    /**
     * Verify email
     */
    public function verifyEmail(Request $request, Response $response): Response
    {
        $token = $request->getQueryParams()['token'] ?? '';

        if (empty($token)) {
            return $this->json($response, ['success' => false, 'error' => 'Token fehlt'], 400);
        }

        $user = $this->userModel->findBy(['verification_token' => $token]);

        if (!$user) {
            return $this->json($response, ['success' => false, 'error' => 'Ungültiger Token'], 400);
        }

        $this->userModel->verifyEmail($user['id']);

        return $this->json($response, ['success' => true, 'message' => 'E-Mail bestätigt']);
    }

    /**
     * Request password reset
     */
    public function forgotPassword(Request $request, Response $response): Response
    {
        $data = $request->getParsedBody();
        $email = $data['email'] ?? '';

        if (empty($email)) {
            return $this->json($response, ['success' => false, 'error' => 'E-Mail erforderlich'], 400);
        }

        $user = $this->userModel->findByEmail($email);

        // Always return success to prevent email enumeration
        if ($user) {
            $token = $this->userModel->createPasswordResetToken($user['id']);
            $resetUrl = $this->config['app']['url'] . '/reset-password?token=' . $token;
            $emailHtml = $this->emailService->generatePasswordResetEmail($resetUrl);
            $this->emailService->sendAndLog($email, 'Passwort zurücksetzen - Super Family', $emailHtml, 'password_reset', $user['id']);
        }

        return $this->json($response, [
            'success' => true,
            'message' => 'Falls ein Account existiert, wurde eine E-Mail gesendet',
        ]);
    }

    /**
     * Reset password
     */
    public function resetPassword(Request $request, Response $response): Response
    {
        $data = $request->getParsedBody();
        $token = $data['token'] ?? '';
        $password = $data['password'] ?? '';

        if (empty($token) || empty($password)) {
            return $this->json($response, ['success' => false, 'error' => 'Token und Passwort erforderlich'], 400);
        }

        if (strlen($password) < 8) {
            return $this->json($response, ['success' => false, 'error' => 'Passwort muss mindestens 8 Zeichen haben'], 400);
        }

        $success = $this->userModel->resetPassword($token, $password);

        if (!$success) {
            return $this->json($response, ['success' => false, 'error' => 'Token ungültig oder abgelaufen'], 400);
        }

        return $this->json($response, ['success' => true, 'message' => 'Passwort wurde zurückgesetzt']);
    }

    /**
     * Change password (authenticated)
     */
    public function changePassword(Request $request, Response $response): Response
    {
        $userId = $request->getAttribute('user_id');
        $data = $request->getParsedBody();

        if (empty($data['current_password']) || empty($data['new_password'])) {
            return $this->json($response, ['success' => false, 'error' => 'Aktuelles und neues Passwort erforderlich'], 400);
        }

        $user = $this->userModel->find($userId);

        if (!$this->userModel->verifyPassword($user, $data['current_password'])) {
            return $this->json($response, ['success' => false, 'error' => 'Aktuelles Passwort ist falsch'], 400);
        }

        if (strlen($data['new_password']) < 8) {
            return $this->json($response, ['success' => false, 'error' => 'Neues Passwort muss mindestens 8 Zeichen haben'], 400);
        }

        $this->userModel->update($userId, [
            'password_hash' => password_hash($data['new_password'], PASSWORD_ARGON2ID),
        ]);

        return $this->json($response, ['success' => true, 'message' => 'Passwort geändert']);
    }

    /**
     * Resend verification email
     */
    public function resendVerification(Request $request, Response $response): Response
    {
        $data = $request->getParsedBody();
        $email = $data['email'] ?? '';

        if (empty($email)) {
            return $this->json($response, ['success' => false, 'error' => 'E-Mail erforderlich'], 400);
        }

        $user = $this->userModel->findByEmail($email);

        // Always return success to prevent email enumeration
        if ($user && empty($user['email_verified_at'])) {
            // Generate new verification token
            $newToken = bin2hex(random_bytes(32));
            $this->userModel->update($user['id'], ['verification_token' => $newToken]);

            $verificationUrl = $this->config['app']['url'] . '/verify?token=' . $newToken;
            $emailHtml = $this->emailService->generateVerificationEmail($verificationUrl);
            $this->emailService->sendAndLog($email, 'E-Mail bestätigen - Super Family', $emailHtml, 'verification', $user['id']);
        }

        return $this->json($response, [
            'success' => true,
            'message' => 'Falls ein unbestätigter Account existiert, wurde eine neue E-Mail gesendet',
        ]);
    }

    /**
     * Validate password strength
     */
    private function validatePasswordStrength(string $password): array
    {
        $errors = [];

        if (strlen($password) < 8) {
            $errors[] = 'Passwort muss mindestens 8 Zeichen haben';
        }
        if (strlen($password) > 128) {
            $errors[] = 'Passwort darf maximal 128 Zeichen haben';
        }
        if (!preg_match('/[a-z]/', $password)) {
            $errors[] = 'Passwort muss mindestens einen Kleinbuchstaben enthalten';
        }
        if (!preg_match('/[A-Z]/', $password)) {
            $errors[] = 'Passwort muss mindestens einen Großbuchstaben enthalten';
        }
        if (!preg_match('/[0-9]/', $password)) {
            $errors[] = 'Passwort muss mindestens eine Zahl enthalten';
        }

        return $errors;
    }

    /**
     * Get password strength score (for API)
     */
    public function checkPasswordStrength(Request $request, Response $response): Response
    {
        $data = $request->getParsedBody();
        $password = $data['password'] ?? '';

        $score = 0;
        $feedback = [];

        // Length checks
        if (strlen($password) >= 8) $score += 1;
        if (strlen($password) >= 12) $score += 1;
        if (strlen($password) >= 16) $score += 1;

        // Character variety
        if (preg_match('/[a-z]/', $password)) $score += 1;
        if (preg_match('/[A-Z]/', $password)) $score += 1;
        if (preg_match('/[0-9]/', $password)) $score += 1;
        if (preg_match('/[^a-zA-Z0-9]/', $password)) $score += 1;

        // Feedback
        if (strlen($password) < 8) $feedback[] = 'Mindestens 8 Zeichen';
        if (!preg_match('/[a-z]/', $password)) $feedback[] = 'Kleinbuchstaben hinzufügen';
        if (!preg_match('/[A-Z]/', $password)) $feedback[] = 'Großbuchstaben hinzufügen';
        if (!preg_match('/[0-9]/', $password)) $feedback[] = 'Zahlen hinzufügen';
        if (!preg_match('/[^a-zA-Z0-9]/', $password)) $feedback[] = 'Sonderzeichen hinzufügen (optional)';

        // Normalize score to 0-4
        $normalizedScore = min(4, (int) floor($score / 2));

        $labels = ['Sehr schwach', 'Schwach', 'Mittel', 'Stark', 'Sehr stark'];

        return $this->json($response, [
            'success' => true,
            'score' => $normalizedScore,
            'label' => $labels[$normalizedScore],
            'feedback' => $feedback,
            'valid' => empty($this->validatePasswordStrength($password)),
        ]);
    }

    private function json(Response $response, array $data, int $status = 200): Response
    {
        $response->getBody()->write(json_encode($data, JSON_UNESCAPED_UNICODE));
        return $response
            ->withStatus($status)
            ->withHeader('Content-Type', 'application/json');
    }
}
