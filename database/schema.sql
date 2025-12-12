-- ============================================
-- FAMILIEN-ERNAHRUNGS-PLATTFORM - DATABASE SCHEMA
-- SQLite 3.x Compatible
-- ============================================

-- Enable foreign keys
PRAGMA foreign_keys = ON;

-- ============================================
-- 1. FAMILIEN & AUTHENTIFIZIERUNG
-- ============================================

-- Familien-Account (oberste Einheit)
CREATE TABLE families (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    family_name TEXT NOT NULL,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME DEFAULT CURRENT_TIMESTAMP,

    -- Subscription Status
    subscription_status TEXT DEFAULT 'trial' CHECK(subscription_status IN ('trial', 'active', 'cancelled', 'expired')),
    subscription_plan TEXT DEFAULT 'free' CHECK(subscription_plan IN ('free', 'basic', 'premium')),
    trial_ends_at DATETIME,

    -- Stripe Integration
    stripe_customer_id TEXT UNIQUE,
    stripe_subscription_id TEXT UNIQUE,

    -- Settings
    preferred_currency TEXT DEFAULT 'EUR',
    weekly_budget DECIMAL(10,2),
    meal_plan_day TEXT DEFAULT 'sunday' CHECK(meal_plan_day IN ('monday', 'tuesday', 'wednesday', 'thursday', 'friday', 'saturday', 'sunday')),
    email_time TEXT DEFAULT '08:00'
);

-- Benutzer (Login-fähige Accounts)
CREATE TABLE users (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    family_id INTEGER NOT NULL,

    -- Auth
    email TEXT UNIQUE NOT NULL,
    password_hash TEXT NOT NULL,

    -- Role
    role TEXT DEFAULT 'member' CHECK(role IN ('admin', 'member')),

    -- Status
    is_active INTEGER DEFAULT 1,
    email_verified_at DATETIME,
    verification_token TEXT,
    password_reset_token TEXT,
    password_reset_expires DATETIME,

    -- Meta
    last_login_at DATETIME,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME DEFAULT CURRENT_TIMESTAMP,

    FOREIGN KEY (family_id) REFERENCES families(id) ON DELETE CASCADE
);

-- ============================================
-- 2. PERSONEN-PROFILE (Familienmitglieder)
-- ============================================

-- Individuelle Profile (müssen nicht alle Login haben)
CREATE TABLE profiles (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    family_id INTEGER NOT NULL,
    user_id INTEGER, -- NULL = Profil ohne eigenen Login (z.B. Kind)

    -- Basis-Daten
    display_name TEXT NOT NULL,
    avatar_color TEXT DEFAULT '#3B82F6', -- Für UI-Unterscheidung

    -- Biometrische Daten
    gender TEXT CHECK(gender IN ('male', 'female', 'other')),
    birth_date DATE,
    height_cm INTEGER, -- in cm
    current_weight_kg DECIMAL(5,2), -- in kg

    -- Aktivitätslevel (für TDEE-Berechnung)
    activity_level TEXT DEFAULT 'moderate' CHECK(activity_level IN (
        'sedentary',      -- Wenig/keine Bewegung
        'light',          -- Leichte Aktivität 1-3x/Woche
        'moderate',       -- Moderate Aktivität 3-5x/Woche
        'active',         -- Aktiv 6-7x/Woche
        'very_active'     -- Sehr aktiv (Sportler)
    )),

    -- Berechnete Werte (werden bei Profil-Update neu berechnet)
    bmr INTEGER,  -- Basal Metabolic Rate
    tdee INTEGER, -- Total Daily Energy Expenditure

    -- Ernährungsziel
    goal TEXT DEFAULT 'hold' CHECK(goal IN ('loss', 'hold', 'gain')),
    goal_intensity TEXT DEFAULT 'moderate' CHECK(goal_intensity IN ('light', 'moderate', 'aggressive')),
    -- light: +/- 250 kcal, moderate: +/- 500 kcal, aggressive: +/- 750 kcal

    target_calories INTEGER, -- Ziel-Kalorien basierend auf TDEE + Ziel
    target_protein_g INTEGER,
    target_carbs_g INTEGER,
    target_fat_g INTEGER,

    -- Status
    is_active INTEGER DEFAULT 1,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME DEFAULT CURRENT_TIMESTAMP,

    FOREIGN KEY (family_id) REFERENCES families(id) ON DELETE CASCADE,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL
);

