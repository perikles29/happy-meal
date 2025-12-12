-- ============================================
-- MIGRATION: Add generated_recipes table for AI cache
-- Run this to add caching for AI-generated recipes
-- ============================================

-- AI-generierte Rezepte Cache
-- Diese Tabelle speichert Rezepte die von Claude generiert wurden
-- damit sie wiederverwendet werden können
CREATE TABLE IF NOT EXISTS generated_recipes (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    family_id INTEGER NOT NULL,

    -- Rezept-Daten (JSON von Claude)
    recipe_name TEXT NOT NULL,
    recipe_data TEXT NOT NULL, -- Komplettes JSON: ingredients, portions, instructions

    -- Meal Type
    meal_type TEXT NOT NULL CHECK(meal_type IN ('breakfast', 'lunch', 'dinner', 'snack')),

    -- Für Wiederverwendung
    hash TEXT NOT NULL, -- MD5 von family_id + allergies + meal_type für Cache-Lookup

    -- Bewertung (für bessere Wiederverwendung)
    times_used INTEGER DEFAULT 1,
    last_used_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    avg_rating DECIMAL(3,2),

    -- AI Meta
    ai_model TEXT,
    generation_date DATE,

    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,

    FOREIGN KEY (family_id) REFERENCES families(id) ON DELETE CASCADE
);

CREATE INDEX IF NOT EXISTS idx_generated_recipes_hash ON generated_recipes(hash);
CREATE INDEX IF NOT EXISTS idx_generated_recipes_family ON generated_recipes(family_id, meal_type);
CREATE INDEX IF NOT EXISTS idx_generated_recipes_rating ON generated_recipes(avg_rating DESC);

-- Daily meal plans (einzelne Tage, generiert von AI)
CREATE TABLE IF NOT EXISTS generated_day_plans (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    family_id INTEGER NOT NULL,

    -- Tag
    plan_date DATE NOT NULL,
    day_name TEXT,

    -- Komplettes JSON mit allen 3 Mahlzeiten
    plan_data TEXT NOT NULL,

    -- Status
    status TEXT DEFAULT 'generated' CHECK(status IN ('generating', 'generated', 'active', 'completed', 'failed')),

    -- Kosten & Zusammenfassung
    total_cost DECIMAL(10,2),

    -- AI Meta
    ai_model TEXT,
    generation_time_seconds DECIMAL(6,2),

    -- Feedback
    rating INTEGER CHECK(rating BETWEEN 1 AND 5),

    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,

    UNIQUE(family_id, plan_date),
    FOREIGN KEY (family_id) REFERENCES families(id) ON DELETE CASCADE
);

CREATE INDEX IF NOT EXISTS idx_day_plans_family_date ON generated_day_plans(family_id, plan_date);

-- Weekly aggregation (verknüpft mit meal_plans Tabelle)
-- Diese Tabelle verbindet die existierende meal_plans mit generated_day_plans
CREATE TABLE IF NOT EXISTS meal_plan_days (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    meal_plan_id INTEGER NOT NULL,
    generated_day_plan_id INTEGER NOT NULL,
    day_of_week INTEGER NOT NULL CHECK(day_of_week BETWEEN 1 AND 7), -- 1=Montag

    FOREIGN KEY (meal_plan_id) REFERENCES meal_plans(id) ON DELETE CASCADE,
    FOREIGN KEY (generated_day_plan_id) REFERENCES generated_day_plans(id) ON DELETE CASCADE
);

CREATE INDEX IF NOT EXISTS idx_meal_plan_days ON meal_plan_days(meal_plan_id);
