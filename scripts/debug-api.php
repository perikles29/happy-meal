<?php
/**
 * Debug Claude API response
 */
error_reporting(E_ALL);
ini_set('display_errors', 1);
set_time_limit(120);

$config = require __DIR__ . '/../config/config.php';
if (file_exists(__DIR__ . '/../config/config.local.php')) {
    $localConfig = require __DIR__ . '/../config/config.local.php';
    $config = array_replace_recursive($config, $localConfig);
}

echo "<pre style='font-family: monospace; font-size: 11px; white-space: pre-wrap;'>";
echo "=== DEBUG CLAUDE API ===\n\n";

echo "API Key: " . substr($config['anthropic']['api_key'], 0, 20) . "...\n";
echo "Model: " . ($config['anthropic']['model'] ?? 'not set') . "\n\n";

// Simple test prompt
$prompt = "Antworte NUR mit diesem JSON, kein anderer Text:
{\"test\": \"ok\", \"message\": \"Hello\"}";

$data = [
    'model' => $config['anthropic']['model'] ?? 'claude-3-5-haiku-20241022',
    'max_tokens' => 500,
    'messages' => [
        ['role' => 'user', 'content' => $prompt]
    ]
];

echo "=== REQUEST ===\n";
echo json_encode($data, JSON_PRETTY_PRINT) . "\n\n";

$ch = curl_init('https://api.anthropic.com/v1/messages');
curl_setopt_array($ch, [
    CURLOPT_POST => true,
    CURLOPT_POSTFIELDS => json_encode($data),
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_TIMEOUT => 60,
    CURLOPT_HTTPHEADER => [
        'Content-Type: application/json',
        'x-api-key: ' . $config['anthropic']['api_key'],
        'anthropic-version: 2023-06-01'
    ],
]);

$response = curl_exec($ch);
$httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
$error = curl_error($ch);
curl_close($ch);

echo "=== RESPONSE ===\n";
echo "HTTP Code: $httpCode\n";
if ($error) {
    echo "CURL Error: $error\n";
}
echo "\nRaw Response:\n";
echo $response . "\n\n";

$result = json_decode($response, true);
if ($result) {
    echo "=== PARSED ===\n";
    if (isset($result['content'][0]['text'])) {
        echo "Content Text:\n";
        echo $result['content'][0]['text'] . "\n";
    } elseif (isset($result['error'])) {
        echo "API ERROR: " . ($result['error']['message'] ?? json_encode($result['error'])) . "\n";
    }
}

echo "\n=== DONE ===\n";
echo "</pre>";
