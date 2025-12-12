<?php

declare(strict_types=1);

namespace App\Services;

use PDO;
use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\SMTP;
use PHPMailer\PHPMailer\Exception;

/**
 * Email Service using PHPMailer with SMTP
 */
class EmailService
{
    private PDO $db;
    private array $config;

    public function __construct(PDO $db)
    {
        $this->db = $db;
        $this->config = require __DIR__ . '/../../config/config.php';

        // Load local config if exists
        if (file_exists(__DIR__ . '/../../config/config.local.php')) {
            $localConfig = require __DIR__ . '/../../config/config.local.php';
            $this->config = array_replace_recursive($this->config, $localConfig);
        }
    }

    /**
     * Send email immediately via SMTP
     */
    public function send(string $to, string $subject, string $htmlBody): bool
    {
        $mailConfig = $this->config['mail'];

        $mail = new PHPMailer(true);

        try {
            // SMTP settings
            $mail->isSMTP();
            $mail->Host       = $mailConfig['host'];
            $mail->SMTPAuth   = true;
            $mail->Username   = $mailConfig['username'];
            $mail->Password   = $mailConfig['password'];
            $mail->SMTPSecure = $mailConfig['encryption'] === 'tls' ? PHPMailer::ENCRYPTION_STARTTLS : PHPMailer::ENCRYPTION_SMTPS;
            $mail->Port       = $mailConfig['port'];
            $mail->CharSet    = 'UTF-8';

            // Recipients
            $mail->setFrom($mailConfig['from_email'], $mailConfig['from_name']);
            $mail->addAddress($to);

            // Content
            $mail->isHTML(true);
            $mail->Subject = $subject;
            $mail->Body    = $htmlBody;
            $mail->AltBody = strip_tags($htmlBody);

            $mail->send();
            return true;
        } catch (Exception $e) {
            error_log("Email failed: " . $mail->ErrorInfo);
            return false;
        }
    }

