<?php
ini_set('display_errors', 1);
error_reporting(E_ALL);

echo "Testing login components...<br><br>";

// 1. Autoload
try {
    require __DIR__ . '/vendor/autoload.php';
    echo "1. Autoload OK<br>";
} catch (Throwable $e) {
    die("1. Autoload FAILED: " . $e->getMessage());
}

// 2. Config
try {
    $config = require __DIR__ . '/config/config.php';
    if (file_exists(__DIR__ . '/config/config.local.php')) {
        $localConfig = require __DIR__ . '/config/config.local.php';
        $config = array_replace_recursive($config, $localConfig);
    }
    echo "2. Config OK<br>";
} catch (Throwable $e) {
    die("2. Config FAILED: " . $e->getMessage());
}

// 3. Database
try {
    $db = new PDO('sqlite:' . $config['database']['path']);
    $db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $db->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
    echo "3. Database OK<br>";
} catch (Throwable $e) {
    die("3. Database FAILED: " . $e->getMessage());
}

// 4. AuthController
try {
    $authController = new \App\Controllers\AuthController($db, $config);
    echo "4. AuthController OK<br>";
} catch (Throwable $e) {
    die("4. AuthController FAILED: " . $e->getMessage() . "<br>File: " . $e->getFile() . "<br>Line: " . $e->getLine());
}

// 5. Test user lookup
try {
    $stmt = $db->prepare("SELECT id, email, family_id FROM users LIMIT 1");
    $stmt->execute();
    $user = $stmt->fetch();
    if ($user) {
        echo "5. User found: " . $user['email'] . " (family_id: " . $user['family_id'] . ")<br>";
    } else {
        echo "5. No users in database<br>";
    }
} catch (Throwable $e) {
    die("5. User lookup FAILED: " . $e->getMessage());
}

// 6. Test family lookup
try {
    if ($user) {
        $stmt = $db->prepare("SELECT * FROM families WHERE id = ?");
        $stmt->execute([$user['family_id']]);
        $family = $stmt->fetch();
        if ($family) {
            echo "6. Family found: " . $family['family_name'] . "<br>";
        } else {
            echo "6. Family NOT found for family_id: " . $user['family_id'] . "<br>";
        }
    }
} catch (Throwable $e) {
    die("6. Family lookup FAILED: " . $e->getMessage());
}

// 7. Test JWT
try {
    $token = \App\Middleware\AuthMiddleware::generateToken([
        'user_id' => 1,
        'family_id' => 1,
        'email' => 'test@test.com',
        'role' => 'admin',
    ], $config);
    echo "7. JWT generation OK<br>";
} catch (Throwable $e) {
    die("7. JWT FAILED: " . $e->getMessage() . "<br>File: " . $e->getFile() . "<br>Line: " . $e->getLine());
}

// 8. FamilyTodoController
try {
    $todoController = new \App\Controllers\FamilyTodoController($db, $config);
    echo "8. FamilyTodoController OK<br>";
} catch (Throwable $e) {
    die("8. FamilyTodoController FAILED: " . $e->getMessage() . "<br>File: " . $e->getFile() . "<br>Line: " . $e->getLine());
}

echo "<br><b>All tests passed!</b>";
