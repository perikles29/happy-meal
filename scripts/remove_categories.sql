-- Remove unnecessary categories and their ingredients
-- Run this on the live database

-- First delete ingredients in these categories
DELETE FROM ingredients WHERE category_id IN (
    SELECT id FROM ingredient_categories WHERE name IN ('beverages', 'spices', 'sauces', 'other')
);

-- Delete any preferences for those ingredients (they're already gone, but clean up)
DELETE FROM profile_ingredient_preferences WHERE ingredient_id NOT IN (SELECT id FROM ingredients);

-- Delete recipe ingredients that reference deleted ingredients
DELETE FROM recipe_ingredients WHERE ingredient_id NOT IN (SELECT id FROM ingredients);

-- Now delete the categories
DELETE FROM ingredient_categories WHERE name IN ('beverages', 'spices', 'sauces', 'other');

-- Show remaining categories
SELECT * FROM ingredient_categories ORDER BY sort_order;
