<?php

declare(strict_types=1);

/**
 * Admin Dashboard (Flat Structure)
 */

session_start();

// Pfade für flache Struktur (alles in public_html)
require __DIR__ . '/../vendor/autoload.php';

// Load config
$config = require __DIR__ . '/../config/config.php';
if (file_exists(__DIR__ . '/../config/config.local.php')) {
    $localConfig = require __DIR__ . '/../config/config.local.php';
    $config = array_replace_recursive($config, $localConfig);
}

// Database
$dbPath = $config['database']['path'];
$db = new PDO('sqlite:' . $dbPath);
$db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$db->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);

// Simple routing
$action = $_GET['action'] ?? 'dashboard';
$message = $_SESSION['message'] ?? null;
unset($_SESSION['message']);

// Check admin login
$isLoggedIn = isset($_SESSION['admin_id']);

// Handle login
if ($action === 'login' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $email = $_POST['email'] ?? '';
    $password = $_POST['password'] ?? '';

    $stmt = $db->prepare("SELECT * FROM admins WHERE email = :email AND is_active = 1");
    $stmt->execute(['email' => $email]);
    $admin = $stmt->fetch();

    if ($admin && password_verify($password, $admin['password_hash'])) {
        $_SESSION['admin_id'] = $admin['id'];
        $_SESSION['admin_name'] = $admin['name'];
        $_SESSION['admin_role'] = $admin['role'];

        // Update last login
        $db->prepare("UPDATE admins SET last_login_at = CURRENT_TIMESTAMP WHERE id = :id")
           ->execute(['id' => $admin['id']]);

        header('Location: ?action=dashboard');
        exit;
    } else {
        $message = ['type' => 'error', 'text' => 'Ungültige Anmeldedaten'];
    }
}

// Handle logout
if ($action === 'logout') {
    session_destroy();
    header('Location: ?action=login');
    exit;
}

// Require login for all other actions
if (!$isLoggedIn && $action !== 'login') {
    header('Location: ?action=login');
    exit;
}

// Get stats for dashboard
$stats = [];
if ($isLoggedIn && $action === 'dashboard') {
    $stats['families'] = $db->query("SELECT COUNT(*) FROM families")->fetchColumn();
    $stats['users'] = $db->query("SELECT COUNT(*) FROM users")->fetchColumn();
    $stats['profiles'] = $db->query("SELECT COUNT(*) FROM profiles WHERE is_active = 1")->fetchColumn();
    $stats['recipes'] = $db->query("SELECT COUNT(*) FROM recipes WHERE is_active = 1")->fetchColumn();
    $stats['meal_plans'] = $db->query("SELECT COUNT(*) FROM meal_plans")->fetchColumn();
    $stats['active_subs'] = $db->query("SELECT COUNT(*) FROM families WHERE subscription_status = 'active'")->fetchColumn();
}

