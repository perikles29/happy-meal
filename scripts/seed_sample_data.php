<?php

declare(strict_types=1);

/**
 * Seed Sample Data
 *
 * Run this script to add sample ingredients and recipes:
 * php scripts/seed_sample_data.php
 */

require __DIR__ . '/../vendor/autoload.php';

$config = require __DIR__ . '/../config/config.php';
if (file_exists(__DIR__ . '/../config/config.local.php')) {
    $localConfig = require __DIR__ . '/../config/config.local.php';
    $config = array_replace_recursive($config, $localConfig);
}

$dbPath = $config['database']['path'];
$db = new PDO('sqlite:' . $dbPath);
$db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$db->exec('PRAGMA foreign_keys = ON');

echo "=== Seeding Sample Data ===\n\n";

// Sample Ingredients
$ingredients = [
    // Fleisch (1)
    ['Rindfleisch', 'meat', 250, 26, 0, 17, 12.99],
    ['Schweinefleisch', 'meat', 242, 27, 0, 14, 9.99],
    ['Hackfleisch gemischt', 'meat', 212, 19, 0, 15, 8.99],

    // Geflügel (2)
    ['Hähnchenbrustfilet', 'poultry', 165, 31, 0, 3.6, 11.99],
    ['Putenbrust', 'poultry', 135, 30, 0, 1, 12.99],
    ['Hähnchenschenkel', 'poultry', 209, 26, 0, 11, 7.99],

    // Fisch (3)
    ['Lachs', 'fish', 208, 20, 0, 13, 19.99],
    ['Thunfisch (Dose)', 'fish', 116, 26, 0, 1, 3.99],
    ['Garnelen', 'fish', 99, 24, 0, 0.3, 14.99],

    // Milchprodukte (4)
    ['Vollmilch', 'dairy', 64, 3.3, 4.7, 3.5, 1.19],
    ['Butter', 'dairy', 741, 0.6, 0.6, 83, 2.49],
    ['Sahne', 'dairy', 310, 2.4, 3.1, 31, 1.29],
    ['Parmesan', 'dairy', 392, 36, 0, 28, 4.99],
    ['Mozzarella', 'dairy', 280, 22, 2.2, 21, 2.49],
    ['Joghurt', 'dairy', 63, 5.7, 4.7, 3.5, 0.89],
    ['Frischkäse', 'dairy', 342, 6, 4, 34, 1.99],

    // Eier (5)
    ['Eier', 'eggs', 155, 13, 1.1, 11, 2.99],

    // Gemüse (6)
    ['Tomaten', 'vegetables', 18, 0.9, 3.9, 0.2, 2.99],
    ['Zwiebeln', 'vegetables', 40, 1.1, 9.3, 0.1, 1.49],
    ['Knoblauch', 'vegetables', 149, 6.4, 33, 0.5, 0.99],
    ['Paprika', 'vegetables', 31, 1, 6, 0.3, 2.99],
    ['Karotten', 'vegetables', 41, 0.9, 10, 0.2, 1.29],
    ['Brokkoli', 'vegetables', 34, 2.8, 7, 0.4, 2.49],
    ['Spinat', 'vegetables', 23, 2.9, 3.6, 0.4, 1.99],
    ['Zucchini', 'vegetables', 17, 1.2, 3.1, 0.3, 1.99],
    ['Champignons', 'vegetables', 22, 3.1, 3.3, 0.3, 2.29],
    ['Salat', 'vegetables', 15, 1.4, 2.9, 0.2, 0.99],
    ['Gurke', 'vegetables', 16, 0.7, 3.6, 0.1, 0.79],

    // Obst (7)
    ['Äpfel', 'fruits', 52, 0.3, 14, 0.2, 2.49],
    ['Bananen', 'fruits', 89, 1.1, 23, 0.3, 1.49],
    ['Zitronen', 'fruits', 29, 1.1, 9.3, 0.3, 0.49],

    // Getreide (8)
    ['Mehl', 'grains', 364, 10, 76, 1, 0.99],
    ['Haferflocken', 'grains', 389, 17, 66, 7, 1.49],
    ['Brot', 'grains', 265, 9, 49, 3.2, 2.29],
    ['Brötchen', 'grains', 274, 8.4, 54, 2.3, 0.35],

    // Pasta (9)
    ['Spaghetti', 'pasta', 371, 13, 75, 1.5, 1.29],
    ['Penne', 'pasta', 371, 13, 75, 1.5, 1.29],
    ['Lasagneplatten', 'pasta', 355, 13, 70, 2, 2.49],

    // Reis (10)
    ['Basmatireis', 'rice', 350, 7.1, 78, 0.6, 2.99],
    ['Langkornreis', 'rice', 365, 7.1, 80, 0.7, 1.99],

    // Hülsenfrüchte (11)
    ['Kidneybohnen', 'legumes', 127, 8.7, 23, 0.5, 1.49],
    ['Linsen', 'legumes', 352, 24, 60, 1.1, 2.29],
    ['Kichererbsen', 'legumes', 164, 8.9, 27, 2.6, 1.79],

    // Nüsse (12)
    ['Walnüsse', 'nuts', 654, 15, 14, 65, 4.99],
    ['Mandeln', 'nuts', 579, 21, 22, 50, 3.99],

    // Öle (13)
    ['Olivenöl', 'oils', 884, 0, 0, 100, 5.99],
    ['Sonnenblumenöl', 'oils', 884, 0, 0, 100, 2.49],

    // Gewürze (14)
    ['Salz', 'spices', 0, 0, 0, 0, 0.49],
    ['Pfeffer', 'spices', 251, 10, 64, 3.3, 1.99],
    ['Paprikapulver', 'spices', 282, 14, 54, 13, 1.99],
    ['Oregano', 'spices', 265, 9, 69, 4.3, 1.49],
    ['Basilikum', 'spices', 23, 3.2, 2.7, 0.6, 1.99],
    ['Curry', 'spices', 325, 13, 58, 14, 2.49],
    ['Zimt', 'spices', 247, 4, 81, 1.2, 1.99],

    // Saucen (15)
    ['Tomatenmark', 'sauces', 82, 4.3, 19, 0.5, 0.99],
    ['Passierte Tomaten', 'sauces', 32, 1.2, 7, 0.2, 0.79],
    ['Sojasauce', 'sauces', 53, 8.1, 4.9, 0, 2.49],
    ['Senf', 'sauces', 66, 4.4, 5.3, 3.3, 0.99],
    ['Ketchup', 'sauces', 112, 1.2, 28, 0.1, 1.29],
];

