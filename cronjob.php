<?php

declare(strict_types=1);

/**
 * Family Todos Email Cron Job
 *
 * Sends daily reminder emails to family members with their assigned todos.
 * Each member receives their own personalized email with open/in-progress todos.
 *
 * Crontab example (daily at 7:00 AM):
 * 0 7 * * * php /path/to/cronjob.php >> /var/log/todos.log 2>&1
 *
 * Web access (for testing):
 * https://your-domain.com/cronjob.php?key=todo-cron-2024
 *
 * DELETE or secure this file in production!
 */

// Allow both CLI and web access (with key)
$isCli = php_sapi_name() === 'cli';
$secretKey = 'todo-cron-2024';

if (!$isCli) {
    header('Content-Type: text/plain; charset=utf-8');

    if (($_GET['key'] ?? '') !== $secretKey) {
        http_response_code(403);
        die("Access denied. Use: ?key={$secretKey}");
    }
}

require __DIR__ . '/vendor/autoload.php';

use App\Services\EmailService;

// Load config
$config = require __DIR__ . '/config/config.php';
if (file_exists(__DIR__ . '/config/config.local.php')) {
    $localConfig = require __DIR__ . '/config/config.local.php';
    $config = array_replace_recursive($config, $localConfig);
}

date_default_timezone_set($config['app']['timezone'] ?? 'Europe/Berlin');

echo "=== Family Todos Email Reminder ===\n";
echo "Started at: " . date('Y-m-d H:i:s') . "\n\n";

// Database
try {
    $db = new PDO('sqlite:' . $config['database']['path']);
    $db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $db->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    die("Database connection failed: " . $e->getMessage() . "\n");
}

$emailService = new EmailService($db);
$appUrl = $config['app']['url'] ?? 'https://hapymeal.keller-digital.com';

// Get all family members who have:
// 1. A user account (with email)
// 2. Assigned todos that are open or in_progress
$sql = "
    SELECT DISTINCT
        p.id as profile_id,
        p.display_name,
        p.family_id,
        u.email,
        f.family_name
    FROM profiles p
    JOIN users u ON u.id = p.user_id
    JOIN families f ON f.id = p.family_id
    WHERE p.user_id IS NOT NULL
      AND u.email IS NOT NULL
      AND u.email != ''
      AND EXISTS (
          SELECT 1 FROM family_todo_assignees fta
          JOIN family_todos ft ON ft.id = fta.todo_id
          WHERE fta.profile_id = p.id
            AND ft.status IN ('open', 'in_progress')
      )
";

$stmt = $db->query($sql);
$members = $stmt->fetchAll();

echo "Found " . count($members) . " members with assigned todos\n\n";

$stats = [
    'emails_sent' => 0,
    'emails_failed' => 0,
    'total_todos' => 0,
];

foreach ($members as $member) {
    echo "Processing: {$member['display_name']} ({$member['email']})\n";

    // Get todos for this member
    $todoSql = "
        SELECT
            ft.id,
            ft.title,
            ft.description,
            ft.priority,
            ft.status,
            ft.deadline,
            ft.created_at
        FROM family_todos ft
        JOIN family_todo_assignees fta ON fta.todo_id = ft.id
        WHERE fta.profile_id = :profile_id
          AND ft.status IN ('open', 'in_progress')
        ORDER BY
            CASE WHEN ft.deadline IS NOT NULL AND ft.deadline < DATE('now') THEN 0 ELSE 1 END,
            CASE ft.priority
                WHEN 'high' THEN 1
                WHEN 'medium' THEN 2
                WHEN 'low' THEN 3
            END,
            ft.deadline ASC NULLS LAST
    ";

    $todoStmt = $db->prepare($todoSql);
    $todoStmt->execute(['profile_id' => $member['profile_id']]);
    $todos = $todoStmt->fetchAll();

    if (empty($todos)) {
        echo "  - No open todos, skipping\n";
        continue;
    }

    $stats['total_todos'] += count($todos);
    echo "  - Found " . count($todos) . " open todos\n";

    // Generate email
    $subject = "Deine Aufgaben - " . count($todos) . " offen";
    $emailHtml = generateTodoEmail($member, $todos, $appUrl);

    // Send email
    try {
        $sent = $emailService->sendAndLog(
            $member['email'],
            $subject,
            $emailHtml,
            'todo_reminder',
            $member['profile_id']
        );

        if ($sent) {
            $stats['emails_sent']++;
            echo "  - Email sent successfully\n";
        } else {
            $stats['emails_failed']++;
            echo "  - Email sending failed\n";
        }
    } catch (Exception $e) {
        $stats['emails_failed']++;
        echo "  - ERROR: " . $e->getMessage() . "\n";
    }

    echo "\n";
}

