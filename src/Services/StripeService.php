<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Family;
use PDO;

/**
 * Stripe Payment Integration
 */
class StripeService
{
    private PDO $db;
    private Family $familyModel;
    private array $config;
    private string $secretKey;

    public function __construct(PDO $db)
    {
        $this->db = $db;
        $this->familyModel = new Family($db);
        $this->config = require __DIR__ . '/../../config/config.php';
        $this->secretKey = $this->config['stripe']['secret_key'];
    }

    /**
     * Create or get Stripe customer for family
     */
    public function getOrCreateCustomer(int $familyId, string $email, string $name): string
    {
        $family = $this->familyModel->find($familyId);

        if ($family['stripe_customer_id']) {
            return $family['stripe_customer_id'];
        }

        $response = $this->stripeRequest('POST', '/v1/customers', [
            'email' => $email,
            'name' => $name,
            'metadata' => [
                'family_id' => $familyId,
            ],
        ]);

        $customerId = $response['id'];
        $this->familyModel->setStripeCustomer($familyId, $customerId);

        return $customerId;
    }

    /**
     * Create Checkout Session for subscription
     */
    public function createCheckoutSession(int $familyId, string $plan, string $successUrl, string $cancelUrl): array
    {
        $family = $this->familyModel->find($familyId);
        $priceId = $this->config['stripe']['prices'][$plan] ?? null;

        if (!$priceId) {
            throw new \Exception("Ungültiger Plan: {$plan}");
        }

        $params = [
            'mode' => 'subscription',
            'success_url' => $successUrl . '?session_id={CHECKOUT_SESSION_ID}',
            'cancel_url' => $cancelUrl,
            'line_items' => [
                [
                    'price' => $priceId,
                    'quantity' => 1,
                ],
            ],
            'metadata' => [
                'family_id' => $familyId,
                'plan' => $plan,
            ],
            'subscription_data' => [
                'metadata' => [
                    'family_id' => $familyId,
                    'plan' => $plan,
                ],
            ],
        ];

        // Add customer if exists
        if ($family['stripe_customer_id']) {
            $params['customer'] = $family['stripe_customer_id'];
        } else {
            $params['customer_creation'] = 'always';
        }

        $response = $this->stripeRequest('POST', '/v1/checkout/sessions', $params);

        return [
            'session_id' => $response['id'],
            'url' => $response['url'],
        ];
    }

    /**
     * Handle Stripe webhook
     */
    public function handleWebhook(string $payload, string $signature): array
    {
        $webhookSecret = $this->config['stripe']['webhook_secret'];

        // Verify signature
        $event = $this->verifyWebhookSignature($payload, $signature, $webhookSecret);

        $result = ['handled' => false, 'event_type' => $event['type']];

        switch ($event['type']) {
            case 'checkout.session.completed':
                $session = $event['data']['object'];
                $familyId = (int) ($session['metadata']['family_id'] ?? 0);
                $plan = $session['metadata']['plan'] ?? 'basic';

                if ($familyId > 0) {
                    // Update customer ID if new
                    if (!empty($session['customer'])) {
                        $this->familyModel->setStripeCustomer($familyId, $session['customer']);
                    }

                    // Update subscription
                    $this->familyModel->updateSubscription(
                        $familyId,
                        $plan,
                        'active',
                        $session['subscription'] ?? null
                    );

                    // Log
                    $this->logPayment($familyId, $session);

                    $result['handled'] = true;
                }
                break;

            case 'customer.subscription.updated':
            case 'customer.subscription.deleted':
                $subscription = $event['data']['object'];
                $familyId = (int) ($subscription['metadata']['family_id'] ?? 0);

                if ($familyId > 0) {
                    $status = $subscription['status'] === 'active' ? 'active' : 'cancelled';
                    $plan = $subscription['metadata']['plan'] ?? 'basic';

                    $this->familyModel->updateSubscription($familyId, $plan, $status);
                    $result['handled'] = true;
                }
                break;

            case 'invoice.paid':
                $invoice = $event['data']['object'];
                $customerId = $invoice['customer'];

                // Find family by customer ID
                $stmt = $this->db->prepare("SELECT id FROM families WHERE stripe_customer_id = :cid");
                $stmt->execute(['cid' => $customerId]);
                $family = $stmt->fetch(PDO::FETCH_ASSOC);

                if ($family) {
                    $this->recordPayment($family['id'], [
                        'stripe_invoice_id' => $invoice['id'],
                        'amount' => $invoice['amount_paid'],
                        'currency' => $invoice['currency'],
                        'status' => 'succeeded',
                        'description' => 'Subscription payment',
                    ]);
                    $result['handled'] = true;
                }
                break;

            case 'invoice.payment_failed':
                $invoice = $event['data']['object'];
                $customerId = $invoice['customer'];

                $stmt = $this->db->prepare("SELECT id FROM families WHERE stripe_customer_id = :cid");
                $stmt->execute(['cid' => $customerId]);
                $family = $stmt->fetch(PDO::FETCH_ASSOC);

                if ($family) {
                    $this->recordPayment($family['id'], [
                        'stripe_invoice_id' => $invoice['id'],
                        'amount' => $invoice['amount_due'],
                        'currency' => $invoice['currency'],
                        'status' => 'failed',
                        'description' => 'Payment failed',
                    ]);
                    $result['handled'] = true;
                }
                break;
        }

        return $result;
    }