// Get category IDs
$categories = [];
$stmt = $db->query("SELECT id, name FROM ingredient_categories");
while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
    $categories[$row['name']] = $row['id'];
}

$insertIngredient = $db->prepare("
    INSERT OR IGNORE INTO ingredients
    (name, name_de, category_id, calories_per_100g, protein_per_100g, carbs_per_100g, fat_per_100g, avg_price_per_unit, is_active)
    VALUES (:name, :name_de, :category_id, :calories, :protein, :carbs, :fat, :price, 1)
");

$ingredientCount = 0;
foreach ($ingredients as $ing) {
    $name = strtolower(str_replace([' ', 'ä', 'ö', 'ü', 'ß'], ['_', 'ae', 'oe', 'ue', 'ss'], $ing[0]));
    $categoryId = $categories[$ing[1]] ?? 18; // 'other' fallback

    $insertIngredient->execute([
        'name' => $name,
        'name_de' => $ing[0],
        'category_id' => $categoryId,
        'calories' => $ing[2],
        'protein' => $ing[3],
        'carbs' => $ing[4],
        'fat' => $ing[5],
        'price' => $ing[6],
    ]);
    $ingredientCount++;
}

echo "Inserted {$ingredientCount} ingredients\n";

// Sample Recipes
$recipes = [
    [
        'name_de' => 'Spaghetti Bolognese',
        'description_de' => 'Klassisches italienisches Pasta-Gericht mit Hackfleisch-Tomaten-Sauce',
        'meal_type' => 'dinner',
        'prep_time_min' => 15,
        'cook_time_min' => 30,
        'difficulty' => 'easy',
        'base_servings' => 4,
        'calories_per_serving' => 650,
        'protein_per_serving' => 28,
        'carbs_per_serving' => 75,
        'fat_per_serving' => 22,
        'instructions' => '1. Zwiebeln und Knoblauch würfeln und in Öl anbraten\n2. Hackfleisch dazugeben und krümelig braten\n3. Tomaten und Tomatenmark hinzufügen\n4. 20 Minuten köcheln lassen, würzen\n5. Spaghetti nach Packungsanleitung kochen\n6. Sauce über die Pasta geben und mit Parmesan servieren',
        'is_vegetarian' => 0,
        'is_family_friendly' => 1,
        'ingredients' => [
            ['Spaghetti', 400, 'g', 'side'],
            ['Hackfleisch gemischt', 500, 'g', 'main'],
            ['Passierte Tomaten', 400, 'g', 'sauce'],
            ['Tomatenmark', 30, 'g', 'sauce'],
            ['Zwiebeln', 100, 'g', 'main'],
            ['Knoblauch', 10, 'g', 'main'],
            ['Olivenöl', 30, 'ml', 'main'],
            ['Parmesan', 60, 'g', 'garnish'],
        ],
    ],
    [
        'name_de' => 'Hähnchen mit Reis und Gemüse',
        'description_de' => 'Gesundes, ausgewogenes Gericht mit saftigem Hähnchen',
        'meal_type' => 'dinner',
        'prep_time_min' => 20,
        'cook_time_min' => 35,
        'difficulty' => 'easy',
        'base_servings' => 4,
        'calories_per_serving' => 520,
        'protein_per_serving' => 38,
        'carbs_per_serving' => 55,
        'fat_per_serving' => 12,
        'instructions' => '1. Reis kochen\n2. Hähnchen in Streifen schneiden, würzen und anbraten\n3. Gemüse in mundgerechte Stücke schneiden und mitbraten\n4. Alles zusammen servieren',
        'is_vegetarian' => 0,
        'is_family_friendly' => 1,
        'ingredients' => [
            ['Hähnchenbrustfilet', 600, 'g', 'main'],
            ['Basmatireis', 320, 'g', 'side'],
            ['Brokkoli', 300, 'g', 'side'],
            ['Paprika', 200, 'g', 'side'],
            ['Karotten', 200, 'g', 'side'],
            ['Olivenöl', 30, 'ml', 'main'],
            ['Sojasauce', 40, 'ml', 'sauce'],
        ],
    ],
    [
        'name_de' => 'Gemüse-Curry mit Reis',
        'description_de' => 'Aromatisches vegetarisches Curry mit Kokosmilch',
        'meal_type' => 'dinner',
        'prep_time_min' => 15,
        'cook_time_min' => 25,
        'difficulty' => 'easy',
        'base_servings' => 4,
        'calories_per_serving' => 450,
        'protein_per_serving' => 12,
        'carbs_per_serving' => 60,
        'fat_per_serving' => 18,
        'instructions' => '1. Reis kochen\n2. Gemüse würfeln und in Öl anbraten\n3. Curry-Gewürz dazugeben\n4. Kokosmilch (oder Sahne) hinzufügen\n5. 15 Minuten köcheln lassen\n6. Mit Reis servieren',
        'is_vegetarian' => 1,
        'is_vegan' => 0,
        'is_family_friendly' => 1,
        'ingredients' => [
            ['Basmatireis', 320, 'g', 'side'],
            ['Zucchini', 300, 'g', 'main'],
            ['Paprika', 200, 'g', 'main'],
            ['Kichererbsen', 240, 'g', 'main'],
            ['Sahne', 200, 'ml', 'sauce'],
            ['Curry', 15, 'g', 'sauce'],
            ['Zwiebeln', 100, 'g', 'main'],
            ['Knoblauch', 10, 'g', 'main'],
        ],
    ],
    [
        'name_de' => 'Omelett mit Gemüse',
        'description_de' => 'Fluffiges Omelett gefüllt mit frischem Gemüse',
        'meal_type' => 'breakfast',
        'prep_time_min' => 5,
        'cook_time_min' => 10,
        'difficulty' => 'easy',
        'base_servings' => 2,
        'calories_per_serving' => 320,
        'protein_per_serving' => 20,
        'carbs_per_serving' => 8,
        'fat_per_serving' => 24,
        'instructions' => '1. Eier verquirlen und würzen\n2. Gemüse klein schneiden und kurz anbraten\n3. Eier dazugeben und stocken lassen\n4. Zusammenklappen und servieren',
        'is_vegetarian' => 1,
        'is_family_friendly' => 1,
        'ingredients' => [
            ['Eier', 180, 'g', 'main'],
            ['Paprika', 100, 'g', 'main'],
            ['Tomaten', 100, 'g', 'main'],
            ['Champignons', 80, 'g', 'main'],
            ['Butter', 20, 'g', 'main'],
        ],
    ],
    [
        'name_de' => 'Haferflocken mit Obst',
        'description_de' => 'Gesundes Frühstück mit Haferflocken und frischem Obst',
        'meal_type' => 'breakfast',
        'prep_time_min' => 5,
        'cook_time_min' => 5,
        'difficulty' => 'easy',
        'base_servings' => 2,
        'calories_per_serving' => 380,
        'protein_per_serving' => 12,
        'carbs_per_serving' => 65,
        'fat_per_serving' => 8,
        'instructions' => '1. Haferflocken mit Milch aufkochen\n2. Obst waschen und klein schneiden\n3. Haferflocken in Schüsseln füllen\n4. Mit Obst toppen und servieren',
        'is_vegetarian' => 1,
        'is_family_friendly' => 1,
        'ingredients' => [
            ['Haferflocken', 120, 'g', 'main'],
            ['Vollmilch', 400, 'ml', 'main'],
            ['Bananen', 150, 'g', 'side'],
            ['Äpfel', 150, 'g', 'side'],
            ['Walnüsse', 30, 'g', 'garnish'],
        ],
    ],
    [
        'name_de' => 'Großer Salat mit Hähnchen',
        'description_de' => 'Frischer Salat mit gegrilltem Hähnchen',
        'meal_type' => 'lunch',
        'prep_time_min' => 15,
        'cook_time_min' => 15,
        'difficulty' => 'easy',
        'base_servings' => 2,
        'calories_per_serving' => 380,
        'protein_per_serving' => 35,
        'carbs_per_serving' => 12,
        'fat_per_serving' => 22,
        'instructions' => '1. Hähnchen würzen und braten\n2. Salat waschen und zupfen\n3. Gemüse klein schneiden\n4. Dressing aus Öl und Zitrone machen\n5. Alles zusammen anrichten',
        'is_vegetarian' => 0,
        'is_family_friendly' => 1,
        'ingredients' => [
            ['Hähnchenbrustfilet', 300, 'g', 'main'],
            ['Salat', 200, 'g', 'main'],
            ['Tomaten', 150, 'g', 'main'],
            ['Gurke', 150, 'g', 'main'],
            ['Olivenöl', 30, 'ml', 'sauce'],
            ['Zitronen', 30, 'g', 'sauce'],
        ],
    ],
    [
        'name_de' => 'Lachs mit Kartoffeln',
        'description_de' => 'Gebratener Lachs mit Kartoffeln und Spinat',
        'meal_type' => 'dinner',
        'prep_time_min' => 15,
        'cook_time_min' => 30,
        'difficulty' => 'medium',
        'base_servings' => 4,
        'calories_per_serving' => 550,
        'protein_per_serving' => 32,
        'carbs_per_serving' => 40,
        'fat_per_serving' => 28,
        'instructions' => '1. Kartoffeln schälen und kochen\n2. Lachs würzen und in der Pfanne braten\n3. Spinat kurz in Butter anschwenken\n4. Mit Zitrone servieren',
        'is_vegetarian' => 0,
        'is_family_friendly' => 1,
        'ingredients' => [
            ['Lachs', 600, 'g', 'main'],
            ['Basmatireis', 400, 'g', 'side'],
            ['Spinat', 300, 'g', 'side'],
            ['Butter', 40, 'g', 'main'],
            ['Zitronen', 60, 'g', 'garnish'],
        ],
    ],
    [
        'name_de' => 'Pasta mit Tomaten-Mozzarella',
        'description_de' => 'Schnelle vegetarische Pasta Caprese',
        'meal_type' => 'lunch',
        'prep_time_min' => 10,
        'cook_time_min' => 15,
        'difficulty' => 'easy',
        'base_servings' => 4,
        'calories_per_serving' => 520,
        'protein_per_serving' => 18,
        'carbs_per_serving' => 70,
        'fat_per_serving' => 18,
        'instructions' => '1. Pasta kochen\n2. Tomaten würfeln, Mozzarella schneiden\n3. Alles mit Olivenöl und Basilikum mischen\n4. Mit Parmesan servieren',
        'is_vegetarian' => 1,
        'is_family_friendly' => 1,
        'ingredients' => [
            ['Penne', 400, 'g', 'main'],
            ['Tomaten', 400, 'g', 'main'],
            ['Mozzarella', 250, 'g', 'main'],
            ['Olivenöl', 40, 'ml', 'sauce'],
            ['Basilikum', 20, 'g', 'garnish'],
            ['Parmesan', 40, 'g', 'garnish'],
        ],
    ],
];

$insertRecipe = $db->prepare("
    INSERT INTO recipes
    (name, name_de, description_de, meal_type, prep_time_min, cook_time_min, total_time_min,
     difficulty, base_servings, calories_per_serving, protein_per_serving, carbs_per_serving,
     fat_per_serving, instructions, is_vegetarian, is_vegan, is_family_friendly, is_active, is_approved)
    VALUES
    (:name, :name_de, :description_de, :meal_type, :prep_time_min, :cook_time_min, :total_time_min,
     :difficulty, :base_servings, :calories_per_serving, :protein_per_serving, :carbs_per_serving,
     :fat_per_serving, :instructions, :is_vegetarian, :is_vegan, :is_family_friendly, 1, 1)
");

$insertRecipeIngredient = $db->prepare("
    INSERT INTO recipe_ingredients (recipe_id, ingredient_id, quantity, unit, component, sort_order)
    VALUES (:recipe_id, :ingredient_id, :quantity, :unit, :component, :sort_order)
");

$recipeCount = 0;
foreach ($recipes as $recipe) {
    $name = strtolower(str_replace([' ', 'ä', 'ö', 'ü', 'ß', '-'], ['_', 'ae', 'oe', 'ue', 'ss', '_'], $recipe['name_de']));

    $insertRecipe->execute([
        'name' => $name,
        'name_de' => $recipe['name_de'],
        'description_de' => $recipe['description_de'],
        'meal_type' => $recipe['meal_type'],
        'prep_time_min' => $recipe['prep_time_min'],
        'cook_time_min' => $recipe['cook_time_min'],
        'total_time_min' => $recipe['prep_time_min'] + $recipe['cook_time_min'],
        'difficulty' => $recipe['difficulty'],
        'base_servings' => $recipe['base_servings'],
        'calories_per_serving' => $recipe['calories_per_serving'],
        'protein_per_serving' => $recipe['protein_per_serving'],
        'carbs_per_serving' => $recipe['carbs_per_serving'],
        'fat_per_serving' => $recipe['fat_per_serving'],
        'instructions' => $recipe['instructions'],
        'is_vegetarian' => $recipe['is_vegetarian'] ?? 0,
        'is_vegan' => $recipe['is_vegan'] ?? 0,
        'is_family_friendly' => $recipe['is_family_friendly'] ?? 1,
    ]);

    $recipeId = $db->lastInsertId();

    // Add ingredients
    $sortOrder = 0;
    foreach ($recipe['ingredients'] as $ing) {
        // Find ingredient ID
        $stmt = $db->prepare("SELECT id FROM ingredients WHERE name_de = :name LIMIT 1");
        $stmt->execute(['name' => $ing[0]]);
        $ingredientId = $stmt->fetchColumn();

        if ($ingredientId) {
            $insertRecipeIngredient->execute([
                'recipe_id' => $recipeId,
                'ingredient_id' => $ingredientId,
                'quantity' => $ing[1],
                'unit' => $ing[2],
                'component' => $ing[3],
                'sort_order' => $sortOrder++,
            ]);
        } else {
            echo "  Warning: Ingredient '{$ing[0]}' not found for recipe '{$recipe['name_de']}'\n";
        }
    }

    $recipeCount++;
}

echo "Inserted {$recipeCount} recipes\n\n";
echo "=== Seeding Complete ===\n";
