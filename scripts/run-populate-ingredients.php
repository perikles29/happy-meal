<?php
/**
 * Populate ingredients with REAL Austrian supermarket products
 * Based on Hofer, Billa, Spar product ranges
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

echo "<pre style='font-family: monospace;'>";
echo "=== AUSTRIAN SUPERMARKET INGREDIENTS ===\n\n";

// Delete existing
echo "Lösche bestehende Daten...\n";
$db->exec("DELETE FROM profile_ingredient_preferences");
$db->exec("DELETE FROM recipe_ingredients");
$db->exec("DELETE FROM ingredients");
echo "OK\n\n";

// Start transaction for speed
$db->beginTransaction();

// Ensure processed category exists
$stmt = $db->query("SELECT id FROM ingredient_categories WHERE name = 'processed'");
if (!$stmt->fetch()) {
    $db->exec("INSERT INTO ingredient_categories (name, name_de, icon, sort_order) VALUES ('processed', 'Verarbeitete Lebensmittel', '🥓', 2)");
}

// Get category IDs
$categories = [];
$stmt = $db->query("SELECT id, name FROM ingredient_categories");
while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
    $categories[$row['name']] = $row['id'];
}

// Real Austrian supermarket products
// Format: [name_de, calories, protein, carbs, fat, fiber, vegetarian, vegan, gluten_free, lactose_free, unit, price_per_100g]
$ingredients = [

    // ============ FLEISCH (roh, unverarbeitet - nur was es wirklich im Supermarkt gibt) ============
    'meat' => [
        ['Schweinsschnitzel', 121, 21, 0, 4, 0, 0, 0, 1, 1, 'g', 1.20],
        ['Schweinskarree', 142, 20, 0, 7, 0, 0, 0, 1, 1, 'g', 1.10],
        ['Schweinslungenbraten (Filet)', 104, 22, 0, 2, 0, 0, 0, 1, 1, 'g', 1.80],
        ['Schweinsbauch frisch', 518, 9, 0, 53, 0, 0, 0, 1, 1, 'g', 0.80],
        ['Schweinshaxe', 242, 19, 0, 18, 0, 0, 0, 1, 1, 'g', 0.60],
        ['Faschiertes gemischt', 212, 17, 0, 16, 0, 0, 0, 1, 1, 'g', 0.90],
        ['Faschiertes vom Rind', 176, 20, 0, 10, 0, 0, 0, 1, 1, 'g', 1.10],
        ['Rindsschnitzel', 121, 22, 0, 3, 0, 0, 0, 1, 1, 'g', 1.80],
        ['Beiried', 158, 22, 0, 8, 0, 0, 0, 1, 1, 'g', 2.50],
        ['Tafelspitz', 155, 22, 0, 7, 0, 0, 0, 1, 1, 'g', 1.60],
        ['Rindsgulasch (Wadschinken)', 128, 20, 0, 5, 0, 0, 0, 1, 1, 'g', 1.30],
        ['Rindsleber', 136, 21, 4, 4, 0, 0, 0, 1, 1, 'g', 0.70],
        ['Kalbsschnitzel', 110, 22, 0, 2, 0, 0, 0, 1, 1, 'g', 2.80],
    ],

    // ============ VERARBEITETE LEBENSMITTEL ============
    'processed' => [
        ['Frankfurter', 257, 12, 1, 23, 0, 0, 0, 1, 1, 'piece', 0.40],
        ['Käsekrainer', 320, 13, 1, 29, 0, 0, 0, 1, 1, 'piece', 0.50],
        ['Debreziner', 310, 12, 1, 28, 0, 0, 0, 1, 1, 'piece', 0.45],
        ['Burenwurst', 290, 11, 1, 27, 0, 0, 0, 1, 1, 'piece', 0.35],
        ['Leberkäse', 308, 12, 3, 28, 0, 0, 0, 1, 1, 'g', 1.20],
        ['Extrawurst', 285, 12, 1, 26, 0, 0, 0, 1, 1, 'g', 1.00],
        ['Krakauer', 295, 14, 1, 26, 0, 0, 0, 1, 1, 'g', 1.30],
        ['Knacker', 275, 13, 1, 24, 0, 0, 0, 1, 1, 'piece', 0.30],
        ['Blunzn (Blutwurst)', 379, 14, 1, 35, 0, 0, 0, 1, 1, 'g', 0.90],
        ['Leberwurst', 326, 13, 2, 30, 0, 0, 0, 1, 1, 'g', 1.10],
        ['Schinken gekocht', 107, 19, 1, 3, 0, 0, 0, 1, 1, 'g', 1.50],
        ['Räucherschinken', 145, 22, 0, 6, 0, 0, 0, 1, 1, 'g', 2.00],
        ['Speck (Bauchspeck)', 645, 9, 0, 68, 0, 0, 0, 1, 1, 'g', 1.30],
        ['Karreespeck', 250, 16, 0, 21, 0, 0, 0, 1, 1, 'g', 1.80],
        ['Geselchtes', 180, 20, 0, 11, 0, 0, 0, 1, 1, 'g', 1.40],
        ['Salami', 425, 20, 1, 38, 0, 0, 0, 1, 1, 'g', 1.60],
        ['Kantwurst', 350, 15, 1, 32, 0, 0, 0, 1, 1, 'g', 1.20],
        ['Bratlfettn/Verhackertes', 550, 8, 0, 58, 0, 0, 0, 1, 1, 'g', 1.00],
        ['Cordon Bleu (fertig)', 220, 18, 12, 12, 0, 0, 0, 0, 1, 'piece', 1.50],
        ['Schnitzel paniert (fertig)', 210, 16, 14, 10, 0, 0, 0, 0, 1, 'piece', 1.40],
        ['Chicken Nuggets (TK)', 250, 14, 18, 14, 1, 0, 0, 0, 1, 'g', 0.90],
        ['Putenaufschnitt', 105, 20, 1, 2, 0, 0, 0, 1, 1, 'g', 1.80],
        ['Hühneraufschnitt', 110, 19, 1, 3, 0, 0, 0, 1, 1, 'g', 1.70],
    ],

    // ============ GEFLÜGEL (roh, unverarbeitet) ============
    'poultry' => [
        ['Hühnerbrust', 165, 31, 0, 4, 0, 0, 0, 1, 1, 'g', 1.20],
        ['Hühnerkeule', 185, 18, 0, 12, 0, 0, 0, 1, 1, 'g', 0.70],
        ['Hühnerflügel', 203, 18, 0, 14, 0, 0, 0, 1, 1, 'g', 0.50],
        ['Ganzes Brathuhn', 215, 18, 0, 15, 0, 0, 0, 1, 1, 'g', 0.60],
        ['Putenbrust', 111, 24, 0, 1, 0, 0, 0, 1, 1, 'g', 1.30],
        ['Putenkeule', 144, 20, 0, 7, 0, 0, 0, 1, 1, 'g', 0.80],
        ['Putenfaschiertes', 150, 20, 0, 8, 0, 0, 0, 1, 1, 'g', 1.00],
    ],

    // ============ FISCH & MEERESFRÜCHTE ============
    'fish' => [
        ['Lachsfilet', 208, 20, 0, 13, 0, 0, 0, 1, 1, 'g', 2.50],
        ['Räucherlachs', 180, 25, 0, 9, 0, 0, 0, 1, 1, 'g', 3.50],
        ['Forellenfilet', 148, 21, 0, 7, 0, 0, 0, 1, 1, 'g', 2.00],
        ['Thunfisch (Dose)', 116, 26, 0, 1, 0, 0, 0, 1, 1, 'g', 1.80],
        ['Pangasiusfilet', 90, 18, 0, 2, 0, 0, 0, 1, 1, 'g', 1.00],
        ['Kabeljau/Dorsch', 82, 18, 0, 1, 0, 0, 0, 1, 1, 'g', 2.20],
        ['Tiefkühl-Fischstäbchen', 200, 12, 17, 10, 1, 0, 0, 0, 1, 'g', 0.80],
        ['Garnelen/Shrimps', 99, 21, 0, 1, 0, 0, 0, 1, 1, 'g', 2.50],
        ['Muscheln', 86, 12, 4, 2, 0, 0, 0, 1, 1, 'g', 1.50],
        ['Calamari', 92, 18, 3, 1, 0, 0, 0, 1, 1, 'g', 1.80],
        ['Sardinen (Dose)', 208, 25, 0, 11, 0, 0, 0, 1, 1, 'g', 1.20],
        ['Makrele geräuchert', 305, 19, 0, 25, 0, 0, 0, 1, 1, 'g', 1.60],
    ],

    // ============ MILCHPRODUKTE ============
    'dairy' => [
        ['Vollmilch', 64, 3, 5, 4, 0, 1, 0, 1, 0, 'ml', 0.12],
        ['Leichtmilch', 47, 3, 5, 2, 0, 1, 0, 1, 0, 'ml', 0.12],
        ['Schlagobers', 310, 2, 3, 32, 0, 1, 0, 1, 0, 'ml', 0.60],
        ['Sauerrahm', 170, 3, 4, 15, 0, 1, 0, 1, 0, 'g', 0.50],
        ['Creme fraiche', 292, 2, 3, 30, 0, 1, 0, 1, 0, 'g', 0.80],
        ['Topfen mager', 73, 13, 4, 0, 0, 1, 0, 1, 0, 'g', 0.40],
        ['Topfen 20%', 113, 10, 3, 7, 0, 1, 0, 1, 0, 'g', 0.50],
        ['Naturjoghurt', 65, 4, 5, 3, 0, 1, 0, 1, 0, 'g', 0.25],
        ['Griechisches Joghurt', 115, 5, 4, 9, 0, 1, 0, 1, 0, 'g', 0.50],
        ['Fruchtjoghurt', 95, 3, 14, 3, 0, 1, 0, 1, 0, 'g', 0.30],
        ['Buttermilch', 38, 3, 4, 1, 0, 1, 0, 1, 0, 'ml', 0.15],
        ['Butter', 741, 1, 0, 83, 0, 1, 0, 1, 0, 'g', 1.00],
        ['Gouda', 356, 25, 0, 28, 0, 1, 0, 1, 0, 'g', 1.00],
        ['Emmentaler', 380, 29, 0, 29, 0, 1, 0, 1, 0, 'g', 1.20],
        ['Mozzarella', 280, 22, 2, 21, 0, 1, 0, 1, 0, 'g', 0.80],
        ['Parmesan', 431, 38, 4, 29, 0, 1, 0, 1, 0, 'g', 2.00],
        ['Feta', 264, 14, 4, 21, 0, 1, 0, 1, 0, 'g', 1.20],
        ['Frischkäse', 270, 6, 3, 26, 0, 1, 0, 1, 0, 'g', 0.90],
        ['Bergkäse', 400, 28, 0, 32, 0, 1, 0, 1, 0, 'g', 1.50],
        ['Mascarpone', 429, 4, 3, 44, 0, 1, 0, 1, 0, 'g', 1.20],
        ['Cottage Cheese', 98, 11, 3, 4, 0, 1, 0, 1, 0, 'g', 0.60],
    ],

    // ============ EIER ============
    'eggs' => [
        ['Hühnerei (Größe M)', 155, 13, 1, 11, 0, 1, 0, 1, 1, 'piece', 0.30],
        ['Hühnerei (Größe L)', 155, 13, 1, 11, 0, 1, 0, 1, 1, 'piece', 0.35],
        ['Freilandeier', 155, 13, 1, 11, 0, 1, 0, 1, 1, 'piece', 0.45],
        ['Bio-Eier', 155, 13, 1, 11, 0, 1, 0, 1, 1, 'piece', 0.50],
        ['Wachteleier', 158, 13, 0, 11, 0, 1, 0, 1, 1, 'piece', 0.40],
    ],

    // ============ GEMÜSE ============
    'vegetables' => [
        ['Erdäpfel festkochend', 77, 2, 17, 0, 2, 1, 1, 1, 1, 'g', 0.15],
        ['Erdäpfel mehlig', 77, 2, 17, 0, 2, 1, 1, 1, 1, 'g', 0.15],
        ['Paradeiser', 18, 1, 3, 0, 1, 1, 1, 1, 1, 'g', 0.30],
        ['Cocktailparadeiser', 22, 1, 4, 0, 1, 1, 1, 1, 1, 'g', 0.60],
        ['Gurken', 12, 1, 2, 0, 0, 1, 1, 1, 1, 'piece', 0.15],
        ['Paprika grün', 20, 1, 4, 0, 1, 1, 1, 1, 1, 'piece', 0.40],
        ['Paprika rot', 31, 1, 6, 0, 2, 1, 1, 1, 1, 'piece', 0.45],
        ['Paprika gelb', 27, 1, 5, 0, 1, 1, 1, 1, 1, 'piece', 0.45],
        ['Zwiebel', 40, 1, 9, 0, 2, 1, 1, 1, 1, 'g', 0.15],
        ['Knoblauch', 149, 6, 33, 0, 2, 1, 1, 1, 1, 'g', 0.80],
        ['Karotten', 41, 1, 10, 0, 3, 1, 1, 1, 1, 'g', 0.15],
        ['Zucchini', 17, 1, 3, 0, 1, 1, 1, 1, 1, 'piece', 0.30],
        ['Melanzani (Aubergine)', 25, 1, 6, 0, 3, 1, 1, 1, 1, 'piece', 0.40],
        ['Karfiol (Blumenkohl)', 25, 2, 5, 0, 2, 1, 1, 1, 1, 'g', 0.30],
        ['Brokkoli', 34, 3, 7, 0, 3, 1, 1, 1, 1, 'g', 0.35],
        ['Kohlsprossen', 43, 3, 9, 0, 4, 1, 1, 1, 1, 'g', 0.50],
        ['Weißkraut', 25, 1, 6, 0, 2, 1, 1, 1, 1, 'g', 0.12],
        ['Rotkraut', 31, 1, 7, 0, 2, 1, 1, 1, 1, 'g', 0.15],
        ['Sauerkraut', 19, 1, 4, 0, 3, 1, 1, 1, 1, 'g', 0.25],
        ['Kohlrabi', 27, 2, 6, 0, 2, 1, 1, 1, 1, 'piece', 0.35],
        ['Lauch (Porree)', 31, 2, 6, 0, 2, 1, 1, 1, 1, 'piece', 0.40],
        ['Sellerie', 18, 1, 3, 0, 2, 1, 1, 1, 1, 'g', 0.35],
        ['Spinat', 23, 3, 4, 0, 2, 1, 1, 1, 1, 'g', 0.50],
        ['Vogerlsalat (Feldsalat)', 14, 2, 2, 0, 2, 1, 1, 1, 1, 'g', 1.20],
        ['Eisbergsalat', 14, 1, 2, 0, 1, 1, 1, 1, 1, 'piece', 0.15],
        ['Häuptelsalat', 14, 1, 2, 0, 1, 1, 1, 1, 1, 'piece', 0.20],
        ['Rucola', 25, 3, 4, 0, 2, 1, 1, 1, 1, 'g', 0.90],
        ['Champignons', 22, 3, 3, 0, 1, 1, 1, 1, 1, 'g', 0.50],
        ['Erbsen (TK)', 81, 5, 14, 0, 5, 1, 1, 1, 1, 'g', 0.30],
        ['Fisolen (grüne Bohnen)', 31, 2, 7, 0, 3, 1, 1, 1, 1, 'g', 0.40],
        ['Mais (Dose)', 93, 3, 19, 1, 2, 1, 1, 1, 1, 'g', 0.35],
        ['Kürbis (Hokkaido)', 63, 1, 12, 0, 1, 1, 1, 1, 1, 'g', 0.30],
        ['Süßkartoffel', 86, 2, 20, 0, 3, 1, 1, 1, 1, 'g', 0.35],
        ['Rote Rübe', 43, 2, 10, 0, 3, 1, 1, 1, 1, 'g', 0.25],
        ['Fenchel', 31, 1, 7, 0, 3, 1, 1, 1, 1, 'piece', 0.50],
        ['Spargel weiß', 20, 2, 4, 0, 2, 1, 1, 1, 1, 'g', 1.50],
        ['Spargel grün', 20, 2, 4, 0, 2, 1, 1, 1, 1, 'g', 1.20],
        ['Radieschen', 16, 1, 3, 0, 2, 1, 1, 1, 1, 'g', 0.40],
        ['Chinakohl', 13, 1, 2, 0, 1, 1, 1, 1, 1, 'g', 0.25],
        ['Kraut (Wirsing)', 27, 2, 5, 0, 3, 1, 1, 1, 1, 'g', 0.25],
    ],

    // ============ OBST ============
    'fruits' => [
        ['Apfel', 52, 0, 14, 0, 2, 1, 1, 1, 1, 'piece', 0.30],
        ['Birne', 57, 0, 15, 0, 3, 1, 1, 1, 1, 'piece', 0.40],
        ['Banane', 89, 1, 23, 0, 3, 1, 1, 1, 1, 'piece', 0.20],
        ['Orange', 47, 1, 12, 0, 2, 1, 1, 1, 1, 'piece', 0.35],
        ['Mandarine', 53, 1, 13, 0, 2, 1, 1, 1, 1, 'piece', 0.25],
        ['Zitrone', 29, 1, 9, 0, 3, 1, 1, 1, 1, 'piece', 0.30],
        ['Limette', 30, 1, 10, 0, 3, 1, 1, 1, 1, 'piece', 0.35],
        ['Grapefruit', 42, 1, 11, 0, 2, 1, 1, 1, 1, 'piece', 0.60],
        ['Erdbeeren', 32, 1, 8, 0, 2, 1, 1, 1, 1, 'g', 0.80],
        ['Himbeeren', 52, 1, 12, 0, 6, 1, 1, 1, 1, 'g', 1.50],
        ['Heidelbeeren', 57, 1, 14, 0, 2, 1, 1, 1, 1, 'g', 1.20],
        ['Weintrauben', 69, 1, 18, 0, 1, 1, 1, 1, 1, 'g', 0.40],
        ['Kirschen', 63, 1, 16, 0, 2, 1, 1, 1, 1, 'g', 0.80],
        ['Pfirsich', 39, 1, 10, 0, 2, 1, 1, 1, 1, 'piece', 0.50],
        ['Nektarine', 44, 1, 11, 0, 2, 1, 1, 1, 1, 'piece', 0.50],
        ['Marille (Aprikose)', 48, 1, 11, 0, 2, 1, 1, 1, 1, 'piece', 0.60],
        ['Zwetschken (Pflaumen)', 46, 1, 11, 0, 1, 1, 1, 1, 1, 'g', 0.40],
        ['Melone (Wassermelone)', 30, 1, 8, 0, 0, 1, 1, 1, 1, 'g', 0.20],
        ['Honigmelone', 36, 1, 9, 0, 1, 1, 1, 1, 1, 'g', 0.30],
        ['Ananas', 50, 1, 13, 0, 1, 1, 1, 1, 1, 'g', 0.30],
        ['Mango', 60, 1, 15, 0, 2, 1, 1, 1, 1, 'piece', 0.50],
        ['Kiwi', 61, 1, 15, 0, 3, 1, 1, 1, 1, 'piece', 0.30],
        ['Avocado', 160, 2, 9, 15, 7, 1, 1, 1, 1, 'piece', 0.80],
        ['Granatapfel', 83, 2, 19, 1, 4, 1, 1, 1, 1, 'piece', 0.70],
    ],

    // ============ GETREIDE & BROT ============
    'grains' => [
        ['Semmel/Kaisersemmel', 280, 9, 55, 2, 2, 1, 0, 0, 1, 'piece', 0.25],
        ['Vollkornsemmel', 250, 10, 48, 3, 6, 1, 0, 0, 1, 'piece', 0.35],
        ['Toastbrot', 265, 9, 49, 4, 2, 1, 0, 0, 1, 'g', 0.30],
        ['Vollkorntoast', 247, 10, 45, 4, 7, 1, 0, 0, 1, 'g', 0.35],
        ['Schwarzbrot', 212, 7, 43, 1, 6, 1, 0, 0, 1, 'g', 0.35],
        ['Bauernbrot', 230, 8, 46, 1, 4, 1, 0, 0, 1, 'g', 0.40],
        ['Ciabatta', 271, 9, 52, 3, 2, 1, 0, 0, 1, 'g', 0.50],
        ['Baguette', 274, 9, 55, 1, 2, 1, 0, 0, 1, 'g', 0.45],
        ['Weckerl', 280, 9, 55, 2, 2, 1, 0, 0, 1, 'piece', 0.20],
        ['Kornspitz', 268, 10, 50, 4, 5, 1, 0, 0, 1, 'piece', 0.40],
        ['Laugenstangerl', 290, 9, 54, 5, 2, 1, 0, 0, 1, 'piece', 0.45],
        ['Knäckebrot', 366, 10, 72, 2, 15, 1, 0, 0, 1, 'g', 0.60],
        ['Haferflocken', 389, 17, 66, 7, 10, 1, 0, 1, 1, 'g', 0.25],
        ['Müsli', 375, 10, 65, 8, 8, 1, 0, 0, 1, 'g', 0.40],
        ['Cornflakes', 378, 7, 84, 1, 3, 1, 0, 1, 1, 'g', 0.35],
        ['Mehl glatt', 364, 10, 76, 1, 3, 1, 0, 0, 1, 'g', 0.10],
        ['Mehl griffig', 364, 10, 76, 1, 3, 1, 0, 0, 1, 'g', 0.12],
        ['Vollkornmehl', 340, 13, 72, 2, 10, 1, 0, 0, 1, 'g', 0.20],
        ['Grieß', 358, 11, 76, 1, 3, 1, 0, 0, 1, 'g', 0.15],
        ['Couscous', 376, 13, 77, 1, 5, 1, 0, 0, 1, 'g', 0.30],
        ['Polenta', 362, 8, 79, 1, 2, 1, 0, 1, 1, 'g', 0.25],
        ['Quinoa', 368, 14, 64, 6, 7, 1, 1, 1, 1, 'g', 0.80],
    ],

    // ============ PASTA & NUDELN ============
    'pasta' => [
        ['Spaghetti', 371, 13, 75, 2, 3, 1, 0, 0, 1, 'g', 0.25],
        ['Penne', 371, 13, 75, 2, 3, 1, 0, 0, 1, 'g', 0.25],
        ['Fusilli', 371, 13, 75, 2, 3, 1, 0, 0, 1, 'g', 0.25],
        ['Farfalle', 371, 13, 75, 2, 3, 1, 0, 0, 1, 'g', 0.28],
        ['Rigatoni', 371, 13, 75, 2, 3, 1, 0, 0, 1, 'g', 0.25],
        ['Tagliatelle', 371, 13, 75, 2, 3, 1, 0, 0, 1, 'g', 0.35],
        ['Lasagneblätter', 371, 13, 75, 2, 3, 1, 0, 0, 1, 'g', 0.40],
        ['Vollkornnudeln', 348, 14, 68, 3, 8, 1, 0, 0, 1, 'g', 0.35],
        ['Tortellini', 291, 11, 47, 6, 2, 1, 0, 0, 1, 'g', 0.80],
        ['Ravioli', 280, 10, 45, 7, 2, 1, 0, 0, 1, 'g', 0.85],
        ['Gnocchi', 133, 3, 28, 1, 2, 1, 0, 0, 1, 'g', 0.60],
        ['Spätzle', 156, 5, 28, 3, 1, 1, 0, 0, 1, 'g', 0.50],
        ['Fleckerl', 371, 13, 75, 2, 3, 1, 0, 0, 1, 'g', 0.30],
        ['Hörnchen', 371, 13, 75, 2, 3, 1, 0, 0, 1, 'g', 0.25],
        ['Suppennudeln', 371, 13, 75, 2, 3, 1, 0, 0, 1, 'g', 0.30],
    ],

    // ============ REIS ============
    'rice' => [
        ['Langkornreis', 360, 7, 79, 1, 1, 1, 1, 1, 1, 'g', 0.20],
        ['Basmatireis', 354, 8, 77, 1, 2, 1, 1, 1, 1, 'g', 0.30],
        ['Jasminreis', 356, 7, 79, 0, 0, 1, 1, 1, 1, 'g', 0.30],
        ['Risottoreis (Arborio)', 358, 7, 79, 1, 1, 1, 1, 1, 1, 'g', 0.40],
        ['Vollkornreis', 362, 8, 76, 3, 4, 1, 1, 1, 1, 'g', 0.35],
        ['Kochbeutelreis', 360, 7, 79, 1, 1, 1, 1, 1, 1, 'g', 0.25],
        ['Milchreis', 360, 7, 79, 1, 1, 1, 1, 1, 1, 'g', 0.25],
    ],

    // ============ HÜLSENFRÜCHTE ============
    'legumes' => [
        ['Linsen rot', 358, 24, 60, 1, 11, 1, 1, 1, 1, 'g', 0.40],
        ['Linsen braun', 352, 25, 60, 1, 11, 1, 1, 1, 1, 'g', 0.35],
        ['Kichererbsen (Dose)', 139, 9, 22, 3, 6, 1, 1, 1, 1, 'g', 0.30],
        ['Kidneybohnen (Dose)', 127, 9, 22, 0, 6, 1, 1, 1, 1, 'g', 0.25],
        ['Weiße Bohnen (Dose)', 114, 7, 21, 0, 6, 1, 1, 1, 1, 'g', 0.25],
        ['Baked Beans', 105, 5, 18, 1, 4, 1, 1, 1, 1, 'g', 0.30],
        ['Tofu natur', 144, 15, 3, 8, 1, 1, 1, 1, 1, 'g', 0.80],
        ['Räuchertofu', 176, 17, 2, 11, 1, 1, 1, 1, 1, 'g', 1.00],
    ],

    // ============ NÜSSE & SAMEN ============
    'nuts' => [
        ['Walnüsse', 654, 15, 14, 65, 7, 1, 1, 1, 1, 'g', 1.50],
        ['Haselnüsse', 628, 15, 17, 61, 10, 1, 1, 1, 1, 'g', 1.20],
        ['Mandeln', 579, 21, 22, 50, 12, 1, 1, 1, 1, 'g', 1.40],
        ['Cashewkerne', 553, 18, 30, 44, 3, 1, 1, 1, 1, 'g', 1.60],
        ['Erdnüsse', 567, 26, 16, 49, 8, 1, 1, 1, 1, 'g', 0.70],
        ['Pistazien', 560, 20, 28, 45, 10, 1, 1, 1, 1, 'g', 2.00],
        ['Kürbiskerne', 559, 30, 11, 49, 6, 1, 1, 1, 1, 'g', 1.20],
        ['Sonnenblumenkerne', 584, 21, 20, 51, 9, 1, 1, 1, 1, 'g', 0.60],
        ['Leinsamen', 534, 18, 29, 42, 27, 1, 1, 1, 1, 'g', 0.50],
        ['Chiasamen', 486, 17, 42, 31, 34, 1, 1, 1, 1, 'g', 1.50],
        ['Sesam', 573, 18, 23, 50, 12, 1, 1, 1, 1, 'g', 0.80],
        ['Pinienkerne', 673, 14, 13, 68, 4, 1, 1, 1, 1, 'g', 4.00],
        ['Studentenfutter', 500, 14, 40, 32, 4, 1, 1, 1, 1, 'g', 1.00],
    ],

    // ============ ÖLE & FETTE ============
    'oils' => [
        ['Olivenöl', 884, 0, 0, 100, 0, 1, 1, 1, 1, 'ml', 0.80],
        ['Sonnenblumenöl', 884, 0, 0, 100, 0, 1, 1, 1, 1, 'ml', 0.25],
        ['Rapsöl', 884, 0, 0, 100, 0, 1, 1, 1, 1, 'ml', 0.30],
        ['Kürbiskernöl', 884, 0, 0, 100, 0, 1, 1, 1, 1, 'ml', 2.50],
        ['Kokosöl', 862, 0, 0, 100, 0, 1, 1, 1, 1, 'ml', 1.20],
        ['Butter', 741, 1, 0, 83, 0, 1, 0, 1, 0, 'g', 1.00],
        ['Margarine', 717, 0, 1, 80, 0, 1, 1, 1, 1, 'g', 0.50],
        ['Butterschmalz', 895, 0, 0, 99, 0, 1, 0, 1, 1, 'g', 1.20],
        ['Schweineschmalz', 902, 0, 0, 100, 0, 0, 0, 1, 1, 'g', 0.60],
    ],
];

$insertStmt = $db->prepare("INSERT INTO ingredients
    (category_id, name, name_de, calories_per_100g, protein_per_100g, carbs_per_100g, fat_per_100g, fiber_per_100g,
     is_vegetarian, is_vegan, is_gluten_free, is_lactose_free, default_unit, avg_price_per_unit,
     contains_gluten, contains_lactose, contains_nuts, contains_soy, contains_eggs, contains_fish, contains_shellfish)
    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");

// Allergen defaults per category
$categoryAllergens = [
    'meat' => ['gluten' => 0, 'lactose' => 0, 'nuts' => 0, 'soy' => 0, 'eggs' => 0, 'fish' => 0, 'shellfish' => 0],
    'processed' => ['gluten' => 0, 'lactose' => 0, 'nuts' => 0, 'soy' => 0, 'eggs' => 0, 'fish' => 0, 'shellfish' => 0],
    'poultry' => ['gluten' => 0, 'lactose' => 0, 'nuts' => 0, 'soy' => 0, 'eggs' => 0, 'fish' => 0, 'shellfish' => 0],
    'fish' => ['gluten' => 0, 'lactose' => 0, 'nuts' => 0, 'soy' => 0, 'eggs' => 0, 'fish' => 1, 'shellfish' => 0],
    'dairy' => ['gluten' => 0, 'lactose' => 1, 'nuts' => 0, 'soy' => 0, 'eggs' => 0, 'fish' => 0, 'shellfish' => 0],
    'eggs' => ['gluten' => 0, 'lactose' => 0, 'nuts' => 0, 'soy' => 0, 'eggs' => 1, 'fish' => 0, 'shellfish' => 0],
    'vegetables' => ['gluten' => 0, 'lactose' => 0, 'nuts' => 0, 'soy' => 0, 'eggs' => 0, 'fish' => 0, 'shellfish' => 0],
    'fruits' => ['gluten' => 0, 'lactose' => 0, 'nuts' => 0, 'soy' => 0, 'eggs' => 0, 'fish' => 0, 'shellfish' => 0],
    'grains' => ['gluten' => 1, 'lactose' => 0, 'nuts' => 0, 'soy' => 0, 'eggs' => 0, 'fish' => 0, 'shellfish' => 0],
    'pasta' => ['gluten' => 1, 'lactose' => 0, 'nuts' => 0, 'soy' => 0, 'eggs' => 0, 'fish' => 0, 'shellfish' => 0],
    'rice' => ['gluten' => 0, 'lactose' => 0, 'nuts' => 0, 'soy' => 0, 'eggs' => 0, 'fish' => 0, 'shellfish' => 0],
    'legumes' => ['gluten' => 0, 'lactose' => 0, 'nuts' => 0, 'soy' => 0, 'eggs' => 0, 'fish' => 0, 'shellfish' => 0],
    'nuts' => ['gluten' => 0, 'lactose' => 0, 'nuts' => 1, 'soy' => 0, 'eggs' => 0, 'fish' => 0, 'shellfish' => 0],
    'oils' => ['gluten' => 0, 'lactose' => 0, 'nuts' => 0, 'soy' => 0, 'eggs' => 0, 'fish' => 0, 'shellfish' => 0],
];

// Special allergen overrides for specific products
$specialAllergens = [
    'Garnelen/Shrimps' => ['shellfish' => 1],
    'Muscheln' => ['shellfish' => 1],
    'Calamari' => ['shellfish' => 1],
    'Tofu natur' => ['soy' => 1],
    'Räuchertofu' => ['soy' => 1],
    'Erdnüsse' => ['nuts' => 0, 'peanuts' => 1], // Erdnüsse sind Hülsenfrüchte, keine Nüsse
    'Haferflocken' => ['gluten' => 1], // Hafer enthält Gluten (oder kann kontaminiert sein)
    'Polenta' => ['gluten' => 0], // Maisgrieß ist glutenfrei
    'Quinoa' => ['gluten' => 0], // Quinoa ist glutenfrei
];

$totalInserted = 0;

foreach ($ingredients as $categoryName => $items) {
    if (!isset($categories[$categoryName])) {
        echo "WARNING: Category '$categoryName' not found!\n";
        continue;
    }

    $catId = $categories[$categoryName];
    $defaultAllergens = $categoryAllergens[$categoryName] ?? ['gluten' => 0, 'lactose' => 0, 'nuts' => 0, 'soy' => 0, 'eggs' => 0, 'fish' => 0, 'shellfish' => 0];
    echo "=== $categoryName ===\n";

    foreach ($items as $item) {
        // Get allergens for this item
        $allergens = $defaultAllergens;
        if (isset($specialAllergens[$item[0]])) {
            $allergens = array_merge($allergens, $specialAllergens[$item[0]]);
        }

        try {
            $insertStmt->execute([
                $catId,
                $item[0], // name (same as name_de for now)
                $item[0], // name_de
                $item[1], // calories
                $item[2], // protein
                $item[3], // carbs
                $item[4], // fat
                $item[5], // fiber
                $item[6], // vegetarian
                $item[7], // vegan
                $item[8], // gluten_free
                $item[9], // lactose_free
                $item[10], // unit
                $item[11], // price_per_100g
                // Allergens
                $allergens['gluten'],
                $allergens['lactose'],
                $allergens['nuts'],
                $allergens['soy'],
                $allergens['eggs'],
                $allergens['fish'],
                $allergens['shellfish'],
            ]);
            echo "  + {$item[0]}\n";
            $totalInserted++;
        } catch (Exception $e) {
            echo "  ERROR: {$item[0]} - " . $e->getMessage() . "\n";
        }
    }
    echo "\n";
}

// Commit transaction
$db->commit();

echo "=== COMPLETE ===\n";
echo "Total ingredients inserted: $totalInserted\n\n";

// Summary
echo "=== SUMMARY ===\n";
$stmt = $db->query("
    SELECT ic.name_de, COUNT(i.id) as count
    FROM ingredient_categories ic
    LEFT JOIN ingredients i ON i.category_id = ic.id
    GROUP BY ic.id
    ORDER BY ic.sort_order
");
while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
    echo "{$row['name_de']}: {$row['count']}\n";
}

echo "\nDelete this file after running!\n";
echo "</pre>";
