<?php
/**
 * Update nutrition data for all ingredients
 * Values per 100g: calories, protein, carbs, fat, fiber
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

// Nährwerte pro 100g: [calories, protein, carbs, fat, fiber]
$nutritionData = [
    // FLEISCH
    'Rindfleisch' => [250, 26, 0, 17, 0],
    'Schweinefleisch' => [242, 27, 0, 14, 0],
    'Hackfleisch gemischt' => [212, 19, 0, 15, 0],
    'Lammfleisch' => [282, 25, 0, 20, 0],
    'Kalbfleisch' => [172, 24, 0, 8, 0],
    'Speck' => [541, 37, 0, 42, 0],
    'Schinken' => [145, 21, 1, 6, 0],
    'Bratwurst' => [313, 12, 2, 28, 0],
    'Wiener Würstchen' => [265, 12, 2, 23, 0],

    // GEFLÜGEL
    'Hähnchenbrust' => [165, 31, 0, 4, 0],
    'Hähnchenschenkel' => [209, 26, 0, 11, 0],
    'Putenbrust' => [135, 30, 0, 1, 0],
    'Putenkeule' => [170, 28, 0, 6, 0],
    'Ente' => [337, 19, 0, 28, 0],
    'Gans' => [371, 23, 0, 31, 0],

    // FISCH & MEERESFRÜCHTE
    'Lachs' => [208, 20, 0, 13, 0],
    'Thunfisch' => [144, 23, 0, 5, 0],
    'Kabeljau' => [82, 18, 0, 1, 0],
    'Forelle' => [141, 20, 0, 6, 0],
    'Garnelen' => [99, 24, 0, 0.3, 0],
    'Muscheln' => [86, 12, 4, 2, 0],
    'Tintenfisch' => [92, 18, 3, 1, 0],
    'Hering' => [217, 18, 0, 16, 0],
    'Makrele' => [262, 24, 0, 18, 0],
    'Seelachs' => [92, 20, 0, 1, 0],
    'Pangasius' => [90, 18, 0, 2, 0],

    // MILCHPRODUKTE
    'Milch' => [64, 3.3, 4.8, 3.5, 0],
    'Butter' => [741, 0.7, 0.6, 83, 0],
    'Käse (Gouda)' => [356, 25, 0, 28, 0],
    'Mozzarella' => [280, 22, 2, 21, 0],
    'Parmesan' => [431, 38, 4, 29, 0],
    'Feta' => [264, 14, 4, 21, 0],
    'Frischkäse' => [313, 6, 3, 31, 0],
    'Quark' => [68, 12, 4, 0.2, 0],
    'Joghurt' => [61, 3.5, 4.7, 3.2, 0],
    'Sahne' => [292, 2.5, 3.2, 30, 0],
    'Schmand' => [240, 2.6, 3.5, 24, 0],
    'Crème fraîche' => [292, 2.5, 3, 30, 0],

    // EIER
    'Hühnerei' => [155, 13, 1.1, 11, 0],
    'Eigelb' => [322, 16, 1, 27, 0],
    'Eiweiß' => [52, 11, 0.7, 0.2, 0],

    // GEMÜSE
    'Tomate' => [18, 0.9, 2.9, 0.2, 1.2],
    'Gurke' => [12, 0.6, 1.8, 0.1, 0.5],
    'Paprika' => [31, 1, 6, 0.3, 1.7],
    'Zwiebel' => [40, 1.1, 9, 0.1, 1.7],
    'Knoblauch' => [149, 6.4, 33, 0.5, 2.1],
    'Karotte' => [41, 0.9, 10, 0.2, 2.8],
    'Kartoffel' => [77, 2, 17, 0.1, 2.2],
    'Brokkoli' => [34, 2.8, 7, 0.4, 2.6],
    'Blumenkohl' => [25, 1.9, 5, 0.3, 2],
    'Spinat' => [23, 2.9, 3.6, 0.4, 2.2],
    'Zucchini' => [17, 1.2, 3.1, 0.3, 1],
    'Aubergine' => [25, 1, 6, 0.2, 3],
    'Champignons' => [22, 3.1, 3.3, 0.3, 1],
    'Salat' => [14, 1.2, 2.2, 0.2, 1.3],
    'Lauch' => [31, 1.5, 6, 0.3, 1.8],
    'Sellerie' => [18, 0.8, 3, 0.2, 1.8],
    'Kohlrabi' => [27, 1.7, 6, 0.1, 1.7],
    'Rotkohl' => [31, 1.4, 7, 0.2, 2.1],
    'Weißkohl' => [25, 1.3, 6, 0.1, 2.5],
    'Rosenkohl' => [43, 3.4, 9, 0.3, 3.8],
    'Erbsen' => [81, 5.4, 14, 0.4, 5.1],
    'Bohnen (grün)' => [31, 1.8, 7, 0.1, 2.7],
    'Mais' => [86, 3.2, 19, 1.2, 2.7],
    'Kürbis' => [26, 1, 6.5, 0.1, 0.5],
    'Süßkartoffel' => [86, 1.6, 20, 0.1, 3],
    'Rote Bete' => [43, 1.6, 10, 0.2, 2.8],
    'Fenchel' => [31, 1.2, 7, 0.2, 3.1],
    'Spargel' => [20, 2.2, 3.9, 0.1, 2.1],

    // OBST
    'Apfel' => [52, 0.3, 14, 0.2, 2.4],
    'Banane' => [89, 1.1, 23, 0.3, 2.6],
    'Orange' => [47, 0.9, 12, 0.1, 2.4],
    'Zitrone' => [29, 1.1, 9, 0.3, 2.8],
    'Erdbeere' => [32, 0.7, 8, 0.3, 2],
    'Heidelbeere' => [57, 0.7, 14, 0.3, 2.4],
    'Himbeere' => [52, 1.2, 12, 0.7, 6.5],
    'Weintraube' => [69, 0.7, 18, 0.2, 0.9],
    'Birne' => [57, 0.4, 15, 0.1, 3.1],
    'Pfirsich' => [39, 0.9, 10, 0.3, 1.5],
    'Pflaume' => [46, 0.7, 11, 0.3, 1.4],
    'Kirsche' => [63, 1.1, 16, 0.2, 2.1],
    'Mango' => [60, 0.8, 15, 0.4, 1.6],
    'Ananas' => [50, 0.5, 13, 0.1, 1.4],
    'Kiwi' => [61, 1.1, 15, 0.5, 3],
    'Wassermelone' => [30, 0.6, 8, 0.2, 0.4],
    'Avocado' => [160, 2, 9, 15, 6.7],

    // GETREIDE & BROT
    'Weizenmehl' => [364, 10, 76, 1, 2.7],
    'Vollkornmehl' => [340, 13, 72, 2.5, 10],
    'Haferflocken' => [389, 17, 66, 7, 10],
    'Brot (Weizen)' => [265, 9, 49, 3.2, 2.7],
    'Vollkornbrot' => [247, 9, 46, 3.5, 7],
    'Brötchen' => [280, 8, 55, 2, 2.8],
    'Toast' => [265, 9, 49, 4, 2.4],
    'Knäckebrot' => [366, 10, 72, 2, 15],
    'Couscous' => [376, 13, 77, 0.6, 5],
    'Bulgur' => [342, 12, 76, 1.3, 18],

    // PASTA & NUDELN
    'Spaghetti' => [371, 13, 75, 1.5, 3],
    'Penne' => [371, 13, 75, 1.5, 3],
    'Fusilli' => [371, 13, 75, 1.5, 3],
    'Tagliatelle' => [371, 13, 75, 1.5, 3],
    'Lasagneblätter' => [371, 13, 75, 1.5, 3],
    'Tortellini' => [291, 11, 47, 6, 2],
    'Gnocchi' => [133, 3, 28, 0.5, 2],
    'Eiernudeln' => [384, 14, 71, 4.4, 3],
    'Reisnudeln' => [360, 3.4, 83, 0.6, 1.6],
    'Glasnudeln' => [351, 0.1, 86, 0.1, 0.5],

    // REIS
    'Reis (weiß)' => [360, 7, 79, 0.6, 1.3],
    'Reis (braun)' => [362, 8, 76, 2.7, 3.5],
    'Basmati Reis' => [354, 8, 77, 0.5, 1.5],
    'Jasmin Reis' => [356, 7, 79, 0.4, 0.4],
    'Risotto Reis' => [358, 7, 79, 0.6, 1],
    'Wildreis' => [357, 15, 75, 1, 6],

    // HÜLSENFRÜCHTE
    'Linsen' => [352, 25, 60, 1, 11],
    'Kichererbsen' => [364, 19, 61, 6, 17],
    'Kidneybohnen' => [333, 24, 60, 0.8, 25],
    'Weiße Bohnen' => [333, 21, 61, 0.9, 15],
    'Schwarze Bohnen' => [339, 21, 63, 0.9, 16],
    'Sojabohnen' => [446, 36, 30, 20, 9],
    'Tofu' => [144, 15, 3, 8, 1],
    'Tempeh' => [193, 19, 9, 11, 0],
    'Edamame' => [122, 11, 10, 5, 5],

    // NÜSSE & SAMEN
    'Mandeln' => [579, 21, 22, 50, 12],
    'Walnüsse' => [654, 15, 14, 65, 7],
    'Haselnüsse' => [628, 15, 17, 61, 10],
    'Cashews' => [553, 18, 30, 44, 3],
    'Erdnüsse' => [567, 26, 16, 49, 8],
    'Pistazien' => [560, 20, 28, 45, 10],
    'Sonnenblumenkerne' => [584, 21, 20, 51, 9],
    'Kürbiskerne' => [559, 30, 11, 49, 6],
    'Leinsamen' => [534, 18, 29, 42, 27],
    'Chiasamen' => [486, 17, 42, 31, 34],
    'Sesam' => [573, 18, 23, 50, 12],
    'Pinienkerne' => [673, 14, 13, 68, 4],

    // ÖLE & FETTE
    'Olivenöl' => [884, 0, 0, 100, 0],
    'Sonnenblumenöl' => [884, 0, 0, 100, 0],
    'Rapsöl' => [884, 0, 0, 100, 0],
    'Kokosöl' => [862, 0, 0, 100, 0],
    'Sesamöl' => [884, 0, 0, 100, 0],
    'Butter' => [741, 0.7, 0.6, 83, 0],
    'Margarine' => [717, 0.2, 0.7, 80, 0],
    'Schmalz' => [902, 0, 0, 100, 0],
];

echo "<pre>";
echo "=== UPDATING NUTRITION DATA ===\n\n";

$updated = 0;
$notFound = [];

$stmt = $db->prepare("UPDATE ingredients SET
    calories_per_100g = ?,
    protein_per_100g = ?,
    carbs_per_100g = ?,
    fat_per_100g = ?,
    fiber_per_100g = ?
    WHERE name_de = ?");

foreach ($nutritionData as $name => $values) {
    $stmt->execute([$values[0], $values[1], $values[2], $values[3], $values[4], $name]);
    if ($stmt->rowCount() > 0) {
        echo "✓ $name: {$values[0]} kcal, {$values[1]}g P, {$values[2]}g C, {$values[3]}g F, {$values[4]}g Fiber\n";
        $updated++;
    } else {
        $notFound[] = $name;
    }
}

echo "\n=== RESULT ===\n";
echo "Updated: $updated ingredients\n";

if (!empty($notFound)) {
    echo "\nNot found in DB (might have different names):\n";
    foreach ($notFound as $name) {
        echo "- $name\n";
    }
}

// Show ingredients without nutrition data
echo "\n=== INGREDIENTS STILL MISSING NUTRITION DATA ===\n";
$stmt = $db->query("SELECT name_de FROM ingredients WHERE calories_per_100g IS NULL OR calories_per_100g = 0 ORDER BY name_de");
$missing = $stmt->fetchAll(PDO::FETCH_COLUMN);
if (empty($missing)) {
    echo "None - all ingredients have nutrition data!\n";
} else {
    foreach ($missing as $name) {
        echo "- $name\n";
    }
}

echo "\n=== DONE ===\n";
echo "Delete this file after running!\n";
echo "</pre>";
