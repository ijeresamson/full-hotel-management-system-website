-- Run ONCE on hotel_db (after your earlier updates).
USE hotel_db;

-- 1. Photo for each service (shown on the public Services page)
ALTER TABLE services ADD COLUMN image VARCHAR(255) NULL AFTER description;

-- 2. Role access: each role gets what it needs to do its job.
--    Safe to run again: INSERT IGNORE skips anything already set.
INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r JOIN permissions p
WHERE (r.slug = 'receptionist' AND p.slug IN ('content.manage','rooms.view','payments.view','payments.record','dashboard.view'))
   OR (r.slug = 'housekeeping' AND p.slug IN ('dashboard.view','rooms.view','housekeeping.manage','maintenance.manage'))
   OR (r.slug = 'accountant' AND p.slug IN ('dashboard.view','reservations.view','payments.view','payments.record','payments.refund','invoices.manage','reports.view'))
   OR (r.slug = 'manager' AND p.slug IN ('payments.refund','reports.view','content.manage','rooms.manage','housekeeping.manage','maintenance.manage','reservations.view'));
