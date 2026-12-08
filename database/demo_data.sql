-- Demo data for hotel_db. Run AFTER your schema file, on the same fresh database.
USE hotel_db;

INSERT INTO room_types (name, slug, short_desc, description, base_price, max_adults, max_children, bed_config, size_sqm, view_type, cover_image, sort_order) VALUES
('Deluxe King', 'deluxe-king', 'A refined retreat with a king bed and marble bath.', 'A refined retreat with a king bed, marble bath and a view of the gardens.', 150000, 2, 1, '1 King', 32, 'Garden', 'img/room-deluxe.jpg', 1),
('Premier Suite', 'premier-suite', 'Separate living area, soaking tub and private balcony.', 'Separate living area, soaking tub and a private balcony over the city.', 280000, 3, 1, '1 King + Sofa bed', 58, 'City', 'img/room-premier.jpg', 2),
('Executive Room', 'executive-room', 'Built for business travellers, with a work desk and lounge access.', 'Built for business travellers with a work desk, fast Wi-Fi and lounge access.', 95000, 2, 0, '1 Queen', 26, 'City', 'img/room-executive.jpg', 3),
('Royal Villa', 'royal-villa', 'A private villa with a plunge pool and dedicated concierge.', 'A private villa with a plunge pool, garden terrace and dedicated concierge.', 650000, 4, 2, '2 King', 140, 'Garden', 'img/room-villa.jpg', 4);

INSERT INTO rooms (room_type_id, room_number, floor)
SELECT id, '101', 1 FROM room_types WHERE slug = 'deluxe-king' UNION ALL
SELECT id, '102', 1 FROM room_types WHERE slug = 'deluxe-king' UNION ALL
SELECT id, '103', 1 FROM room_types WHERE slug = 'deluxe-king' UNION ALL
SELECT id, '104', 1 FROM room_types WHERE slug = 'executive-room' UNION ALL
SELECT id, '105', 1 FROM room_types WHERE slug = 'executive-room' UNION ALL
SELECT id, '201', 2 FROM room_types WHERE slug = 'premier-suite' UNION ALL
SELECT id, '202', 2 FROM room_types WHERE slug = 'premier-suite' UNION ALL
SELECT id, '301', 3 FROM room_types WHERE slug = 'royal-villa';

INSERT INTO room_type_amenities (room_type_id, amenity_id)
SELECT rt.id, a.id FROM room_types rt JOIN amenities a
WHERE rt.slug = 'deluxe-king' AND a.name IN ('Free Wi-Fi','Air Conditioning','Smart TV','Mini Bar','Ensuite Bathroom','Safe');
INSERT INTO room_type_amenities (room_type_id, amenity_id)
SELECT rt.id, a.id FROM room_types rt JOIN amenities a
WHERE rt.slug = 'premier-suite' AND a.name IN ('Free Wi-Fi','Air Conditioning','Smart TV','Mini Bar','Private Balcony','Room Service','Ensuite Bathroom','Safe');
INSERT INTO room_type_amenities (room_type_id, amenity_id)
SELECT rt.id, a.id FROM room_types rt JOIN amenities a
WHERE rt.slug = 'executive-room' AND a.name IN ('Free Wi-Fi','Air Conditioning','Smart TV','Ensuite Bathroom');
INSERT INTO room_type_amenities (room_type_id, amenity_id)
SELECT rt.id, a.id FROM room_types rt JOIN amenities a
WHERE rt.slug = 'royal-villa' AND a.name IN ('Free Wi-Fi','Air Conditioning','Smart TV','Mini Bar','Private Balcony','Room Service','Ensuite Bathroom','Safe');

-- Festive peak: 30% above base from 15 Dec to 5 Jan
INSERT INTO seasonal_rates (room_type_id, name, start_date, end_date, price, priority)
SELECT id, 'Festive Peak', '2026-12-15', '2027-01-05', ROUND(base_price * 1.3, 2), 2 FROM room_types;

INSERT INTO gallery_images (category, path, caption, sort_order) VALUES
('lobby', 'img/gallery-1.jpg', 'Grand Lobby', 1),
('resort', 'img/gallery-2.jpg', 'Infinity Pool', 2),
('rooms', 'img/gallery-3.jpg', 'Signature Suite', 3),
('dining', 'img/gallery-4.jpg', 'Fine Dining', 4),
('resort', 'img/gallery-5.jpg', 'Spa & Wellness', 5),
('resort', 'img/gallery-6.jpg', 'Garden Terrace', 6);

INSERT INTO services (category_id, name, description, price, pricing_unit)
SELECT id, 'Airport Pickup', 'Private chauffeur from Murtala Muhammed Airport', 35000, 'per_stay' FROM service_categories WHERE name = 'Transport';
INSERT INTO services (category_id, name, description, price, pricing_unit)
SELECT id, 'Spa Massage', '60-minute signature massage', 45000, 'per_person' FROM service_categories WHERE name = 'Spa & Wellness';
INSERT INTO services (category_id, name, description, price, pricing_unit)
SELECT id, 'Laundry', 'Per item, same-day service', 5000, 'per_item' FROM service_categories WHERE name = 'Laundry';
INSERT INTO services (category_id, name, description, price, pricing_unit)
SELECT id, 'Dinner Set Menu', 'Three-course menu at The Terrace', 25000, 'per_person' FROM service_categories WHERE name = 'Dining';
