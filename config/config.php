<?php
/**
 * Application Configuration
 *
 * IMPORTANT: Copy this to config.local.php and add your real credentials there.
 * Never commit config.local.php to git!
 */

return [
    // Application
    'app' => [
        'name' => 'Super Family',
        'url' => 'https://happymeal.keller-digital.com',
        'debug' => false,
        'timezone' => 'Europe/Berlin',
        'locale' => 'de_DE',
    ],

    // Database
    'database' => [
        'driver' => 'sqlite',
        'path' => __DIR__ . '/../database/nutrition.db',
    ],

    // JWT Auth
    'jwt' => [
        'secret' => 'CHANGE_THIS_TO_A_RANDOM_64_CHAR_STRING',
        'expiry' => 86400 * 7, // 7 days
        'algorithm' => 'HS256',
    ],

    // Stripe
    'stripe' => [
        'public_key' => 'pk_test_xxxxx',
        'secret_key' => 'sk_test_xxxxx',
        'webhook_secret' => 'whsec_xxxxx',
        'prices' => [
            'basic' => 'price_xxxxx',   // 4.99 EUR/month
            'premium' => 'price_xxxxx', // 9.99 EUR/month
        ],
    ],

    // Anthropic Claude (for meal plan generation)
    'anthropic' => [
        'api_key' => 'sk-ant-xxxxx', // Dein Anthropic API Key
        'model' => 'claude-sonnet-4-20250514', // oder 'claude-3-haiku-20240307' für günstigere Variante
        'max_tokens' => 4096,
    ],

    // Email (SMTP)
    'mail' => [
        'driver' => 'smtp', // 'smtp' or 'sendmail'
        'host' => 'smtp.mailgun.org',
        'port' => 587,
        'encryption' => 'tls',
        'username' => '',
        'password' => '',
        'from_email' => 'noreply@keller-digital.com',
        'from_name' => 'Super Family',
    ],

    // Subscription Plans
    'plans' => [
        'free' => [
            'name' => 'Free Trial',
            'price' => 0,
            'features' => [
                'profiles' => 10,
                'meal_plans_per_month' => 4,
                'recipes_access' => 'full',
                'shopping_list' => true,
                'inventory' => true,
                'cost_tracking' => true,
            ],
        ],
        'basic' => [
            'name' => 'Basic',
            'price' => 4.99,
            'features' => [
                'profiles' => 10,
                'meal_plans_per_month' => -1,
                'recipes_access' => 'full',
                'shopping_list' => true,
                'inventory' => true,
                'cost_tracking' => true,
            ],
        ],
        'premium' => [
            'name' => 'Premium',
            'price' => 9.99,
            'features' => [
                'profiles' => 10,
                'meal_plans_per_month' => -1,
                'recipes_access' => 'full',
                'shopping_list' => true,
                'inventory' => true,
                'cost_tracking' => true,
            ],
        ],
    ],

    // TDEE Calculation Multipliers
    'activity_multipliers' => [
        'sedentary' => 1.2,
        'light' => 1.375,
        'moderate' => 1.55,
        'active' => 1.725,
        'very_active' => 1.9,
    ],

    // Goal Calorie Adjustments
    'goal_adjustments' => [
        'loss' => [
            'light' => -250,
            'moderate' => -500,
            'aggressive' => -750,
        ],
        'hold' => [
            'light' => 0,
            'moderate' => 0,
            'aggressive' => 0,
        ],
        'gain' => [
            'light' => 250,
            'moderate' => 500,
            'aggressive' => 750,
        ],
    ],

    // Macro Distribution (% of calories)
    'macro_distribution' => [
        'loss' => ['protein' => 0.30, 'carbs' => 0.40, 'fat' => 0.30],
        'hold' => ['protein' => 0.25, 'carbs' => 0.50, 'fat' => 0.25],
        'gain' => ['protein' => 0.25, 'carbs' => 0.55, 'fat' => 0.20],
    ],
];