-- Gewichts-Historie (für Tracking)
CREATE TABLE weight_history (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    profile_id INTEGER NOT NULL,
    weight_kg DECIMAL(5,2) NOT NULL,
    recorded_at DATE DEFAULT CURRENT_DATE,
    notes TEXT,

    FOREIGN KEY (profile_id) REFERENCES profiles(id) ON DELETE CASCADE
);

-- ============================================
-- 3. ZUTATEN & KATEGORIEN
-- ============================================

-- Zutatenkategorien
CREATE TABLE ingredient_categories (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    name TEXT NOT NULL UNIQUE,
    name_de TEXT NOT NULL,
    icon TEXT, -- Emoji oder Icon-Name
    sort_order INTEGER DEFAULT 0
);

-- Basis-Kategorien einfügen
INSERT INTO ingredient_categories (name, name_de, icon, sort_order) VALUES
    ('meat', 'Fleisch', '🥩', 1),
    ('processed', 'Verarbeitete Lebensmittel', '🥓', 2),
    ('poultry', 'Geflügel', '🍗', 3),
    ('fish', 'Fisch & Meeresfrüchte', '🐟', 4),
    ('dairy', 'Milchprodukte', '🧀', 5),
    ('eggs', 'Eier', '🥚', 6),
    ('vegetables', 'Gemüse', '🥬', 7),
    ('fruits', 'Obst', '🍎', 8),
    ('grains', 'Getreide & Brot', '🌾', 9),
    ('pasta', 'Pasta & Nudeln', '🍝', 10),
    ('rice', 'Reis', '🍚', 11),
    ('legumes', 'Hülsenfrüchte', '🫘', 12),
    ('nuts', 'Nüsse & Samen', '🥜', 13),
    ('oils', 'Öle & Fette', '🫒', 14);

-- Zutaten-Datenbank
CREATE TABLE ingredients (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    category_id INTEGER NOT NULL,

    -- Namen
    name TEXT NOT NULL,
    name_de TEXT NOT NULL,
    aliases TEXT, -- JSON array für Suchfunktion ["Tomate", "Paradeiser"]

    -- Nährwerte pro 100g
    calories_per_100g INTEGER,
    protein_per_100g DECIMAL(5,2),
    carbs_per_100g DECIMAL(5,2),
    fat_per_100g DECIMAL(5,2),
    fiber_per_100g DECIMAL(5,2),

    -- Standard-Einheit
    default_unit TEXT DEFAULT 'g' CHECK(default_unit IN ('g', 'ml', 'piece', 'tbsp', 'tsp', 'cup')),
    default_quantity DECIMAL(8,2) DEFAULT 100,

    -- Durchschnittspreis (für Kosten-Schätzung)
    avg_price_per_unit DECIMAL(8,2),
    price_currency TEXT DEFAULT 'EUR',

    -- Flags
    is_vegetarian INTEGER DEFAULT 0,
    is_vegan INTEGER DEFAULT 0,
    is_gluten_free INTEGER DEFAULT 0,
    is_lactose_free INTEGER DEFAULT 0,

    -- Häufige Allergene
    contains_gluten INTEGER DEFAULT 0,
    contains_lactose INTEGER DEFAULT 0,
    contains_nuts INTEGER DEFAULT 0,
    contains_soy INTEGER DEFAULT 0,
    contains_eggs INTEGER DEFAULT 0,
    contains_fish INTEGER DEFAULT 0,
    contains_shellfish INTEGER DEFAULT 0,

    -- Saison (optional)
    season_start INTEGER, -- Monat 1-12
    season_end INTEGER,   -- Monat 1-12

    is_active INTEGER DEFAULT 1,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,

    FOREIGN KEY (category_id) REFERENCES ingredient_categories(id)
);

CREATE INDEX idx_ingredients_category ON ingredients(category_id);
CREATE INDEX idx_ingredients_name ON ingredients(name);

-- ============================================
-- 4. PRÄFERENZEN (User <-> Zutaten)
-- ============================================

