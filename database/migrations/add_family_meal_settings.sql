-- Family Meal Settings Table
-- Stores shared meal planning settings for the family

CREATE TABLE IF NOT EXISTS family_meal_settings (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    family_id INTEGER NOT NULL UNIQUE,
    daily_budget REAL DEFAULT 15.00,
    meal_plan_matrix TEXT DEFAULT '{}',  -- JSON: {"profileId:dayIdx:mealType": true/false}
    updated_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (family_id) REFERENCES families(id) ON DELETE CASCADE
);

CREATE INDEX IF NOT EXISTS idx_family_meal_settings_family ON family_meal_settings(family_id);