    /**
     * Send email and log to queue (for tracking)
     */
    public function sendAndLog(string $to, string $subject, string $htmlBody, string $type = 'general', ?int $relatedId = null): bool
    {
        // Try to send immediately
        $sent = $this->send($to, $subject, $htmlBody);

        // Log to queue for tracking
        $stmt = $this->db->prepare("
            INSERT INTO email_queue (to_email, subject, body_html, body_text, email_type, related_id, status, sent_at)
            VALUES (:to, :subject, :html, :text, :type, :related_id, :status, :sent_at)
        ");
        $stmt->execute([
            'to' => $to,
            'subject' => $subject,
            'html' => $htmlBody,
            'text' => strip_tags($htmlBody),
            'type' => $type,
            'related_id' => $relatedId,
            'status' => $sent ? 'sent' : 'failed',
            'sent_at' => $sent ? date('Y-m-d H:i:s') : null,
        ]);

        return $sent;
    }

    /**
     * Queue an email for later sending (kept for batch emails like weekly meal plans)
     */
    public function queue(string $to, string $subject, string $htmlBody, string $type = 'general', ?int $relatedId = null): int
    {
        $stmt = $this->db->prepare("
            INSERT INTO email_queue (to_email, subject, body_html, body_text, email_type, related_id)
            VALUES (:to, :subject, :html, :text, :type, :related_id)
        ");
        $stmt->execute([
            'to' => $to,
            'subject' => $subject,
            'html' => $htmlBody,
            'text' => strip_tags($htmlBody),
            'type' => $type,
            'related_id' => $relatedId,
        ]);
        return (int) $this->db->lastInsertId();
    }

    /**
     * Process email queue (called by cron)
     */
    public function processQueue(int $limit = 50): array
    {
        $stmt = $this->db->prepare("
            SELECT * FROM email_queue
            WHERE status = 'pending'
              AND scheduled_for <= CURRENT_TIMESTAMP
              AND attempts < max_attempts
            ORDER BY scheduled_for ASC
            LIMIT :limit
        ");
        $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
        $stmt->execute();
        $emails = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $results = ['sent' => 0, 'failed' => 0];

        foreach ($emails as $email) {
            // Mark as sending
            $this->updateEmailStatus($email['id'], 'sending');

            try {
                $sent = $this->send($email['to_email'], $email['subject'], $email['body_html']);

                if ($sent) {
                    $this->updateEmailStatus($email['id'], 'sent');
                    $results['sent']++;
                } else {
                    throw new \Exception('Mail sending failed');
                }
            } catch (\Exception $e) {
                $attempts = $email['attempts'] + 1;
                $status = $attempts >= $email['max_attempts'] ? 'failed' : 'pending';
                $this->updateEmailStatus($email['id'], $status, $e->getMessage(), $attempts);
                $results['failed']++;
            }
        }

        return $results;
    }

    /**
     * Update email status
     */
    private function updateEmailStatus(int $id, string $status, ?string $error = null, ?int $attempts = null): void
    {
        $sql = "UPDATE email_queue SET status = :status";
        $params = ['id' => $id, 'status' => $status];

        if ($status === 'sent') {
            $sql .= ", sent_at = CURRENT_TIMESTAMP";
        }
        if ($error !== null) {
            $sql .= ", last_error = :error";
            $params['error'] = $error;
        }
        if ($attempts !== null) {
            $sql .= ", attempts = :attempts";
            $params['attempts'] = $attempts;
        }

        $sql .= " WHERE id = :id";
        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
    }

    /**
     * Generate meal plan email content
     */
    public function generateMealPlanEmail(array $mealPlan, array $family): string
    {
        $weekStart = date('d.m.Y', strtotime($mealPlan['week_start']));
        $weekEnd = date('d.m.Y', strtotime($mealPlan['week_end']));

        $html = $this->getEmailTemplate('meal_plan_header', [
            'family_name' => $family['family_name'],
            'week_start' => $weekStart,
            'week_end' => $weekEnd,
        ]);

        // Build days
        foreach ($mealPlan['days'] ?? [] as $day) {
            $html .= "<h3 style='margin-top: 24px; color: #333;'>{$day['day_name']}, " . date('d.m.', strtotime($day['date'])) . "</h3>";
            $html .= "<table style='width: 100%; border-collapse: collapse;'>";

            foreach (['breakfast' => 'Frühstück', 'lunch' => 'Mittagessen', 'dinner' => 'Abendessen'] as $type => $label) {
                if (isset($day['meals'][$type])) {
                    foreach ($day['meals'][$type] as $meal) {
                        $html .= "<tr style='border-bottom: 1px solid #eee;'>";
                        $html .= "<td style='padding: 12px 0; width: 100px; color: #666;'><strong>{$label}</strong></td>";
                        $html .= "<td style='padding: 12px 0;'>{$meal['recipe_name']}</td>";
                        $html .= "<td style='padding: 12px 0; color: #888; text-align: right;'>{$meal['calories_per_serving']} kcal</td>";
                        $html .= "</tr>";
                    }
                }
            }

            $html .= "</table>";
        }

        // Add portions info
        $html .= $this->getEmailTemplate('meal_plan_portions', [
            'profiles' => $family['profiles'] ?? [],
        ]);

        // Footer
        $html .= $this->getEmailTemplate('email_footer', [
            'app_url' => $this->config['app']['url'],
        ]);

        return $this->wrapInEmailLayout($html, 'Wochenplan ' . $weekStart . ' - ' . $weekEnd);
    }

    /**
     * Generate welcome email
     */
    public function generateWelcomeEmail(string $userName, string $verificationUrl): string
    {
        $content = $this->getEmailTemplate('welcome', [
            'user_name' => $userName,
            'verification_url' => $verificationUrl,
            'app_name' => $this->config['app']['name'],
        ]);

        return $this->wrapInEmailLayout($content, 'Willkommen bei ' . $this->config['app']['name']);
    }

    /**
     * Generate password reset email
     */
    public function generatePasswordResetEmail(string $resetUrl): string
    {
        $content = $this->getEmailTemplate('password_reset', [
            'reset_url' => $resetUrl,
            'app_name' => $this->config['app']['name'],
        ]);

        return $this->wrapInEmailLayout($content, 'Passwort zurücksetzen');
    }

    /**
     * Generate verification email (for resending)
     */
    public function generateVerificationEmail(string $verificationUrl): string
    {
        $content = $this->getEmailTemplate('verification', [
            'verification_url' => $verificationUrl,
            'app_name' => $this->config['app']['name'],
        ]);

        return $this->wrapInEmailLayout($content, 'E-Mail bestätigen');
    }

    /**
     * Get email template content
     */
    private function getEmailTemplate(string $name, array $vars = []): string
    {
        $templatePath = __DIR__ . '/../../templates/emails/' . $name . '.html';

        if (!file_exists($templatePath)) {
            // Return simple inline template
            return $this->getInlineTemplate($name, $vars);
        }

        $content = file_get_contents($templatePath);

        // Replace variables
        foreach ($vars as $key => $value) {
            if (is_array($value)) {
                continue;
            }
            $content = str_replace('{{' . $key . '}}', htmlspecialchars((string) $value), $content);
        }

        return $content;
    }

    /**
     * Inline templates for when files don't exist
     */
    private function getInlineTemplate(string $name, array $vars): string
    {
        switch ($name) {
            case 'meal_plan_header':
                return "
                    <h1 style='color: #2563eb; margin-bottom: 8px;'>Dein Wochenplan</h1>
                    <p style='color: #666; margin-bottom: 24px;'>
                        Hallo {$vars['family_name']}! Hier ist euer Essensplan für die Woche vom
                        {$vars['week_start']} bis {$vars['week_end']}.
                    </p>
                ";

            case 'meal_plan_portions':
                $html = "<div style='margin-top: 32px; padding: 16px; background: #f3f4f6; border-radius: 8px;'>";
                $html .= "<h3 style='margin: 0 0 12px 0; color: #333;'>Portionen pro Person</h3>";
                foreach ($vars['profiles'] ?? [] as $profile) {
                    $html .= "<p style='margin: 4px 0; color: #666;'>";
                    $html .= "<strong>{$profile['display_name']}</strong>: {$profile['target_calories']} kcal/Tag";
                    $html .= "</p>";
                }
                $html .= "</div>";
                return $html;

            case 'email_footer':
                return "
                    <div style='margin-top: 40px; padding-top: 20px; border-top: 1px solid #eee; text-align: center; color: #888;'>
                        <p>
                            <a href='{$vars['app_url']}' style='color: #2563eb; text-decoration: none;'>
                                Zum Dashboard
                            </a>
                        </p>
                        <p style='font-size: 12px; margin-top: 16px;'>
                            Diese E-Mail wurde automatisch generiert. Bitte antworte nicht darauf.
                        </p>
                    </div>
                ";

            case 'welcome':
                return "
                    <h1 style='color: #2563eb;'>Willkommen, {$vars['user_name']}!</h1>
                    <p>Vielen Dank für deine Registrierung bei {$vars['app_name']}.</p>
                    <p>Bitte bestätige deine E-Mail-Adresse:</p>
                    <p style='margin: 24px 0;'>
                        <a href='{$vars['verification_url']}'
                           style='background: #2563eb; color: white; padding: 12px 24px;
                                  text-decoration: none; border-radius: 6px; display: inline-block;'>
                            E-Mail bestätigen
                        </a>
                    </p>
                ";

            case 'password_reset':
                return "
                    <h1 style='color: #2563eb;'>Passwort zurücksetzen</h1>
                    <p>Du hast eine Anfrage zum Zurücksetzen deines Passworts gestellt.</p>
                    <p style='margin: 24px 0;'>
                        <a href='{$vars['reset_url']}'
                           style='background: #2563eb; color: white; padding: 12px 24px;
                                  text-decoration: none; border-radius: 6px; display: inline-block;'>
                            Passwort zurücksetzen
                        </a>
                    </p>
                    <p style='color: #888;'>
                        Dieser Link ist 1 Stunde gültig. Falls du diese Anfrage nicht gestellt hast,
                        ignoriere diese E-Mail.
                    </p>
                ";

            case 'verification':
                return "
                    <h1 style='color: #2563eb;'>E-Mail bestätigen</h1>
                    <p>Bitte bestätige deine E-Mail-Adresse für {$vars['app_name']}:</p>
                    <p style='margin: 24px 0;'>
                        <a href='{$vars['verification_url']}'
                           style='background: #2563eb; color: white; padding: 12px 24px;
                                  text-decoration: none; border-radius: 6px; display: inline-block;'>
                            E-Mail bestätigen
                        </a>
                    </p>
                    <p style='color: #888;'>
                        Falls du diese Registrierung nicht durchgeführt hast, ignoriere diese E-Mail.
                    </p>
                ";

            default:
                return '';
        }
    }

    /**
     * Wrap content in base email layout
     */
    private function wrapInEmailLayout(string $content, string $title): string
    {
        return "
<!DOCTYPE html>
<html>
<head>
    <meta charset='utf-8'>
    <meta name='viewport' content='width=device-width, initial-scale=1'>
    <title>{$title}</title>
</head>
<body style='margin: 0; padding: 0; background-color: #f3f4f6; font-family: -apple-system, BlinkMacSystemFont, \"Segoe UI\", Roboto, Helvetica, Arial, sans-serif;'>
    <div style='max-width: 600px; margin: 0 auto; padding: 40px 20px;'>
        <div style='background: white; border-radius: 12px; padding: 32px; box-shadow: 0 1px 3px rgba(0,0,0,0.1);'>
            {$content}
        </div>
    </div>
</body>
</html>
";
    }
}
