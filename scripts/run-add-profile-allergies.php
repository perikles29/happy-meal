<?php
/**
 * Add allergy fields to profiles table
 */

error_reporting(E_ALL);
ini_set('display_errors', 1);

$config = require __DIR__ . '/../config/config.php';
if (file_exists(__DIR__ . '/../config/config.local.php')) {
    $localConfig = require __DIR__ . '/../config/config.local.php';
    $config = array_replace_recursive($config, $localConfig);
}

$db = new PDO('sqlite:' . $config['database']['path']);
$db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

echo "<pre>";
echo "=== ADDING ALLERGY FIELDS TO PROFILES ===\n\n";

$allergyFields = [
    'allergy_gluten' => 'Glutenunverträglichkeit',
    'allergy_lactose' => 'Laktoseintoleranz',
    'allergy_nuts' => 'Nussallergie',
    'allergy_soy' => 'Sojaallergie',
    'allergy_eggs' => 'Eierallergie',
    'allergy_fish' => 'Fischallergie',
    'allergy_shellfish' => 'Schalentierallergie',
    'allergy_celery' => 'Sellerieallergie',
    'allergy_mustard' => 'Senfallergie',
    'allergy_sesame' => 'Sesamallergie',
    'allergy_sulfites' => 'Sulfitunverträglichkeit',
    'allergy_lupin' => 'Lupinenallergie',
    'allergy_peanuts' => 'Erdnussallergie',
];

foreach ($allergyFields as $field => $label) {
    try {
        $db->exec("ALTER TABLE profiles ADD COLUMN $field INTEGER DEFAULT 0");
        echo "Added: $field ($label)\n";
    } catch (PDOException $e) {
        if (strpos($e->getMessage(), 'duplicate column') !== false) {
            echo "Exists: $field\n";
        } else {
            echo "ERROR: $field - " . $e->getMessage() . "\n";
        }
    }
}

echo "\n=== DONE ===\n";
echo "Delete this file after running!\n";
echo "</pre>";
