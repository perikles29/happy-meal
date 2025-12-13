-- ============================================
-- FAMILY TODOS - Database Migration
-- Run this to add family todos feature
-- ============================================

-- Family Todos Table
CREATE TABLE IF NOT EXISTS family_todos (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    family_id INTEGER NOT NULL,
    created_by_profile_id INTEGER,

    -- Content
    title TEXT NOT NULL,
    description TEXT,

    -- Priority & Status
    priority TEXT DEFAULT 'medium' CHECK(priority IN ('low', 'medium', 'high')),
    status TEXT DEFAULT 'open' CHECK(status IN ('open', 'in_progress', 'done', 'cancelled')),

    -- Dates
    deadline DATE,
    completed_at DATETIME,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME DEFAULT CURRENT_TIMESTAMP,

    FOREIGN KEY (family_id) REFERENCES families(id) ON DELETE CASCADE,
    FOREIGN KEY (created_by_profile_id) REFERENCES profiles(id) ON DELETE SET NULL
);

CREATE INDEX IF NOT EXISTS idx_family_todos_family ON family_todos(family_id);
CREATE INDEX IF NOT EXISTS idx_family_todos_status ON family_todos(status);
CREATE INDEX IF NOT EXISTS idx_family_todos_deadline ON family_todos(deadline);

-- Todo Assignees (Many-to-Many)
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
