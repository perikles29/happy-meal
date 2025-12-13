<?php
/**
 * Quick setup for Family Todos tables
 * Access: https://your-domain.com/setup-todos.php?key=setup2024
 * DELETE AFTER USE!
 */

header('Content-Type: text/plain; charset=utf-8');

if (($_GET['key'] ?? '') !== 'setup2024') {
    die("Access denied. Use: ?key=setup2024");
}

// Load config
$config = require __DIR__ . '/config/config.php';
if (file_exists(__DIR__ . '/config/config.local.php')) {
    $localConfig = require __DIR__ . '/config/config.local.php';
    $config = array_replace_recursive($config, $localConfig);
}

$dbPath = $config['database']['path'];

try {
    $db = new PDO('sqlite:' . $dbPath);
    $db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    echo "Connected to: {$dbPath}\n\n";
} catch (PDOException $e) {
    die("DB Error: " . $e->getMessage());
}

$sql = "
-- Family Todos Table
CREATE TABLE IF NOT EXISTS family_todos (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    family_id INTEGER NOT NULL,
    created_by_profile_id INTEGER,
    title TEXT NOT NULL,
    description TEXT,
    priority TEXT DEFAULT 'medium' CHECK(priority IN ('low', 'medium', 'high')),
    status TEXT DEFAULT 'open' CHECK(status IN ('open', 'in_progress', 'done', 'cancelled')),
    deadline DATE,
    completed_at DATETIME,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (family_id) REFERENCES families(id) ON DELETE CASCADE,
    FOREIGN KEY (created_by_profile_id) REFERENCES profiles(id) ON DELETE SET NULL
);

CREATE INDEX IF NOT EXISTS idx_family_todos_family ON family_todos(family_id);
CREATE INDEX IF NOT EXISTS idx_family_todos_status ON family_todos(status);

-- Todo Assignees Table
CREATE TABLE IF NOT EXISTS family_todo_assignees (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    todo_id INTEGER NOT NULL,
    profile_id INTEGER NOT NULL,
    assigned_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    UNIQUE(todo_id, profile_id),
    FOREIGN KEY (todo_id) REFERENCES family_todos(id) ON DELETE CASCADE,
    FOREIGN KEY (profile_id) REFERENCES profiles(id) ON DELETE CASCADE
);

CREATE INDEX IF NOT EXISTS idx_todo_assignees_todo ON family_todo_assignees(todo_id);
CREATE INDEX IF NOT EXISTS idx_todo_assignees_profile ON family_todo_assignees(profile_id);
";

try {
    $db->exec($sql);
    echo "✓ Tables created successfully!\n\n";

    // Verify
    $tables = $db->query("SELECT name FROM sqlite_master WHERE type='table' AND name LIKE 'family_todo%'")->fetchAll(PDO::FETCH_COLUMN);
    echo "Created tables:\n";
    foreach ($tables as $t) {
        echo "  - {$t}\n";
    }

    echo "\n⚠️  DELETE this file (setup-todos.php) now!\n";
} catch (PDOException $e) {
    echo "✗ Error: " . $e->getMessage() . "\n";
}