    /**
     * Create Customer Portal session
     */
    public function createPortalSession(int $familyId, string $returnUrl): string
    {
        $family = $this->familyModel->find($familyId);

        if (!$family['stripe_customer_id']) {
            throw new \Exception('Kein Stripe-Kunde vorhanden');
        }

        $response = $this->stripeRequest('POST', '/v1/billing_portal/sessions', [
            'customer' => $family['stripe_customer_id'],
            'return_url' => $returnUrl,
        ]);

        return $response['url'];
    }

    /**
     * Cancel subscription
     */
    public function cancelSubscription(int $familyId): bool
    {
        $family = $this->familyModel->find($familyId);

        if (!$family['stripe_subscription_id']) {
            return false;
        }

        $this->stripeRequest(
            'DELETE',
            '/v1/subscriptions/' . $family['stripe_subscription_id']
        );

        $this->familyModel->updateSubscription($familyId, $family['subscription_plan'], 'cancelled');

        return true;
    }

    /**
     * Make Stripe API request
     */
    private function stripeRequest(string $method, string $endpoint, array $data = []): array
    {
        $url = 'https://api.stripe.com' . $endpoint;

        $ch = curl_init();

        $headers = [
            'Authorization: Bearer ' . $this->secretKey,
            'Content-Type: application/x-www-form-urlencoded',
        ];

        curl_setopt($ch, CURLOPT_URL, $url);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);

        if ($method === 'POST') {
            curl_setopt($ch, CURLOPT_POST, true);
            curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($this->flattenArray($data)));
        } elseif ($method === 'DELETE') {
            curl_setopt($ch, CURLOPT_CUSTOMREQUEST, 'DELETE');
        }

        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        $result = json_decode($response, true);

        if ($httpCode >= 400) {
            $error = $result['error']['message'] ?? 'Stripe API error';
            throw new \Exception($error);
        }

        return $result;
    }

    /**
     * Flatten nested array for Stripe API
     */
    private function flattenArray(array $data, string $prefix = ''): array
    {
        $result = [];
        foreach ($data as $key => $value) {
            $newKey = $prefix ? "{$prefix}[{$key}]" : $key;
            if (is_array($value)) {
                $result = array_merge($result, $this->flattenArray($value, $newKey));
            } else {
                $result[$newKey] = $value;
            }
        }
        return $result;
    }

    /**
     * Verify webhook signature
     */
    private function verifyWebhookSignature(string $payload, string $signature, string $secret): array
    {
        $elements = explode(',', $signature);
        $timestamp = null;
        $signatures = [];

        foreach ($elements as $element) {
            $parts = explode('=', $element, 2);
            if ($parts[0] === 't') {
                $timestamp = (int) $parts[1];
            } elseif ($parts[0] === 'v1') {
                $signatures[] = $parts[1];
            }
        }

        if (!$timestamp || empty($signatures)) {
            throw new \Exception('Invalid signature format');
        }

        // Check timestamp (5 minutes tolerance)
        if (abs(time() - $timestamp) > 300) {
            throw new \Exception('Timestamp too old');
        }

        $signedPayload = $timestamp . '.' . $payload;
        $expectedSignature = hash_hmac('sha256', $signedPayload, $secret);

        $valid = false;
        foreach ($signatures as $sig) {
            if (hash_equals($expectedSignature, $sig)) {
                $valid = true;
                break;
            }
        }

        if (!$valid) {
            throw new \Exception('Invalid signature');
        }

        return json_decode($payload, true);
    }

    /**
     * Record payment in database
     */
    private function recordPayment(int $familyId, array $data): int
    {
        $stmt = $this->db->prepare("
            INSERT INTO payments (family_id, stripe_invoice_id, amount, currency, status, description, paid_at)
            VALUES (:family_id, :stripe_invoice_id, :amount, :currency, :status, :description, :paid_at)
        ");
        $stmt->execute([
            'family_id' => $familyId,
            'stripe_invoice_id' => $data['stripe_invoice_id'] ?? null,
            'amount' => $data['amount'],
            'currency' => $data['currency'] ?? 'eur',
            'status' => $data['status'],
            'description' => $data['description'] ?? null,
            'paid_at' => $data['status'] === 'succeeded' ? date('Y-m-d H:i:s') : null,
        ]);
        return (int) $this->db->lastInsertId();
    }

    /**
     * Log checkout session
     */
    private function logPayment(int $familyId, array $session): void
    {
        if (isset($session['amount_total'])) {
            $this->recordPayment($familyId, [
                'stripe_payment_intent_id' => $session['payment_intent'] ?? null,
                'amount' => $session['amount_total'],
                'currency' => $session['currency'] ?? 'eur',
                'status' => 'succeeded',
                'description' => 'Subscription started via checkout',
            ]);
        }
    }
}