-- Präferenzen pro Profil für Zutaten
CREATE TABLE profile_ingredient_preferences (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    profile_id INTEGER NOT NULL,
    ingredient_id INTEGER NOT NULL,

    preference TEXT NOT NULL CHECK(preference IN (
        'favorite',    -- Bevorzugt (wird öfter vorgeschlagen)
        'neutral',     -- Standard
        'dislike',     -- Mag ich nicht (Soft ban - wird vermieden aber nicht ausgeschlossen)
        'banned'       -- Allergie/Hass (Hard ban - niemals vorschlagen)
    )),

    reason TEXT, -- Optional: "Allergie", "Schmeckt nicht", etc.
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME DEFAULT CURRENT_TIMESTAMP,

    UNIQUE(profile_id, ingredient_id),
    FOREIGN KEY (profile_id) REFERENCES profiles(id) ON DELETE CASCADE,
    FOREIGN KEY (ingredient_id) REFERENCES ingredients(id) ON DELETE CASCADE
);

-- Präferenzen pro Profil für ganze Kategorien
CREATE TABLE profile_category_preferences (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    profile_id INTEGER NOT NULL,
    category_id INTEGER NOT NULL,

    preference TEXT NOT NULL CHECK(preference IN ('favorite', 'neutral', 'dislike', 'banned')),

    reason TEXT,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,

    UNIQUE(profile_id, category_id),
    FOREIGN KEY (profile_id) REFERENCES profiles(id) ON DELETE CASCADE,
    FOREIGN KEY (category_id) REFERENCES ingredient_categories(id) ON DELETE CASCADE
);

CREATE INDEX idx_pref_ingredient_profile ON profile_ingredient_preferences(profile_id);
CREATE INDEX idx_pref_category_profile ON profile_category_preferences(profile_id);

-- ============================================
-- 5. REZEPTE
-- ============================================

-- Rezept-Basis
CREATE TABLE recipes (
    id INTEGER PRIMARY KEY AUTOINCREMENT,

    -- Basis-Info
    name TEXT NOT NULL,
    name_de TEXT NOT NULL,
    description TEXT,
    description_de TEXT,

    -- Kategorisierung
    meal_type TEXT NOT NULL CHECK(meal_type IN ('breakfast', 'lunch', 'dinner', 'snack')),
    cuisine TEXT, -- "italian", "german", "asian", etc.

    -- Zeiten (in Minuten)
    prep_time_min INTEGER,
    cook_time_min INTEGER,
    total_time_min INTEGER,

    -- Schwierigkeit
    difficulty TEXT DEFAULT 'medium' CHECK(difficulty IN ('easy', 'medium', 'hard')),

    -- Basis-Portionen (das Rezept ist für X Portionen geschrieben)
    base_servings INTEGER DEFAULT 4,

    -- Nährwerte PRO PORTION (bei base_servings)
    calories_per_serving INTEGER,
    protein_per_serving DECIMAL(5,2),
    carbs_per_serving DECIMAL(5,2),
    fat_per_serving DECIMAL(5,2),

    -- Skalierbarkeits-Info (WICHTIG für die Engine!)
    is_scalable INTEGER DEFAULT 1, -- Kann das Rezept einfach skaliert werden?
    scalable_components TEXT, -- JSON: Welche Komponenten sind skalierbar?
    -- z.B. {"main": false, "side": true, "sauce": false}

    -- Anweisungen
    instructions TEXT, -- JSON array mit Schritten
    tips TEXT, -- Zusätzliche Tipps

    -- Media
    image_url TEXT,
    video_url TEXT,

    -- Flags
    is_vegetarian INTEGER DEFAULT 0,
    is_vegan INTEGER DEFAULT 0,
    is_gluten_free INTEGER DEFAULT 0,
    is_quick_meal INTEGER DEFAULT 0, -- < 30 min
    is_budget_friendly INTEGER DEFAULT 0,
    is_family_friendly INTEGER DEFAULT 1,

    -- Source
    source_url TEXT,
    source_name TEXT,

    -- Admin
    is_active INTEGER DEFAULT 1,
    is_approved INTEGER DEFAULT 0, -- Muss von Admin freigegeben werden
    created_by INTEGER, -- User ID wenn von User erstellt
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME DEFAULT CURRENT_TIMESTAMP,

    FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL
);

CREATE INDEX idx_recipes_meal_type ON recipes(meal_type);
CREATE INDEX idx_recipes_active ON recipes(is_active, is_approved);

