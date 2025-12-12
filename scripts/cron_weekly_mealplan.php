<?php

declare(strict_types=1);

/**
 * Weekly Meal Plan Cron Job
 *
 * This script should be run weekly (e.g., Sunday evening) to:
 * 1. Generate meal plans for all active families
 * 2. Send meal plan emails
 *
 * Crontab example:
 * 0 18 * * 0 php /path/to/scripts/cron_weekly_mealplan.php >> /var/log/mealplan.log 2>&1
 */

require __DIR__ . '/../vendor/autoload.php';

use App\Services\MealPlanGenerator;
use App\Services\EmailService;
use App\Models\MealPlan;
use App\Models\Family;

// Load config
$config = require __DIR__ . '/../config/config.php';
if (file_exists(__DIR__ . '/../config/config.local.php')) {
    $localConfig = require __DIR__ . '/../config/config.local.php';
    $config = array_replace_recursive($config, $localConfig);
}

date_default_timezone_set($config['app']['timezone'] ?? 'Europe/Berlin');

echo "=== Weekly Meal Plan Generator ===\n";
echo "Started at: " . date('Y-m-d H:i:s') . "\n\n";

// Database
$db = new PDO('sqlite:' . $config['database']['path']);
$db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$db->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);

$generator = new MealPlanGenerator($db);
$emailService = new EmailService($db);
$mealPlanModel = new MealPlan($db);
$familyModel = new Family($db);

// Get next week's Monday
$nextMonday = date('Y-m-d', strtotime('next monday'));

// Get all families with active subscriptions
$stmt = $db->query("
    SELECT f.*, u.email as admin_email
    FROM families f
    JOIN users u ON u.family_id = f.id AND u.role = 'admin'
    WHERE f.subscription_status IN ('active', 'trial')
      AND (f.trial_ends_at IS NULL OR f.trial_ends_at > datetime('now'))
");
$families = $stmt->fetchAll();

echo "Found " . count($families) . " active families\n\n";

$stats = [
    'generated' => 0,
    'emailed' => 0,
    'errors' => 0,
];

foreach ($families as $family) {
    echo "Processing family: {$family['family_name']} (ID: {$family['id']})\n";

    try {
        // Check if plan already exists for next week
        $existingPlan = $mealPlanModel->findBy([
            'family_id' => $family['id'],
            'week_start' => $nextMonday,
        ]);

        if ($existingPlan && $existingPlan['status'] === 'active') {
            echo "  - Plan already exists and is active, skipping generation\n";
        } else {
            // Generate meal plan
            echo "  - Generating meal plan for week starting {$nextMonday}...\n";

            try {
                $plan = $generator->generateWeekPlan($family['id'], ['week_start' => $nextMonday]);
                $mealPlanModel->activate($plan['id']);
                $stats['generated']++;
                echo "  - Plan generated successfully (ID: {$plan['id']})\n";
            } catch (\Exception $e) {
                echo "  - AI generation failed, using fallback: " . $e->getMessage() . "\n";
                $plan = $generator->generateFallbackPlan($family['id'], $nextMonday);
                $mealPlanModel->activate($plan['id']);
                $stats['generated']++;
            }

            $existingPlan = $plan;
        }

        // Send email if not already sent
        if ($existingPlan && empty($existingPlan['email_sent_at'])) {
            echo "  - Sending email to {$family['admin_email']}...\n";

            $fullPlan = $mealPlanModel->getFullPlan($existingPlan['id']);
            $familyData = $familyModel->getWithProfiles($family['id']);

            $emailHtml = $emailService->generateMealPlanEmail($fullPlan, $familyData);
            $subject = 'Dein Wochenplan ' . date('d.m.', strtotime($nextMonday)) . ' - ' .
                       date('d.m.Y', strtotime($nextMonday . ' +6 days'));

            // Queue email
            $emailService->queue($family['admin_email'], $subject, $emailHtml, 'meal_plan', $existingPlan['id']);

            $mealPlanModel->markEmailSent($existingPlan['id'], 'pending');
            $stats['emailed']++;
            echo "  - Email queued\n";
        }

    } catch (\Exception $e) {
        $stats['errors']++;
        echo "  - ERROR: " . $e->getMessage() . "\n";

        // Log error
        $stmt = $db->prepare("
            INSERT INTO system_logs (level, category, message, family_id, context)
            VALUES ('error', 'meal_plan', :message, :family_id, :context)
        ");
        $stmt->execute([
            'message' => 'Meal plan generation failed',
            'family_id' => $family['id'],
            'context' => json_encode(['error' => $e->getMessage()]),
        ]);
    }

    echo "\n";
}

// Process email queue
echo "Processing email queue...\n";
$emailResult = $emailService->processQueue(100);
echo "  - Sent: {$emailResult['sent']}, Failed: {$emailResult['failed']}\n\n";

// Summary
echo "=== Summary ===\n";
echo "Plans generated: {$stats['generated']}\n";
echo "Emails queued: {$stats['emailed']}\n";
echo "Errors: {$stats['errors']}\n";
echo "Finished at: " . date('Y-m-d H:i:s') . "\n";
