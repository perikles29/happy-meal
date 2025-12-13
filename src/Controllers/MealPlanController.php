<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Models\MealPlan;
use App\Models\Family;
use App\Services\MealPlanGenerator;
use App\Services\ShoppingListGenerator;
use App\Services\RecipeImporter;
use App\Services\EmailService;
use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;
use PDO;

class MealPlanController
{
    private PDO $db;
    private MealPlan $mealPlanModel;
    private Family $familyModel;
    private MealPlanGenerator $generator;
    private ShoppingListGenerator $shoppingGenerator;
    private RecipeImporter $recipeImporter;
    private EmailService $emailService;
    private array $config;

    public function __construct(PDO $db, array $config)
    {
        $this->db = $db;
        $this->config = $config;
        $this->mealPlanModel = new MealPlan($db);
        $this->familyModel = new Family($db);
        $this->generator = new MealPlanGenerator($db, $config);
        $this->shoppingGenerator = new ShoppingListGenerator($db);
        $this->recipeImporter = new RecipeImporter($db);
        $this->emailService = new EmailService($db, $config);
    }

    /**
     * Generate new meal plan for current week
     */
    public function generate(Request $request, Response $response): Response
    {
        $familyId = $request->getAttribute('family_id');
        $data = $request->getParsedBody();

        // Check subscription
        if (!$this->familyModel->hasActiveSubscription($familyId)) {
            return $this->json($response, [
                'success' => false,
                'error' => 'Aktives Abonnement erforderlich',
            ], 403);
        }

        // Check monthly limit
        $limits = $this->familyModel->getSubscriptionLimits($familyId);
        $monthlyLimit = $limits['meal_plans_per_month'] ?? 1;

        if ($monthlyLimit > 0) {
            $thisMonth = date('Y-m-01');
            $stmt = $this->db->prepare("
                SELECT COUNT(*) FROM meal_plans
                WHERE family_id = :family_id AND created_at >= :month_start
            ");
            $stmt->execute(['family_id' => $familyId, 'month_start' => $thisMonth]);
            $count = (int) $stmt->fetchColumn();

            if ($count >= $monthlyLimit) {
                return $this->json($response, [
                    'success' => false,
                    'error' => "Monatliches Limit erreicht ({$monthlyLimit} Pläne)",
                ], 403);
            }
        }

        try {
            $mode = $data['mode'] ?? 'day'; // 'day' or 'week'
            $date = $data['date'] ?? date('Y-m-d');
            $saveToDb = ($data['save'] ?? true) !== false;

            if ($mode === 'week') {
                // Generate full week using batch processing (7 individual API calls)
                $weekStart = $data['week_start'] ?? date('Y-m-d', strtotime('monday this week'));
                $result = $this->generator->generateWeekPlanBatch($familyId, $weekStart, $saveToDb);

                // Auto-import recipes to structured database
                if ($saveToDb && !empty($result['meal_plan_id'])) {
                    $importStats = $this->recipeImporter->importWeekPlan($result['meal_plan_id']);
                    $result['import_stats'] = $importStats;
                }

                return $this->json($response, [
                    'success' => true,
                    'meal_plan_id' => $result['meal_plan_id'],
                    'week_start' => $result['week_start'],
                    'week_end' => $result['week_end'],
                    'days_generated' => $result['days_generated'],
                    'days_failed' => $result['days_failed'],
                    'total_cost' => $result['total_cost'],
                    'days' => $result['days'],
                    'errors' => $result['errors'],
                    'import_stats' => $result['import_stats'] ?? null,
                ], 201);
            } else {
                // Generate single day
                $plan = $this->generator->generateDayPlan($familyId, $date);

                // Optionally save to DB
                if ($saveToDb) {
                    $this->generator->saveDayPlan($familyId, $date, $plan);
                }

                return $this->json($response, [
                    'success' => true,
                    'meal_plan' => $plan,
                ], 201);
            }
        } catch (\Exception $e) {
            return $this->json($response, [
                'success' => false,
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Get generated day plans for a specific date range
     */
    public function getDayPlans(Request $request, Response $response): Response
    {
        $familyId = $request->getAttribute('family_id');
        $params = $request->getQueryParams();

        $weekStart = $params['week_start'] ?? date('Y-m-d', strtotime('monday this week'));

        $days = $this->generator->getWeekDayPlans($familyId, $weekStart);

        return $this->json($response, [
            'success' => true,
            'week_start' => $weekStart,
            'days' => $days,
        ]);
    }

    /**
     * Get a single day plan
     */
    public function getDayPlan(Request $request, Response $response, array $args): Response
    {
        $familyId = $request->getAttribute('family_id');
        $date = $args['date'] ?? date('Y-m-d');

        $plan = $this->generator->getSavedDayPlan($familyId, $date);

        if (!$plan) {
            return $this->json($response, [
                'success' => false,
                'error' => 'Kein Plan für dieses Datum gefunden',
            ], 404);
        }

        return $this->json($response, [
            'success' => true,
            'day_plan' => $plan,
        ]);
    }

    /**
     * Get cached recipes for meal type
     */
    public function getCachedRecipes(Request $request, Response $response): Response
    {
        $familyId = $request->getAttribute('family_id');
        $params = $request->getQueryParams();

        $mealType = $params['meal_type'] ?? 'lunch';
        $limit = (int) ($params['limit'] ?? 5);

        $recipes = $this->generator->getCachedRecipes($familyId, $mealType, $limit);

        return $this->json($response, [
            'success' => true,
            'recipes' => $recipes,
        ]);
    }

    /**
     * Get current week's meal plan
     */
    public function current(Request $request, Response $response): Response
    {
        $familyId = $request->getAttribute('family_id');

        $weekStart = date('Y-m-d', strtotime('monday this week'));
        $plan = $this->mealPlanModel->findBy([
            'family_id' => $familyId,
            'week_start' => $weekStart,
        ]);

        if (!$plan) {
            return $this->json($response, [
                'success' => true,
                'meal_plan' => null,
                'message' => 'Kein Plan für diese Woche',
            ]);
        }

        $fullPlan = $this->mealPlanModel->getFullPlan($plan['id']);

        return $this->json($response, [
            'success' => true,
            'meal_plan' => $fullPlan,
        ]);
    }

    /**
     * Get meal plan by ID
     */
    public function show(Request $request, Response $response, array $args): Response
    {
        $familyId = $request->getAttribute('family_id');
        $planId = (int) $args['id'];

        $plan = $this->mealPlanModel->find($planId);

        if (!$plan || $plan['family_id'] !== $familyId) {
            return $this->json($response, ['success' => false, 'error' => 'Plan nicht gefunden'], 404);
        }

        $fullPlan = $this->mealPlanModel->getFullPlan($planId);

        return $this->json($response, [
            'success' => true,
            'meal_plan' => $fullPlan,
        ]);
    }

    /**
     * Get meal plan history
     */
    public function history(Request $request, Response $response): Response
    {
        $familyId = $request->getAttribute('family_id');
        $limit = (int) ($request->getQueryParams()['limit'] ?? 12);

        $plans = $this->mealPlanModel->getFamilyHistory($familyId, $limit);

        return $this->json($response, [
            'success' => true,
            'meal_plans' => $plans,
        ]);
    }

    /**
     * Activate a meal plan
     */
    public function activate(Request $request, Response $response, array $args): Response
    {
        $familyId = $request->getAttribute('family_id');
        $planId = (int) $args['id'];

        $plan = $this->mealPlanModel->find($planId);

        if (!$plan || $plan['family_id'] !== $familyId) {
            return $this->json($response, ['success' => false, 'error' => 'Plan nicht gefunden'], 404);
        }

        $this->mealPlanModel->activate($planId);

        return $this->json($response, ['success' => true, 'message' => 'Plan aktiviert']);
    }

    /**
     * Mark meal as cooked
     */
    public function markCooked(Request $request, Response $response, array $args): Response
    {
        $familyId = $request->getAttribute('family_id');
        $itemId = (int) $args['item_id'];

        // Verify ownership
        $stmt = $this->db->prepare("
            SELECT mpi.* FROM meal_plan_items mpi
            JOIN meal_plans mp ON mp.id = mpi.meal_plan_id
            WHERE mpi.id = :item_id AND mp.family_id = :family_id
        ");
        $stmt->execute(['item_id' => $itemId, 'family_id' => $familyId]);
        $item = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$item) {
            return $this->json($response, ['success' => false, 'error' => 'Item nicht gefunden'], 404);
        }

        $this->mealPlanModel->markAsCooked($itemId);

        // Deduct from inventory
        $this->shoppingGenerator->deductFromInventory($itemId);

        return $this->json($response, ['success' => true, 'message' => 'Als gekocht markiert']);
    }

    /**
     * Generate shopping list from meal plan
     */
    public function generateShoppingList(Request $request, Response $response, array $args): Response
    {
        $familyId = $request->getAttribute('family_id');
        $planId = (int) $args['id'];

        $plan = $this->mealPlanModel->find($planId);

        if (!$plan || $plan['family_id'] !== $familyId) {
            return $this->json($response, ['success' => false, 'error' => 'Plan nicht gefunden'], 404);
        }

        try {
            $shoppingList = $this->shoppingGenerator->generateFromMealPlan($planId);

            return $this->json($response, [
                'success' => true,
                'shopping_list' => $shoppingList,
            ]);
        } catch (\Exception $e) {
            return $this->json($response, [
                'success' => false,
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Send meal plan via email
     */
    public function sendEmail(Request $request, Response $response, array $args): Response
    {
        $familyId = $request->getAttribute('family_id');
        $planId = (int) $args['id'];

        $plan = $this->mealPlanModel->find($planId);

        if (!$plan || $plan['family_id'] !== $familyId) {
            return $this->json($response, ['success' => false, 'error' => 'Plan nicht gefunden'], 404);
        }

        // Get full plan and family info
        $fullPlan = $this->mealPlanModel->getFullPlan($planId);
        $family = $this->familyModel->getWithProfiles($familyId);

        // Get admin email
        $stmt = $this->db->prepare("SELECT email FROM users WHERE family_id = :fid AND role = 'admin' LIMIT 1");
        $stmt->execute(['fid' => $familyId]);
        $admin = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$admin) {
            return $this->json($response, ['success' => false, 'error' => 'Admin nicht gefunden'], 404);
        }

        // Generate and send email
        $emailHtml = $this->emailService->generateMealPlanEmail($fullPlan, $family);
        $subject = 'Wochenplan ' . date('d.m.', strtotime($plan['week_start'])) . ' - ' . date('d.m.Y', strtotime($plan['week_end']));

        $this->emailService->queue($admin['email'], $subject, $emailHtml, 'meal_plan', $planId);

        // Mark as sent
        $this->mealPlanModel->markEmailSent($planId, 'pending');

        return $this->json($response, [
            'success' => true,
            'message' => 'E-Mail wird gesendet',
        ]);
    }

    /**
     * Send meal plan or shopping list via email (from client-side data)
     */
    public function sendPlanEmail(Request $request, Response $response): Response
    {
        $familyId = $request->getAttribute('family_id');
        $userId = $request->getAttribute('user_id');
        $data = $request->getParsedBody();

        $type = $data['type'] ?? 'mealplan'; // 'mealplan' or 'shopping'
        $mealPlan = $data['mealPlan'] ?? null;

        if (!$mealPlan || empty($mealPlan['days'])) {
            return $this->json($response, ['success' => false, 'error' => 'Kein Wochenplan vorhanden'], 400);
        }

        // Get user email
        $stmt = $this->db->prepare("SELECT email FROM users WHERE id = :uid");
        $stmt->execute(['uid' => $userId]);
        $user = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$user) {
            return $this->json($response, ['success' => false, 'error' => 'User nicht gefunden'], 404);
        }

        // Use email prefix as display name
        $user['display_name'] = explode('@', $user['email'])[0];

        try {
            if ($type === 'shopping') {
                // Generate shopping list email
                $subject = '🛒 Einkaufsliste - ' . date('d.m.Y');
                $html = $this->generateShoppingListHtml($mealPlan, $user['display_name']);
            } else {
                // Generate meal plan email
                $subject = '🍽️ Wochenplan - ' . date('d.m.Y');
                $html = $this->generateMealPlanHtml($mealPlan, $user['display_name']);
            }

            // Send email directly
            $this->emailService->send($user['email'], $subject, $html);

            return $this->json($response, [
                'success' => true,
                'message' => 'E-Mail gesendet an ' . $user['email'],
            ]);
        } catch (\Exception $e) {
            return $this->json($response, [
                'success' => false,
                'error' => 'E-Mail konnte nicht gesendet werden: ' . $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Generate HTML for meal plan email
     */
    private function generateMealPlanHtml(array $mealPlan, string $userName): string
    {
        $days = $mealPlan['days'] ?? [];
        $totalCost = $mealPlan['totalCost'] ?? 0;

        $html = <<<HTML
<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <style>
        body { font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif; line-height: 1.6; color: #333; max-width: 600px; margin: 0 auto; padding: 20px; }
        h1 { color: #2563eb; }
        h2 { color: #059669; border-bottom: 2px solid #059669; padding-bottom: 5px; margin-top: 30px; }
        h3 { color: #6b7280; margin: 15px 0 5px; }
        .meal { background: #f3f4f6; padding: 15px; border-radius: 8px; margin: 10px 0; }
        .meal-name { font-weight: bold; font-size: 1.1em; color: #1f2937; }
        .meal-info { font-size: 0.9em; color: #6b7280; margin-top: 5px; }
        .price { color: #059679; font-weight: bold; }
        .summary { background: #dbeafe; padding: 15px; border-radius: 8px; margin-top: 20px; }
        .footer { margin-top: 30px; padding-top: 20px; border-top: 1px solid #e5e7eb; font-size: 0.85em; color: #9ca3af; }
        .logo-header { text-align: center; margin-bottom: 20px; }
        .logo-header img { width: 64px; height: 64px; border-radius: 12px; }
        .logo-header h1 { margin: 10px 0 0 0; }
    </style>
</head>
<body>
    <div class="logo-header">
        <img src="https://happymeal.keller-digital.com/icons/icon-128x128.png" alt="Super Family">
        <h1>Dein Wochenplan</h1>
    </div>
    <p>Hallo {$userName}!</p>
    <p>Hier ist dein Wochenplan:</p>

    <div class="summary">
        <strong>Gesamtkosten:</strong> <span class="price">€{$totalCost}</span><br>
        <strong>Tage:</strong> {days_count}
    </div>
HTML;

        $daysCount = count($days);
        $html = str_replace('{days_count}', (string)$daysCount, $html);

        foreach ($days as $day) {
            $dayName = $day['day_name'] ?? 'Tag';
            $date = $day['date'] ?? '';
            $dayCost = number_format($day['day_summary']['total_cost'] ?? 0, 2);

            $html .= "<h2>{$dayName} ({$date}) - <span class=\"price\">€{$dayCost}</span></h2>";

            $meals = $day['meals'] ?? [];
            $mealTypes = ['breakfast' => '🌅 Frühstück', 'lunch' => '☀️ Mittagessen', 'dinner' => '🌙 Abendessen'];

            foreach ($mealTypes as $type => $label) {
                if (!empty($meals[$type])) {
                    $meal = $meals[$type];
                    $mealName = htmlspecialchars($meal['name'] ?? 'Unbekannt');
                    $mealDesc = htmlspecialchars($meal['description'] ?? '');
                    $mealPrice = number_format($meal['total_price'] ?? 0, 2);
                    $mealCalories = $meal['total_calories'] ?? 0;

                    $html .= <<<MEAL
                    <div class="meal">
                        <h3>{$label}</h3>
                        <div class="meal-name">{$mealName}</div>
                        <div class="meal-info">{$mealDesc}</div>
                        <div class="meal-info"><span class="price">€{$mealPrice}</span> · {$mealCalories} kcal</div>
                    </div>
MEAL;
                }
            }
        }

        $html .= <<<HTML
    <div class="footer">
        <p>Guten Appetit! 🍴</p>
        <p>Diese E-Mail wurde von Super Family generiert.</p>
    </div>
</body>
</html>
HTML;

        return $html;
    }

    /**
     * Generate HTML for shopping list email
     */
    private function generateShoppingListHtml(array $mealPlan, string $userName): string
    {
        $shoppingList = $mealPlan['shoppingList'] ?? [];
        $totalCost = 0;

        foreach ($shoppingList as $item) {
            $totalCost += $item['price'] ?? 0;
        }
        $totalCostFormatted = number_format($totalCost, 2);

        $html = <<<HTML
<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <style>
        body { font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif; line-height: 1.6; color: #333; max-width: 600px; margin: 0 auto; padding: 20px; }
        h1 { color: #059669; }
        .summary { background: #d1fae5; padding: 15px; border-radius: 8px; margin: 20px 0; }
        .price { color: #059669; font-weight: bold; }
        table { width: 100%; border-collapse: collapse; margin-top: 20px; }
        th { background: #f3f4f6; text-align: left; padding: 10px; border-bottom: 2px solid #e5e7eb; }
        td { padding: 10px; border-bottom: 1px solid #e5e7eb; }
        .amount { color: #6b7280; }
        .footer { margin-top: 30px; padding-top: 20px; border-top: 1px solid #e5e7eb; font-size: 0.85em; color: #9ca3af; }
        .checkbox { width: 20px; }
        .logo-header { text-align: center; margin-bottom: 20px; }
        .logo-header img { width: 64px; height: 64px; border-radius: 12px; }
        .logo-header h1 { margin: 10px 0 0 0; }
    </style>
</head>
<body>
    <div class="logo-header">
        <img src="https://happymeal.keller-digital.com/icons/icon-128x128.png" alt="Super Family">
        <h1>Einkaufsliste</h1>
    </div>
    <p>Hallo {$userName}!</p>
    <p>Hier ist deine Einkaufsliste für die Woche:</p>

    <div class="summary">
        <strong>Geschätzte Gesamtkosten:</strong> <span class="price">€{$totalCostFormatted}</span><br>
        <strong>Artikel:</strong> {$itemCount}
    </div>

    <table>
        <tr>
            <th class="checkbox">☐</th>
            <th>Zutat</th>
            <th>Menge</th>
            <th>Preis</th>
        </tr>
HTML;

        $itemCount = count($shoppingList);
        $html = str_replace('{$itemCount}', (string)$itemCount, $html);

        foreach ($shoppingList as $item) {
            $name = htmlspecialchars($item['name'] ?? 'Unbekannt');
            $amount = ($item['total_amount'] ?? 0) . ' ' . ($item['unit'] ?? 'g');
            $price = number_format($item['price'] ?? 0, 2);

            $html .= <<<ROW
        <tr>
            <td class="checkbox">☐</td>
            <td><strong>{$name}</strong></td>
            <td class="amount">{$amount}</td>
            <td class="price">€{$price}</td>
        </tr>
ROW;
        }

        $html .= <<<HTML
    </table>

    <div class="footer">
        <p>Viel Spaß beim Einkaufen! 🛍️</p>
        <p>Diese E-Mail wurde von Super Family generiert.</p>
    </div>
</body>
</html>
HTML;

        return $html;
    }

    /**
     * Rate a meal plan
     */
    public function rate(Request $request, Response $response, array $args): Response
    {
        $familyId = $request->getAttribute('family_id');
        $planId = (int) $args['id'];
        $data = $request->getParsedBody();

        $plan = $this->mealPlanModel->find($planId);

        if (!$plan || $plan['family_id'] !== $familyId) {
            return $this->json($response, ['success' => false, 'error' => 'Plan nicht gefunden'], 404);
        }

        $rating = (int) ($data['rating'] ?? 0);
        if ($rating < 1 || $rating > 5) {
            return $this->json($response, ['success' => false, 'error' => 'Bewertung muss zwischen 1 und 5 sein'], 400);
        }

        $this->mealPlanModel->update($planId, [
            'rating' => $rating,
            'feedback_notes' => $data['notes'] ?? null,
        ]);

        return $this->json($response, ['success' => true, 'message' => 'Bewertung gespeichert']);
    }

    /**
     * Generate a recipe from leftover ingredients
     */
    public function generateFromLeftovers(Request $request, Response $response): Response
    {
        $familyId = $request->getAttribute('family_id');
        $data = $request->getParsedBody();

        $ingredients = $data['ingredients'] ?? [];
        $profiles = $data['profiles'] ?? [];

        if (count($ingredients) < 2) {
            return $this->json($response, [
                'success' => false,
                'error' => 'Mindestens 2 Zutaten erforderlich'
            ], 400);
        }

        try {
            // Build prompt for AI
            $ingredientList = array_map(function($i) {
                $exp = !empty($i['expires_soon']) ? ' (BALD ABLAUFEND!)' : '';
                return "{$i['name']} ({$i['quantity']}{$i['unit']}){$exp}";
            }, $ingredients);

            $profileInfo = '';
            if (!empty($profiles)) {
                $profileInfo = "\n\nFamilienmitglieder: " . implode(', ', array_map(function($p) {
                    return "{$p['name']} ({$p['tdee']} kcal/Tag)";
                }, $profiles));
            }

            $systemPrompt = "Du bist ein kreativer Koch-Assistent. Erstelle ein leckeres, praktisches Rezept aus den vorhandenen Zutaten. " .
                "Priorisiere Zutaten die bald ablaufen. Das Rezept soll einfach zuzubereiten sein und die Familie satt machen.";

            $userPrompt = "Erstelle ein Rezept aus diesen Zutaten:\n" . implode("\n", $ingredientList) . $profileInfo .
                "\n\nAntworte NUR mit einem JSON-Objekt in diesem Format:\n" .
                '{"name": "Rezeptname", "description": "Kurze Beschreibung", "meal_type": "lunch|dinner", ' .
                '"prep_time_min": 15, "cook_time_min": 20, "servings": 4, "calories_per_serving": 400, ' .
                '"ingredients_used": ["Zutat1", "Zutat2"], "instructions": ["Schritt 1", "Schritt 2"]}';

            // Call OpenAI API
            $apiKey = $this->config['openai']['api_key'] ?? null;
            if (!$apiKey) {
                return $this->json($response, ['success' => false, 'error' => 'AI nicht konfiguriert'], 500);
            }

            $ch = curl_init('https://api.openai.com/v1/chat/completions');
            curl_setopt_array($ch, [
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_POST => true,
                CURLOPT_HTTPHEADER => [
                    'Content-Type: application/json',
                    'Authorization: Bearer ' . $apiKey,
                ],
                CURLOPT_POSTFIELDS => json_encode([
                    'model' => $this->config['openai']['model'] ?? 'gpt-4o-mini',
                    'messages' => [
                        ['role' => 'system', 'content' => $systemPrompt],
                        ['role' => 'user', 'content' => $userPrompt],
                    ],
                    'temperature' => 0.7,
                    'max_tokens' => 1000,
                ]),
            ]);

            $result = curl_exec($ch);
            $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
            curl_close($ch);

            if ($httpCode !== 200) {
                return $this->json($response, ['success' => false, 'error' => 'AI-Anfrage fehlgeschlagen'], 500);
            }

            $aiResponse = json_decode($result, true);
            $content = $aiResponse['choices'][0]['message']['content'] ?? '';

            // Extract JSON from response
            if (preg_match('/\{[\s\S]*\}/', $content, $matches)) {
                $recipe = json_decode($matches[0], true);

                if ($recipe && !empty($recipe['name'])) {
                    // Save recipe to database (owned by family)
                    $stmt = $this->db->prepare("
                        INSERT INTO recipes (
                            family_id, name, name_de, description_de, meal_type,
                            prep_time_min, cook_time_min, total_time_min,
                            calories_per_serving, base_servings, is_active, is_approved
                        ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 1, 1)
                    ");

                    $prepTime = $recipe['prep_time_min'] ?? 15;
                    $cookTime = $recipe['cook_time_min'] ?? 20;

                    $stmt->execute([
                        $familyId,
                        $recipe['name'],
                        $recipe['name'],
                        $recipe['description'] ?? '',
                        $recipe['meal_type'] ?? 'dinner',
                        $prepTime,
                        $cookTime,
                        $prepTime + $cookTime,
                        $recipe['calories_per_serving'] ?? 0,
                        $recipe['servings'] ?? 4,
                    ]);

                    $recipeId = (int) $this->db->lastInsertId();
                    $recipe['id'] = $recipeId;

                    return $this->json($response, [
                        'success' => true,
                        'recipe' => $recipe,
                        'message' => 'Rezept erstellt: ' . $recipe['name']
                    ]);
                }
            }

            return $this->json($response, ['success' => false, 'error' => 'Konnte kein Rezept generieren'], 500);

        } catch (\Exception $e) {
            return $this->json($response, [
                'success' => false,
                'error' => 'Fehler: ' . $e->getMessage()
            ], 500);
        }
    }

    private function json(Response $response, array $data, int $status = 200): Response
    {
        $response->getBody()->write(json_encode($data, JSON_UNESCAPED_UNICODE));
        return $response
            ->withStatus($status)
            ->withHeader('Content-Type', 'application/json');
    }
}