// Get data for lists
$data = [];
if ($isLoggedIn) {
    switch ($action) {
        case 'families':
            $stmt = $db->query("
                SELECT f.*, COUNT(DISTINCT p.id) as profile_count
                FROM families f
                LEFT JOIN profiles p ON p.family_id = f.id AND p.is_active = 1
                GROUP BY f.id
                ORDER BY f.created_at DESC
                LIMIT 100
            ");
            $data['families'] = $stmt->fetchAll();
            break;

        case 'recipes':
            $stmt = $db->query("
                SELECT r.*, COUNT(ri.id) as ingredient_count
                FROM recipes r
                LEFT JOIN recipe_ingredients ri ON ri.recipe_id = r.id
                GROUP BY r.id
                ORDER BY r.created_at DESC
                LIMIT 100
            ");
            $data['recipes'] = $stmt->fetchAll();
            break;

        case 'ingredients':
            $stmt = $db->query("
                SELECT i.*, ic.name_de as category_name
                FROM ingredients i
                JOIN ingredient_categories ic ON ic.id = i.category_id
                ORDER BY ic.sort_order, i.name_de
                LIMIT 500
            ");
            $data['ingredients'] = $stmt->fetchAll();
            break;

        case 'recipe_edit':
            $id = (int) ($_GET['id'] ?? 0);
            if ($id) {
                $stmt = $db->prepare("SELECT * FROM recipes WHERE id = :id");
                $stmt->execute(['id' => $id]);
                $data['recipe'] = $stmt->fetch();

                $stmt = $db->prepare("
                    SELECT ri.*, i.name_de
                    FROM recipe_ingredients ri
                    JOIN ingredients i ON i.id = ri.ingredient_id
                    WHERE ri.recipe_id = :id
                    ORDER BY ri.sort_order
                ");
                $stmt->execute(['id' => $id]);
                $data['ingredients'] = $stmt->fetchAll();
            }
            break;
    }
}

// Handle form submissions
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $isLoggedIn) {
    switch ($action) {
        case 'recipe_save':
            $id = (int) ($_POST['id'] ?? 0);
            $recipeData = [
                'name_de' => $_POST['name_de'] ?? '',
                'description_de' => $_POST['description_de'] ?? '',
                'meal_type' => $_POST['meal_type'] ?? 'dinner',
                'prep_time_min' => (int) ($_POST['prep_time_min'] ?? 0),
                'cook_time_min' => (int) ($_POST['cook_time_min'] ?? 0),
                'total_time_min' => (int) ($_POST['prep_time_min'] ?? 0) + (int) ($_POST['cook_time_min'] ?? 0),
                'difficulty' => $_POST['difficulty'] ?? 'medium',
                'base_servings' => (int) ($_POST['base_servings'] ?? 4),
                'calories_per_serving' => (int) ($_POST['calories_per_serving'] ?? 0),
                'instructions' => $_POST['instructions'] ?? '',
                'is_vegetarian' => isset($_POST['is_vegetarian']) ? 1 : 0,
                'is_vegan' => isset($_POST['is_vegan']) ? 1 : 0,
                'is_approved' => isset($_POST['is_approved']) ? 1 : 0,
                'updated_at' => date('Y-m-d H:i:s'),
            ];

            if ($id > 0) {
                $set = [];
                foreach (array_keys($recipeData) as $key) {
                    $set[] = "{$key} = :{$key}";
                }
                $recipeData['id'] = $id;
                $sql = "UPDATE recipes SET " . implode(', ', $set) . " WHERE id = :id";
                $db->prepare($sql)->execute($recipeData);
                $_SESSION['message'] = ['type' => 'success', 'text' => 'Rezept aktualisiert'];
            } else {
                $recipeData['name'] = $recipeData['name_de'];
                $columns = implode(', ', array_keys($recipeData));
                $placeholders = ':' . implode(', :', array_keys($recipeData));
                $db->prepare("INSERT INTO recipes ({$columns}) VALUES ({$placeholders})")->execute($recipeData);
                $_SESSION['message'] = ['type' => 'success', 'text' => 'Rezept erstellt'];
            }
            header('Location: ?action=recipes');
            exit;

        case 'ingredient_save':
            $id = (int) ($_POST['id'] ?? 0);
            $ingData = [
                'name_de' => $_POST['name_de'] ?? '',
                'name' => strtolower(str_replace(' ', '_', $_POST['name_de'] ?? '')),
                'category_id' => (int) ($_POST['category_id'] ?? 1),
                'calories_per_100g' => (int) ($_POST['calories_per_100g'] ?? 0),
                'protein_per_100g' => (float) ($_POST['protein_per_100g'] ?? 0),
                'carbs_per_100g' => (float) ($_POST['carbs_per_100g'] ?? 0),
                'fat_per_100g' => (float) ($_POST['fat_per_100g'] ?? 0),
                'avg_price_per_unit' => (float) ($_POST['avg_price_per_unit'] ?? 0),
            ];

            if ($id > 0) {
                $set = [];
                foreach (array_keys($ingData) as $key) {
                    $set[] = "{$key} = :{$key}";
                }
                $ingData['id'] = $id;
                $db->prepare("UPDATE ingredients SET " . implode(', ', $set) . " WHERE id = :id")->execute($ingData);
            } else {
                $columns = implode(', ', array_keys($ingData));
                $placeholders = ':' . implode(', :', array_keys($ingData));
                $db->prepare("INSERT INTO ingredients ({$columns}) VALUES ({$placeholders})")->execute($ingData);
            }
            $_SESSION['message'] = ['type' => 'success', 'text' => 'Zutat gespeichert'];
            header('Location: ?action=ingredients');
            exit;

        case 'approve_recipe':
            $id = (int) ($_POST['id'] ?? 0);
            $db->prepare("UPDATE recipes SET is_approved = 1 WHERE id = :id")->execute(['id' => $id]);
            $_SESSION['message'] = ['type' => 'success', 'text' => 'Rezept freigegeben'];
            header('Location: ?action=recipes');
            exit;
    }
}

?>
<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Super Family Admin</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
</head>
<body class="bg-gray-100 min-h-screen">

<?php if ($isLoggedIn): ?>
<!-- Navigation -->
<nav class="bg-blue-600 text-white shadow-lg">
    <div class="max-w-7xl mx-auto px-4">
        <div class="flex items-center justify-between h-16">
            <div class="flex items-center space-x-8">
                <a href="?action=dashboard" class="font-bold text-xl">Super Family Admin</a>
                <div class="hidden md:flex space-x-4">
                    <a href="?action=dashboard" class="hover:bg-blue-700 px-3 py-2 rounded">Dashboard</a>
                    <a href="?action=families" class="hover:bg-blue-700 px-3 py-2 rounded">Familien</a>
                    <a href="?action=recipes" class="hover:bg-blue-700 px-3 py-2 rounded">Rezepte</a>
                    <a href="?action=ingredients" class="hover:bg-blue-700 px-3 py-2 rounded">Zutaten</a>
                </div>
            </div>
            <div class="flex items-center space-x-4">
                <span class="text-sm"><?= htmlspecialchars($_SESSION['admin_name'] ?? '') ?></span>
                <a href="?action=logout" class="bg-blue-700 hover:bg-blue-800 px-3 py-2 rounded text-sm">
                    <i class="fas fa-sign-out-alt"></i> Logout
                </a>
            </div>
        </div>
    </div>
</nav>
<?php endif; ?>

<main class="max-w-7xl mx-auto px-4 py-8">

<?php if ($message): ?>
<div class="mb-6 p-4 rounded-lg <?= $message['type'] === 'error' ? 'bg-red-100 text-red-700' : 'bg-green-100 text-green-700' ?>">
    <?= htmlspecialchars($message['text']) ?>
</div>
<?php endif; ?>

<?php if ($action === 'login'): ?>
<!-- Login Form -->
<div class="max-w-md mx-auto mt-20">
    <div class="bg-white rounded-lg shadow-lg p-8">
        <h1 class="text-2xl font-bold text-center mb-6">Admin Login</h1>
        <form method="POST" action="?action=login">
            <div class="mb-4">
                <label class="block text-sm font-medium mb-2">E-Mail</label>
                <input type="email" name="email" required
                       class="w-full px-4 py-2 border rounded-lg focus:ring-2 focus:ring-blue-500">
            </div>
            <div class="mb-6">
                <label class="block text-sm font-medium mb-2">Passwort</label>
                <input type="password" name="password" required
                       class="w-full px-4 py-2 border rounded-lg focus:ring-2 focus:ring-blue-500">
            </div>
            <button type="submit"
                    class="w-full bg-blue-600 text-white py-2 rounded-lg hover:bg-blue-700 transition">
                Anmelden
            </button>
        </form>
    </div>
</div>

<?php elseif ($action === 'dashboard'): ?>
<!-- Dashboard -->
<h1 class="text-3xl font-bold mb-8">Dashboard</h1>

<div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-6">
    <div class="bg-white rounded-lg shadow p-6">
        <div class="flex items-center justify-between">
            <div>
                <p class="text-gray-500 text-sm">Familien</p>
                <p class="text-3xl font-bold"><?= $stats['families'] ?></p>
            </div>
            <div class="bg-blue-100 p-3 rounded-full">
                <i class="fas fa-users text-blue-600 text-2xl"></i>
            </div>
        </div>
    </div>

    <div class="bg-white rounded-lg shadow p-6">
        <div class="flex items-center justify-between">
            <div>
                <p class="text-gray-500 text-sm">Aktive Abos</p>
                <p class="text-3xl font-bold"><?= $stats['active_subs'] ?></p>
            </div>
            <div class="bg-green-100 p-3 rounded-full">
                <i class="fas fa-credit-card text-green-600 text-2xl"></i>
            </div>
        </div>
    </div>

    <div class="bg-white rounded-lg shadow p-6">
        <div class="flex items-center justify-between">
            <div>
                <p class="text-gray-500 text-sm">Rezepte</p>
                <p class="text-3xl font-bold"><?= $stats['recipes'] ?></p>
            </div>
            <div class="bg-orange-100 p-3 rounded-full">
                <i class="fas fa-utensils text-orange-600 text-2xl"></i>
            </div>
        </div>
    </div>

    <div class="bg-white rounded-lg shadow p-6">
        <div class="flex items-center justify-between">
            <div>
                <p class="text-gray-500 text-sm">Profile</p>
                <p class="text-3xl font-bold"><?= $stats['profiles'] ?></p>
            </div>
            <div class="bg-purple-100 p-3 rounded-full">
                <i class="fas fa-user text-purple-600 text-2xl"></i>
            </div>
        </div>
    </div>

    <div class="bg-white rounded-lg shadow p-6">
        <div class="flex items-center justify-between">
            <div>
                <p class="text-gray-500 text-sm">Wochenpläne</p>
                <p class="text-3xl font-bold"><?= $stats['meal_plans'] ?></p>
            </div>
            <div class="bg-teal-100 p-3 rounded-full">
                <i class="fas fa-calendar-alt text-teal-600 text-2xl"></i>
            </div>
        </div>
    </div>

    <div class="bg-white rounded-lg shadow p-6">
        <div class="flex items-center justify-between">
            <div>
                <p class="text-gray-500 text-sm">Benutzer</p>
                <p class="text-3xl font-bold"><?= $stats['users'] ?></p>
            </div>
            <div class="bg-pink-100 p-3 rounded-full">
                <i class="fas fa-user-circle text-pink-600 text-2xl"></i>
            </div>
        </div>
    </div>
</div>

<?php elseif ($action === 'families'): ?>
<!-- Families List -->
<div class="flex justify-between items-center mb-6">
    <h1 class="text-3xl font-bold">Familien</h1>
</div>

<div class="bg-white rounded-lg shadow overflow-hidden">
    <table class="min-w-full divide-y divide-gray-200">
        <thead class="bg-gray-50">
            <tr>
                <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase">Familie</th>
                <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase">Profile</th>
                <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase">Plan</th>
                <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase">Status</th>
                <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase">Erstellt</th>
            </tr>
        </thead>
        <tbody class="divide-y divide-gray-200">
            <?php foreach ($data['families'] as $family): ?>
            <tr class="hover:bg-gray-50">
                <td class="px-6 py-4 font-medium"><?= htmlspecialchars($family['family_name']) ?></td>
                <td class="px-6 py-4"><?= $family['profile_count'] ?></td>
                <td class="px-6 py-4">
                    <span class="px-2 py-1 text-xs rounded-full
                        <?= $family['subscription_plan'] === 'premium' ? 'bg-purple-100 text-purple-800' :
                           ($family['subscription_plan'] === 'basic' ? 'bg-blue-100 text-blue-800' : 'bg-gray-100 text-gray-800') ?>">
                        <?= ucfirst($family['subscription_plan']) ?>
                    </span>
                </td>
                <td class="px-6 py-4">
                    <span class="px-2 py-1 text-xs rounded-full
                        <?= $family['subscription_status'] === 'active' ? 'bg-green-100 text-green-800' :
                           ($family['subscription_status'] === 'trial' ? 'bg-yellow-100 text-yellow-800' : 'bg-red-100 text-red-800') ?>">
                        <?= ucfirst($family['subscription_status']) ?>
                    </span>
                </td>
                <td class="px-6 py-4 text-sm text-gray-500">
                    <?= date('d.m.Y', strtotime($family['created_at'])) ?>
                </td>
            </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
</div>

<?php elseif ($action === 'recipes'): ?>
<!-- Recipes List -->
<div class="flex justify-between items-center mb-6">
    <h1 class="text-3xl font-bold">Rezepte</h1>
    <a href="?action=recipe_edit" class="bg-blue-600 text-white px-4 py-2 rounded-lg hover:bg-blue-700">
        <i class="fas fa-plus mr-2"></i>Neues Rezept
    </a>
</div>

<div class="bg-white rounded-lg shadow overflow-hidden">
    <table class="min-w-full divide-y divide-gray-200">
        <thead class="bg-gray-50">
            <tr>
                <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase">Rezept</th>
                <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase">Typ</th>
                <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase">Kalorien</th>
                <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase">Zeit</th>
                <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase">Status</th>
                <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase">Aktionen</th>
            </tr>
        </thead>
        <tbody class="divide-y divide-gray-200">
            <?php foreach ($data['recipes'] as $recipe): ?>
            <tr class="hover:bg-gray-50">
                <td class="px-6 py-4">
                    <div class="font-medium"><?= htmlspecialchars($recipe['name_de']) ?></div>
                    <div class="text-sm text-gray-500"><?= $recipe['ingredient_count'] ?> Zutaten</div>
                </td>
                <td class="px-6 py-4 capitalize"><?= $recipe['meal_type'] ?></td>
                <td class="px-6 py-4"><?= $recipe['calories_per_serving'] ?> kcal</td>
                <td class="px-6 py-4"><?= $recipe['total_time_min'] ?> min</td>
                <td class="px-6 py-4">
                    <?php if ($recipe['is_approved']): ?>
                        <span class="px-2 py-1 text-xs rounded-full bg-green-100 text-green-800">Aktiv</span>
                    <?php else: ?>
                        <span class="px-2 py-1 text-xs rounded-full bg-yellow-100 text-yellow-800">Ausstehend</span>
                    <?php endif; ?>
                </td>
                <td class="px-6 py-4">
                    <a href="?action=recipe_edit&id=<?= $recipe['id'] ?>" class="text-blue-600 hover:text-blue-800 mr-3">
                        <i class="fas fa-edit"></i>
                    </a>
                    <?php if (!$recipe['is_approved']): ?>
                    <form method="POST" action="?action=approve_recipe" class="inline">
                        <input type="hidden" name="id" value="<?= $recipe['id'] ?>">
                        <button type="submit" class="text-green-600 hover:text-green-800">
                            <i class="fas fa-check"></i>
                        </button>
                    </form>
                    <?php endif; ?>
                </td>
            </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
</div>

<?php elseif ($action === 'recipe_edit'): ?>
<!-- Recipe Edit Form -->
<div class="flex justify-between items-center mb-6">
    <h1 class="text-3xl font-bold"><?= isset($data['recipe']) ? 'Rezept bearbeiten' : 'Neues Rezept' ?></h1>
    <a href="?action=recipes" class="text-gray-600 hover:text-gray-800">
        <i class="fas fa-arrow-left mr-2"></i>Zurück
    </a>
</div>

<form method="POST" action="?action=recipe_save" class="bg-white rounded-lg shadow p-6">
    <input type="hidden" name="id" value="<?= $data['recipe']['id'] ?? 0 ?>">

    <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
        <div class="md:col-span-2">
            <label class="block text-sm font-medium mb-2">Name</label>
            <input type="text" name="name_de" required
                   value="<?= htmlspecialchars($data['recipe']['name_de'] ?? '') ?>"
                   class="w-full px-4 py-2 border rounded-lg focus:ring-2 focus:ring-blue-500">
        </div>

        <div class="md:col-span-2">
            <label class="block text-sm font-medium mb-2">Beschreibung</label>
            <textarea name="description_de" rows="3"
                      class="w-full px-4 py-2 border rounded-lg focus:ring-2 focus:ring-blue-500"><?= htmlspecialchars($data['recipe']['description_de'] ?? '') ?></textarea>
        </div>

        <div>
            <label class="block text-sm font-medium mb-2">Mahlzeit-Typ</label>
            <select name="meal_type" class="w-full px-4 py-2 border rounded-lg">
                <?php foreach (['breakfast' => 'Frühstück', 'lunch' => 'Mittagessen', 'dinner' => 'Abendessen', 'snack' => 'Snack'] as $val => $label): ?>
                <option value="<?= $val ?>" <?= ($data['recipe']['meal_type'] ?? '') === $val ? 'selected' : '' ?>><?= $label ?></option>
                <?php endforeach; ?>
            </select>
        </div>

        <div>
            <label class="block text-sm font-medium mb-2">Schwierigkeit</label>
            <select name="difficulty" class="w-full px-4 py-2 border rounded-lg">
                <?php foreach (['easy' => 'Einfach', 'medium' => 'Mittel', 'hard' => 'Schwer'] as $val => $label): ?>
                <option value="<?= $val ?>" <?= ($data['recipe']['difficulty'] ?? 'medium') === $val ? 'selected' : '' ?>><?= $label ?></option>
                <?php endforeach; ?>
            </select>
        </div>

        <div>
            <label class="block text-sm font-medium mb-2">Zubereitungszeit (min)</label>
            <input type="number" name="prep_time_min"
                   value="<?= $data['recipe']['prep_time_min'] ?? 15 ?>"
                   class="w-full px-4 py-2 border rounded-lg">
        </div>

        <div>
            <label class="block text-sm font-medium mb-2">Kochzeit (min)</label>
            <input type="number" name="cook_time_min"
                   value="<?= $data['recipe']['cook_time_min'] ?? 30 ?>"
                   class="w-full px-4 py-2 border rounded-lg">
        </div>

        <div>
            <label class="block text-sm font-medium mb-2">Portionen</label>
            <input type="number" name="base_servings"
                   value="<?= $data['recipe']['base_servings'] ?? 4 ?>"
                   class="w-full px-4 py-2 border rounded-lg">
        </div>

        <div>
            <label class="block text-sm font-medium mb-2">Kalorien pro Portion</label>
            <input type="number" name="calories_per_serving"
                   value="<?= $data['recipe']['calories_per_serving'] ?? 0 ?>"
                   class="w-full px-4 py-2 border rounded-lg">
        </div>

        <div class="md:col-span-2">
            <label class="block text-sm font-medium mb-2">Zubereitung</label>
            <textarea name="instructions" rows="6"
                      class="w-full px-4 py-2 border rounded-lg focus:ring-2 focus:ring-blue-500"><?= htmlspecialchars($data['recipe']['instructions'] ?? '') ?></textarea>
        </div>

        <div class="md:col-span-2 flex gap-6">
            <label class="flex items-center">
                <input type="checkbox" name="is_vegetarian" class="mr-2"
                       <?= ($data['recipe']['is_vegetarian'] ?? 0) ? 'checked' : '' ?>>
                Vegetarisch
            </label>
            <label class="flex items-center">
                <input type="checkbox" name="is_vegan" class="mr-2"
                       <?= ($data['recipe']['is_vegan'] ?? 0) ? 'checked' : '' ?>>
                Vegan
            </label>
            <label class="flex items-center">
                <input type="checkbox" name="is_approved" class="mr-2"
                       <?= ($data['recipe']['is_approved'] ?? 0) ? 'checked' : '' ?>>
                Freigegeben
            </label>
        </div>
    </div>

    <div class="mt-6 flex justify-end">
        <button type="submit" class="bg-blue-600 text-white px-6 py-2 rounded-lg hover:bg-blue-700">
            <i class="fas fa-save mr-2"></i>Speichern
        </button>
    </div>
</form>

<?php elseif ($action === 'ingredients'): ?>
<!-- Ingredients List -->
<div class="flex justify-between items-center mb-6">
    <h1 class="text-3xl font-bold">Zutaten</h1>
</div>

<div class="bg-white rounded-lg shadow overflow-hidden">
    <table class="min-w-full divide-y divide-gray-200">
        <thead class="bg-gray-50">
            <tr>
                <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase">Zutat</th>
                <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase">Kategorie</th>
                <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase">Kalorien/100g</th>
                <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase">Protein</th>
                <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase">Preis</th>
            </tr>
        </thead>
        <tbody class="divide-y divide-gray-200">
            <?php foreach ($data['ingredients'] as $ing): ?>
            <tr class="hover:bg-gray-50">
                <td class="px-6 py-4 font-medium"><?= htmlspecialchars($ing['name_de']) ?></td>
                <td class="px-6 py-4"><?= htmlspecialchars($ing['category_name']) ?></td>
                <td class="px-6 py-4"><?= $ing['calories_per_100g'] ?></td>
                <td class="px-6 py-4"><?= $ing['protein_per_100g'] ?>g</td>
                <td class="px-6 py-4"><?= $ing['avg_price_per_unit'] ? number_format($ing['avg_price_per_unit'], 2) . ' EUR' : '-' ?></td>
            </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
</div>

<?php endif; ?>

</main>

</body>
</html>