-- Rezept-Zutaten (Many-to-Many mit Details)
CREATE TABLE recipe_ingredients (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    recipe_id INTEGER NOT NULL,
    ingredient_id INTEGER NOT NULL,

    -- Menge für base_servings
    quantity DECIMAL(8,2) NOT NULL,
    unit TEXT DEFAULT 'g',

    -- Komponenten-Zuordnung (für Skalierung)
    component TEXT DEFAULT 'main' CHECK(component IN (
        'main',      -- Hauptkomponente (z.B. Fleisch) - oft fix
        'side',      -- Beilage (Reis, Kartoffeln) - gut skalierbar
        'sauce',     -- Sauce - meist fix
        'garnish',   -- Garnitur - meist fix
        'optional'   -- Optional
    )),

    -- Ist diese Zutat optional?
    is_optional INTEGER DEFAULT 0,

    -- Notizen (z.B. "gewürfelt", "frisch")
    preparation_note TEXT,

    -- Reihenfolge für Anzeige
    sort_order INTEGER DEFAULT 0,

    FOREIGN KEY (recipe_id) REFERENCES recipes(id) ON DELETE CASCADE,
    FOREIGN KEY (ingredient_id) REFERENCES ingredients(id)
);

CREATE INDEX idx_recipe_ingredients_recipe ON recipe_ingredients(recipe_id);

-- Rezept-Tags (für Suche und Filterung)
CREATE TABLE recipe_tags (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    recipe_id INTEGER NOT NULL,
    tag TEXT NOT NULL,

    UNIQUE(recipe_id, tag),
    FOREIGN KEY (recipe_id) REFERENCES recipes(id) ON DELETE CASCADE
);

-- ============================================
-- 6. MEAL PLANS (Wochenpläne)
-- ============================================

-- Wochenplan für eine Familie
CREATE TABLE meal_plans (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    family_id INTEGER NOT NULL,

    -- Zeitraum
    week_start DATE NOT NULL, -- Montag der Woche
    week_end DATE NOT NULL,   -- Sonntag der Woche

    -- Generation Info
    generated_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    generated_by TEXT DEFAULT 'ai' CHECK(generated_by IN ('ai', 'manual', 'hybrid')),
    ai_model TEXT, -- z.B. "gpt-4"
    generation_prompt TEXT, -- Der verwendete Prompt (für Debugging)

    -- Status
    status TEXT DEFAULT 'draft' CHECK(status IN ('draft', 'active', 'completed', 'archived')),

    -- Feedback
    rating INTEGER CHECK(rating BETWEEN 1 AND 5),
    feedback_notes TEXT,

    -- Email-Versand
    email_sent_at DATETIME,
    email_status TEXT CHECK(email_status IN ('pending', 'sent', 'failed')),

    -- Kosten-Schätzung
    estimated_cost DECIMAL(10,2),
    actual_cost DECIMAL(10,2),

    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,

    UNIQUE(family_id, week_start),
    FOREIGN KEY (family_id) REFERENCES families(id) ON DELETE CASCADE
);

CREATE INDEX idx_meal_plans_family ON meal_plans(family_id);
CREATE INDEX idx_meal_plans_week ON meal_plans(week_start);

-- Einzelne Mahlzeiten im Plan
CREATE TABLE meal_plan_items (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    meal_plan_id INTEGER NOT NULL,
    recipe_id INTEGER NOT NULL,

    -- Wann
    day_of_week INTEGER NOT NULL CHECK(day_of_week BETWEEN 1 AND 7), -- 1=Montag
    meal_type TEXT NOT NULL CHECK(meal_type IN ('breakfast', 'lunch', 'dinner', 'snack')),

    -- Notizen
    notes TEXT,

    -- Status
    is_cooked INTEGER DEFAULT 0,
    cooked_at DATETIME,

    -- Reihenfolge (falls mehrere Gerichte pro Mahlzeit)
    sort_order INTEGER DEFAULT 0,

    FOREIGN KEY (meal_plan_id) REFERENCES meal_plans(id) ON DELETE CASCADE,
    FOREIGN KEY (recipe_id) REFERENCES recipes(id)
);

CREATE INDEX idx_meal_plan_items_plan ON meal_plan_items(meal_plan_id);

