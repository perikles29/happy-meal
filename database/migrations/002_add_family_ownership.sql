-- Migration: Add family ownership to ingredients and recipes
-- family_id = NULL means system/global (read-only)
-- family_id = X means owned by family X (editable by that family)

-- Add family_id to ingredients
ALTER TABLE ingredients ADD COLUMN family_id INTEGER REFERENCES families(id) ON DELETE CASCADE;

-- Add family_id to recipes
ALTER TABLE recipes ADD COLUMN family_id INTEGER REFERENCES families(id) ON DELETE CASCADE;

-- Create indexes for faster queries
CREATE INDEX idx_ingredients_family ON ingredients(family_id);
CREATE INDEX idx_recipes_family ON recipes(family_id);

-- Note: Existing rows will have family_id = NULL (system/global)
