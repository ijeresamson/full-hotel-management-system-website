-- Run ONCE on your existing hotel_db (adds the pool settings used by the new pool page).
USE hotel_db;
INSERT IGNORE INTO settings (`key`, `value`) VALUES
  ('pool_open', '07:00'),
  ('pool_close', '20:00'),
  ('pool_day_price', '15000'),
  ('pool_image', 'img/gallery-2.jpg'),
  ('pool_description', 'An infinity-edge pool overlooking the gardens and skyline, with shaded loungers, cold towels and a poolside bar.'),
  ('hotel_phone', '+234 000 000 0000');