-- Portionen pro Person für jede Mahlzeit
-- KRITISCH: Hier wird die Skalierung pro Person gespeichert!
CREATE TABLE meal_plan_portions (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    meal_plan_item_id INTEGER NOT NULL,
    profile_id INTEGER NOT NULL,

    -- Skalierungsfaktor relativ zur Basis-Portion
    -- 1.0 = normale Portion, 1.5 = 150%, 0.75 = 75%
    portion_multiplier DECIMAL(4,2) DEFAULT 1.0,

    -- Berechnete Kalorien für diese Person
    calculated_calories INTEGER,

    -- Modifikationen für diese Person
    modifications TEXT, -- JSON: {"extra_rice": true, "no_sauce": true}

    -- Hat die Person diese Mahlzeit gegessen?
    is_eaten INTEGER DEFAULT 0,
    eaten_at DATETIME,

    -- Feedback
    rating INTEGER CHECK(rating BETWEEN 1 AND 5),

    UNIQUE(meal_plan_item_id, profile_id),
    FOREIGN KEY (meal_plan_item_id) REFERENCES meal_plan_items(id) ON DELETE CASCADE,
    FOREIGN KEY (profile_id) REFERENCES profiles(id) ON DELETE CASCADE
);

-- ============================================
-- 7. INVENTAR & EINKAUFSLISTE
-- ============================================

-- Familien-Inventar (was ist vorhanden)
CREATE TABLE inventory (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    family_id INTEGER NOT NULL,
    ingredient_id INTEGER NOT NULL,

    -- Menge
    quantity DECIMAL(10,2) NOT NULL,
    unit TEXT DEFAULT 'g',

    -- Ablaufdatum (optional)
    expires_at DATE,

    -- Lagerort
    storage_location TEXT CHECK(storage_location IN ('fridge', 'freezer', 'pantry', 'other')),

    -- Zuletzt aktualisiert
    updated_at DATETIME DEFAULT CURRENT_TIMESTAMP,

    UNIQUE(family_id, ingredient_id),
    FOREIGN KEY (family_id) REFERENCES families(id) ON DELETE CASCADE,
    FOREIGN KEY (ingredient_id) REFERENCES ingredients(id)
);

CREATE INDEX idx_inventory_family ON inventory(family_id);

-- Einkaufslisten
CREATE TABLE shopping_lists (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    family_id INTEGER NOT NULL,
    meal_plan_id INTEGER, -- Kann mit Meal Plan verknüpft sein

    name TEXT,

    -- Status
    status TEXT DEFAULT 'active' CHECK(status IN ('draft', 'active', 'completed')),

    -- Kosten
    estimated_cost DECIMAL(10,2),
    actual_cost DECIMAL(10,2),

    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    completed_at DATETIME,

    FOREIGN KEY (family_id) REFERENCES families(id) ON DELETE CASCADE,
    FOREIGN KEY (meal_plan_id) REFERENCES meal_plans(id) ON DELETE SET NULL
);

-- Einkaufslisten-Items
CREATE TABLE shopping_list_items (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    shopping_list_id INTEGER NOT NULL,
    ingredient_id INTEGER NOT NULL,

    -- Benötigte Menge
    quantity_needed DECIMAL(10,2) NOT NULL,
    unit TEXT DEFAULT 'g',

    -- Bereits vorhanden (aus Inventar)
    quantity_in_inventory DECIMAL(10,2) DEFAULT 0,

    -- Zu kaufen
    quantity_to_buy DECIMAL(10,2) NOT NULL,

    -- Preis
    estimated_price DECIMAL(8,2),
    actual_price DECIMAL(8,2),

    -- Status
    is_purchased INTEGER DEFAULT 0,
    purchased_at DATETIME,

    -- Notizen
    notes TEXT,

    FOREIGN KEY (shopping_list_id) REFERENCES shopping_lists(id) ON DELETE CASCADE,
    FOREIGN KEY (ingredient_id) REFERENCES ingredients(id)
);

CREATE INDEX idx_shopping_items_list ON shopping_list_items(shopping_list_id);

-- ============================================
-- 8. STRIPE & PAYMENTS
-- ============================================

CREATE TABLE payments (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    family_id INTEGER NOT NULL,

    -- Stripe IDs
    stripe_payment_intent_id TEXT UNIQUE,
    stripe_invoice_id TEXT,

    -- Betrag
    amount INTEGER NOT NULL, -- In Cents
    currency TEXT DEFAULT 'eur',

    -- Status
    status TEXT DEFAULT 'pending' CHECK(status IN ('pending', 'succeeded', 'failed', 'refunded')),

    -- Beschreibung
    description TEXT,

    -- Timestamps
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    paid_at DATETIME,

    FOREIGN KEY (family_id) REFERENCES families(id) ON DELETE CASCADE
);