// Summary
echo "=== Summary ===\n";
echo "Emails sent: {$stats['emails_sent']}\n";
echo "Emails failed: {$stats['emails_failed']}\n";
echo "Total todos processed: {$stats['total_todos']}\n";
echo "Finished at: " . date('Y-m-d H:i:s') . "\n";

/**
 * Generate HTML email for todo reminder
 */
function generateTodoEmail(array $member, array $todos, string $appUrl): string
{
    $todayDate = date('d.m.Y');

    // Count by priority
    $highPriority = array_filter($todos, fn($t) => $t['priority'] === 'high');
    $overdue = array_filter($todos, fn($t) => $t['deadline'] && $t['deadline'] < date('Y-m-d'));

    // Build todos list HTML
    $todosHtml = '';
    foreach ($todos as $todo) {
        $isOverdue = $todo['deadline'] && $todo['deadline'] < date('Y-m-d');
        $priorityColors = [
            'high' => '#ef4444',
            'medium' => '#f59e0b',
            'low' => '#10b981',
        ];
        $priorityLabels = [
            'high' => 'Hoch',
            'medium' => 'Mittel',
            'low' => 'Niedrig',
        ];
        $statusLabels = [
            'open' => 'Offen',
            'in_progress' => 'In Bearbeitung',
        ];

        $priorityColor = $priorityColors[$todo['priority']] ?? '#6b7280';
        $priorityLabel = $priorityLabels[$todo['priority']] ?? $todo['priority'];
        $statusLabel = $statusLabels[$todo['status']] ?? $todo['status'];

        $deadlineHtml = '';
        if ($todo['deadline']) {
            $deadlineFormatted = date('d.m.Y', strtotime($todo['deadline']));
            $deadlineColor = $isOverdue ? '#ef4444' : '#6b7280';
            $deadlinePrefix = $isOverdue ? 'Überfällig: ' : 'Fällig: ';
            $deadlineHtml = "<span style='color: {$deadlineColor}; font-size: 12px;'>{$deadlinePrefix}{$deadlineFormatted}</span>";
        }

        $descriptionHtml = '';
        if ($todo['description']) {
            $descriptionHtml = "<p style='margin: 8px 0 0 0; color: #6b7280; font-size: 13px;'>" .
                               htmlspecialchars(mb_substr($todo['description'], 0, 100)) .
                               (mb_strlen($todo['description']) > 100 ? '...' : '') . "</p>";
        }

        $todosHtml .= "
            <div style='background: #f9fafb; border-radius: 8px; padding: 16px; margin-bottom: 12px; border-left: 4px solid {$priorityColor};'>
                <div style='display: flex; justify-content: space-between; align-items: flex-start;'>
                    <div style='flex: 1;'>
                        <h3 style='margin: 0 0 4px 0; color: #1f2937; font-size: 15px;'>" . htmlspecialchars($todo['title']) . "</h3>
                        <div style='font-size: 12px;'>
                            <span style='background: {$priorityColor}20; color: {$priorityColor}; padding: 2px 8px; border-radius: 4px; margin-right: 8px;'>{$priorityLabel}</span>
                            <span style='color: #6b7280;'>{$statusLabel}</span>
                        </div>
                        {$descriptionHtml}
                    </div>
                    <div style='text-align: right; margin-left: 12px;'>
                        {$deadlineHtml}
                    </div>
                </div>
            </div>
        ";
    }

    // Urgent notice if there are high priority or overdue items
    $urgentNotice = '';
    if (count($overdue) > 0 || count($highPriority) > 0) {
        $notices = [];
        if (count($overdue) > 0) {
            $notices[] = count($overdue) . " überfällig";
        }
        if (count($highPriority) > 0) {
            $notices[] = count($highPriority) . " mit hoher Priorität";
        }
        $urgentNotice = "
            <div style='background: #fef2f2; border: 1px solid #fecaca; border-radius: 8px; padding: 12px 16px; margin-bottom: 24px;'>
                <p style='margin: 0; color: #dc2626; font-size: 14px;'>
                    <strong>Achtung:</strong> " . implode(', ', $notices) . "
                </p>
            </div>
        ";
    }

    $html = "
<!DOCTYPE html>
<html>
<head>
    <meta charset='utf-8'>
    <meta name='viewport' content='width=device-width, initial-scale=1'>
    <title>Deine Aufgaben</title>
</head>
<body style='margin: 0; padding: 0; background-color: #f3f4f6; font-family: -apple-system, BlinkMacSystemFont, \"Segoe UI\", Roboto, Helvetica, Arial, sans-serif;'>
    <div style='max-width: 600px; margin: 0 auto; padding: 40px 20px;'>
        <div style='background: white; border-radius: 12px; padding: 32px; box-shadow: 0 1px 3px rgba(0,0,0,0.1);'>

            <!-- Header -->
            <div style='text-align: center; margin-bottom: 24px;'>
                <div style='font-size: 48px; margin-bottom: 8px;'>📋</div>
                <h1 style='color: #2563eb; margin: 0 0 8px 0; font-size: 24px;'>Deine Aufgaben</h1>
                <p style='color: #6b7280; margin: 0;'>{$todayDate}</p>
            </div>

            <!-- Greeting -->
            <p style='color: #374151; margin-bottom: 24px;'>
                Hallo <strong>" . htmlspecialchars($member['display_name']) . "</strong>,<br>
                hier ist deine Übersicht der offenen Aufgaben für <strong>" . htmlspecialchars($member['family_name']) . "</strong>:
            </p>

            {$urgentNotice}

            <!-- Stats -->
            <div style='background: linear-gradient(135deg, #667eea 0%, #764ba2 100%); border-radius: 8px; padding: 16px; margin-bottom: 24px; color: white;'>
                <div style='display: flex; justify-content: space-around; text-align: center;'>
                    <div>
                        <div style='font-size: 28px; font-weight: bold;'>" . count($todos) . "</div>
                        <div style='font-size: 12px; opacity: 0.9;'>Offen</div>
                    </div>
                    <div>
                        <div style='font-size: 28px; font-weight: bold;'>" . count($highPriority) . "</div>
                        <div style='font-size: 12px; opacity: 0.9;'>Hoch</div>
                    </div>
                    <div>
                        <div style='font-size: 28px; font-weight: bold;'>" . count($overdue) . "</div>
                        <div style='font-size: 12px; opacity: 0.9;'>Überfällig</div>
                    </div>
                </div>
            </div>

            <!-- Todos List -->
            <h2 style='color: #374151; font-size: 16px; margin: 0 0 16px 0;'>Deine Aufgaben:</h2>
            {$todosHtml}

            <!-- CTA Button -->
            <div style='text-align: center; margin-top: 32px;'>
                <a href='{$appUrl}'
                   style='background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
                          color: white;
                          padding: 14px 32px;
                          text-decoration: none;
                          border-radius: 8px;
                          display: inline-block;
                          font-weight: 600;
                          box-shadow: 0 4px 14px rgba(102, 126, 234, 0.4);'>
                    Zur App
                </a>
            </div>

            <!-- Footer -->
            <div style='margin-top: 40px; padding-top: 20px; border-top: 1px solid #e5e7eb; text-align: center; color: #9ca3af;'>
                <p style='font-size: 12px; margin: 0;'>
                    Diese E-Mail wurde automatisch generiert.<br>
                    Du erhältst sie, weil du offene Aufgaben in Super Family hast.
                </p>
            </div>

        </div>
    </div>
</body>
</html>
";

    return $html;
}
