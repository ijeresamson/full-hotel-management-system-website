-- Run once in phpMyAdmin (database hotel_db).
-- Adds the number of physical rooms of each room type.
ALTER TABLE room_types ADD COLUMN IF NOT EXISTS units SMALLINT UNSIGNED NOT NULL DEFAULT 0 AFTER is_active;
-- Existing types start with their current number of rooms, so nothing is lost.
UPDATE room_types rt
SET rt.units = (SELECT COUNT(*) FROM rooms r WHERE r.room_type_id = rt.id AND r.deleted_at IS NULL)
WHERE rt.units = 0;