CREATE TABLE subscription_history (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    family_id INTEGER NOT NULL,

    plan TEXT NOT NULL,
    status TEXT NOT NULL,

    started_at DATETIME NOT NULL,
    ended_at DATETIME,

    stripe_subscription_id TEXT,

    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,

    FOREIGN KEY (family_id) REFERENCES families(id) ON DELETE CASCADE
);

-- ============================================
-- 9. ADMIN & SYSTEM
-- ============================================

-- Admin-User (separates Login)
CREATE TABLE admins (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    email TEXT UNIQUE NOT NULL,
    password_hash TEXT NOT NULL,
    name TEXT NOT NULL,

    role TEXT DEFAULT 'editor' CHECK(role IN ('super_admin', 'admin', 'editor')),

    is_active INTEGER DEFAULT 1,
    last_login_at DATETIME,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP
);

-- System-Logs
CREATE TABLE system_logs (
    id INTEGER PRIMARY KEY AUTOINCREMENT,

    level TEXT DEFAULT 'info' CHECK(level IN ('debug', 'info', 'warning', 'error', 'critical')),
    category TEXT, -- 'auth', 'payment', 'meal_plan', 'email', etc.
    message TEXT NOT NULL,
    context TEXT, -- JSON mit zusätzlichen Daten

    user_id INTEGER,
    family_id INTEGER,

    ip_address TEXT,
    user_agent TEXT,

    created_at DATETIME DEFAULT CURRENT_TIMESTAMP
);

CREATE INDEX idx_logs_level ON system_logs(level);
CREATE INDEX idx_logs_category ON system_logs(category);
CREATE INDEX idx_logs_created ON system_logs(created_at);

-- Email-Queue
CREATE TABLE email_queue (
    id INTEGER PRIMARY KEY AUTOINCREMENT,

    to_email TEXT NOT NULL,
    to_name TEXT,

    subject TEXT NOT NULL,
    body_html TEXT NOT NULL,
    body_text TEXT,

    -- Status
    status TEXT DEFAULT 'pending' CHECK(status IN ('pending', 'sending', 'sent', 'failed')),
    attempts INTEGER DEFAULT 0,
    max_attempts INTEGER DEFAULT 3,

    -- Fehler
    last_error TEXT,

    -- Scheduling
    scheduled_for DATETIME DEFAULT CURRENT_TIMESTAMP,
    sent_at DATETIME,

    -- Meta
    email_type TEXT, -- 'meal_plan', 'welcome', 'password_reset', etc.
    related_id INTEGER, -- z.B. meal_plan_id

    created_at DATETIME DEFAULT CURRENT_TIMESTAMP
);

CREATE INDEX idx_email_queue_status ON email_queue(status, scheduled_for);

-- ============================================
-- 10. VIEWS FÜR HÄUFIGE ABFRAGEN
-- ============================================

-- View: Familienmitglieder mit Kalorien-Zielen
CREATE VIEW v_family_profiles AS
SELECT
    f.id as family_id,
    f.family_name,
    p.id as profile_id,
    p.display_name,
    p.gender,
    p.current_weight_kg,
    p.goal,
    p.target_calories,
    p.target_protein_g,
    p.is_active
FROM families f
JOIN profiles p ON p.family_id = f.id
WHERE p.is_active = 1;

-- View: Rezepte mit Zutaten-Anzahl
CREATE VIEW v_recipes_summary AS
SELECT
    r.*,
    COUNT(DISTINCT ri.ingredient_id) as ingredient_count,
    GROUP_CONCAT(DISTINCT rt.tag) as tags
FROM recipes r
LEFT JOIN recipe_ingredients ri ON ri.recipe_id = r.id
LEFT JOIN recipe_tags rt ON rt.recipe_id = r.id
WHERE r.is_active = 1 AND r.is_approved = 1
GROUP BY r.id;

-- View: Aktuelle Wochenpläne
CREATE VIEW v_current_meal_plans AS
SELECT
    mp.*,
    f.family_name,
    COUNT(DISTINCT mpi.id) as meal_count
FROM meal_plans mp
JOIN families f ON f.id = mp.family_id
LEFT JOIN meal_plan_items mpi ON mpi.meal_plan_id = mp.id
WHERE mp.week_start <= DATE('now')
  AND mp.week_end >= DATE('now')
GROUP BY mp.id;
