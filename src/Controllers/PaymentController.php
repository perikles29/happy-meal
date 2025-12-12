<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Services\StripeService;
use App\Models\Family;
use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;
use PDO;

class PaymentController
{
    private PDO $db;
    private StripeService $stripeService;
    private Family $familyModel;
    private array $config;

    public function __construct(PDO $db, array $config)
    {
        $this->db = $db;
        $this->config = $config;
        $this->stripeService = new StripeService($db);
        $this->familyModel = new Family($db);
    }

    /**
     * Get available plans
     */
    public function plans(Request $request, Response $response): Response
    {
        $plans = $this->config['plans'];

        // Add plan info without internal details
        $publicPlans = [];
        foreach ($plans as $key => $plan) {
            $publicPlans[$key] = [
                'id' => $key,
                'name' => $plan['name'],
                'price' => $plan['price'],
                'features' => $plan['features'],
            ];
        }

        return $this->json($response, [
            'success' => true,
            'plans' => $publicPlans,
        ]);
    }

    /**
     * Get current subscription status
     */
    public function status(Request $request, Response $response): Response
    {
        $familyId = $request->getAttribute('family_id');
        $family = $this->familyModel->find($familyId);

        $isActive = $this->familyModel->hasActiveSubscription($familyId);
        $limits = $this->familyModel->getSubscriptionLimits($familyId);

        return $this->json($response, [
            'success' => true,
            'subscription' => [
                'plan' => $family['subscription_plan'],
                'status' => $family['subscription_status'],
                'is_active' => $isActive,
                'trial_ends_at' => $family['trial_ends_at'],
                'limits' => $limits,
            ],
        ]);
    }

    /**
     * Create checkout session
     */
    public function createCheckout(Request $request, Response $response): Response
    {
        $familyId = $request->getAttribute('family_id');
        $data = $request->getParsedBody();

        $plan = $data['plan'] ?? 'basic';

        if (!isset($this->config['plans'][$plan]) || $plan === 'free') {
            return $this->json($response, ['success' => false, 'error' => 'Ungültiger Plan'], 400);
        }

        $baseUrl = $this->config['app']['url'];

        try {
            $session = $this->stripeService->createCheckoutSession(
                $familyId,
                $plan,
                $baseUrl . '/payment/success',
                $baseUrl . '/payment/cancel'
            );

            return $this->json($response, [
                'success' => true,
                'checkout_url' => $session['url'],
                'session_id' => $session['session_id'],
            ]);
        } catch (\Exception $e) {
            return $this->json($response, ['success' => false, 'error' => $e->getMessage()], 500);
        }
    }

    /**
     * Create customer portal session
     */
    public function createPortal(Request $request, Response $response): Response
    {
        $familyId = $request->getAttribute('family_id');
        $baseUrl = $this->config['app']['url'];

        try {
            $url = $this->stripeService->createPortalSession($familyId, $baseUrl . '/settings');

            return $this->json($response, [
                'success' => true,
                'portal_url' => $url,
            ]);
        } catch (\Exception $e) {
            return $this->json($response, ['success' => false, 'error' => $e->getMessage()], 500);
        }
    }

    /**
     * Cancel subscription
     */
    public function cancel(Request $request, Response $response): Response
    {
        $familyId = $request->getAttribute('family_id');

        try {
            $success = $this->stripeService->cancelSubscription($familyId);

            if (!$success) {
                return $this->json($response, ['success' => false, 'error' => 'Kein aktives Abo gefunden'], 400);
            }

            return $this->json($response, [
                'success' => true,
                'message' => 'Abonnement wird zum Ende der Periode gekündigt',
            ]);
        } catch (\Exception $e) {
            return $this->json($response, ['success' => false, 'error' => $e->getMessage()], 500);
        }
    }

    /**
     * Stripe webhook handler
     */
    public function webhook(Request $request, Response $response): Response
    {
        $payload = (string) $request->getBody();
        $signature = $request->getHeader('Stripe-Signature')[0] ?? '';

        try {
            $result = $this->stripeService->handleWebhook($payload, $signature);

            return $this->json($response, [
                'success' => true,
                'handled' => $result['handled'],
                'event_type' => $result['event_type'],
            ]);
        } catch (\Exception $e) {
            return $this->json($response, ['success' => false, 'error' => $e->getMessage()], 400);
        }
    }

    /**
     * Get payment history
     */
    public function history(Request $request, Response $response): Response
    {
        $familyId = $request->getAttribute('family_id');

        $stmt = $this->db->prepare("
            SELECT * FROM payments
            WHERE family_id = :family_id
            ORDER BY created_at DESC
            LIMIT 20
        ");
        $stmt->execute(['family_id' => $familyId]);
        $payments = $stmt->fetchAll(PDO::FETCH_ASSOC);

        return $this->json($response, [
            'success' => true,
            'payments' => $payments,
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
