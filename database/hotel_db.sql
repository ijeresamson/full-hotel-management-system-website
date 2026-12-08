-- =====================================================================
--  GRAND HOTEL & RESORT - COMPLETE DATABASE (hotel_db)
--  One file. Run it ONCE on a fresh server, top to bottom:
--      mysql -u root -p < hotel_db.sql
--  Then optionally load the demo data:
--      mysql -u root -p hotel_db < demo_data.sql
--  Requires MySQL 8.0.16+ (CHECK constraints are enforced).
--  Conventions: money = DECIMAL(12,2), timestamps stored in UTC.
-- =====================================================================

CREATE DATABASE IF NOT EXISTS hotel_db
  CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE hotel_db;

SET FOREIGN_KEY_CHECKS = 0;

-- ---------------------------------------------------------------------
-- 1. STAFF, ROLES AND PERMISSIONS
-- ---------------------------------------------------------------------
CREATE TABLE roles (
  id          TINYINT UNSIGNED PRIMARY KEY AUTO_INCREMENT,
  slug        VARCHAR(30)  NOT NULL UNIQUE,
  name        VARCHAR(60)  NOT NULL,
  description VARCHAR(255) NULL
) ENGINE=InnoDB;

CREATE TABLE permissions (
  id    SMALLINT UNSIGNED PRIMARY KEY AUTO_INCREMENT,
  slug  VARCHAR(60)  NOT NULL UNIQUE,
  label VARCHAR(100) NOT NULL
) ENGINE=InnoDB;

CREATE TABLE role_permissions (
  role_id       TINYINT UNSIGNED  NOT NULL,
  permission_id SMALLINT UNSIGNED NOT NULL,
  PRIMARY KEY (role_id, permission_id),
  FOREIGN KEY (role_id)       REFERENCES roles(id)       ON DELETE CASCADE,
  FOREIGN KEY (permission_id) REFERENCES permissions(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE users (
  id                INT UNSIGNED PRIMARY KEY AUTO_INCREMENT,
  role_id           TINYINT UNSIGNED NOT NULL,
  first_name        VARCHAR(60)  NOT NULL,
  last_name         VARCHAR(60)  NOT NULL,
  email             VARCHAR(190) NOT NULL UNIQUE,
  phone             VARCHAR(30)  NULL,
  password_hash     VARCHAR(255) NOT NULL,          -- created with password_hash()
  avatar_path       VARCHAR(255) NULL,
  is_active         TINYINT(1)   NOT NULL DEFAULT 1,
  email_verified_at DATETIME     NULL,
  last_login_at     DATETIME     NULL,
  failed_logins     TINYINT UNSIGNED NOT NULL DEFAULT 0,
  locked_until      DATETIME     NULL,
  created_at        DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at        DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  deleted_at        DATETIME     NULL,
  FOREIGN KEY (role_id) REFERENCES roles(id),
  INDEX idx_users_role (role_id)
) ENGINE=InnoDB;

-- Email verification and password reset tokens (hashes only, never the raw token).
CREATE TABLE account_tokens (
  id         BIGINT UNSIGNED PRIMARY KEY AUTO_INCREMENT,
  user_id    INT UNSIGNED NOT NULL,
  purpose    ENUM('email_verification','password_reset') NOT NULL,
  token_hash CHAR(64)  NOT NULL,
  expires_at DATETIME  NOT NULL,
  used_at    DATETIME  NULL,
  created_at DATETIME  NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
  UNIQUE KEY uq_account_token_hash (token_hash),
  INDEX idx_account_tokens_user (user_id, purpose, expires_at)
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- 2. GUESTS
-- ---------------------------------------------------------------------
CREATE TABLE guests (
  id            INT UNSIGNED PRIMARY KEY AUTO_INCREMENT,
  user_id       INT UNSIGNED NULL,                 -- set when the guest has an online account
  first_name    VARCHAR(60)  NOT NULL,
  last_name     VARCHAR(60)  NOT NULL,
  email         VARCHAR(190) NULL,
  phone         VARCHAR(30)  NULL,
  nationality   VARCHAR(60)  NULL,
  id_type       ENUM('passport','national_id','drivers_license','other') NULL,
  id_number     VARCHAR(60)  NULL,
  date_of_birth DATE         NULL,
  address       VARCHAR(255) NULL,
  city          VARCHAR(80)  NULL,
  country       VARCHAR(80)  NULL,
  preferences   TEXT         NULL,
  vip_level     TINYINT UNSIGNED NOT NULL DEFAULT 0,
  notes         TEXT         NULL,
  created_at    DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at    DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  deleted_at    DATETIME     NULL,
  FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL,
  INDEX idx_guest_email (email),
  INDEX idx_guest_phone (phone),
  INDEX idx_guest_name (last_name, first_name),
  INDEX idx_guest_user (user_id)
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- 3. ROOMS AND INVENTORY
-- ---------------------------------------------------------------------
CREATE TABLE amenities (
  id   SMALLINT UNSIGNED PRIMARY KEY AUTO_INCREMENT,
  name VARCHAR(80) NOT NULL UNIQUE,
  icon VARCHAR(40) NULL
) ENGINE=InnoDB;

CREATE TABLE room_types (
  id           SMALLINT UNSIGNED PRIMARY KEY AUTO_INCREMENT,
  name         VARCHAR(100) NOT NULL,
  slug         VARCHAR(120) NOT NULL UNIQUE,
  short_desc   VARCHAR(255) NULL,
  description  TEXT         NULL,
  base_price   DECIMAL(12,2) NOT NULL,
  max_adults   TINYINT UNSIGNED NOT NULL DEFAULT 2,
  max_children TINYINT UNSIGNED NOT NULL DEFAULT 0,
  bed_config   VARCHAR(80)  NULL,
  size_sqm     SMALLINT UNSIGNED NULL,
  view_type    VARCHAR(60)  NULL,
  cover_image  VARCHAR(255) NULL,
  is_active    TINYINT(1)   NOT NULL DEFAULT 1,
  units        SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  sort_order   SMALLINT     NOT NULL DEFAULT 0,
  created_at   DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at   DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  deleted_at   DATETIME     NULL,
  CONSTRAINT chk_room_base_price CHECK (base_price >= 0),
  CONSTRAINT chk_room_capacity   CHECK (max_adults > 0)
) ENGINE=InnoDB;

CREATE TABLE room_type_amenities (
  room_type_id SMALLINT UNSIGNED NOT NULL,
  amenity_id   SMALLINT UNSIGNED NOT NULL,
  PRIMARY KEY (room_type_id, amenity_id),
  FOREIGN KEY (room_type_id) REFERENCES room_types(id) ON DELETE CASCADE,
  FOREIGN KEY (amenity_id)   REFERENCES amenities(id)  ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE room_type_images (
  id           INT UNSIGNED PRIMARY KEY AUTO_INCREMENT,
  room_type_id SMALLINT UNSIGNED NOT NULL,
  path         VARCHAR(255) NOT NULL,
  alt_text     VARCHAR(160) NULL,
  sort_order   SMALLINT NOT NULL DEFAULT 0,
  FOREIGN KEY (room_type_id) REFERENCES room_types(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE rooms (
  id                  INT UNSIGNED PRIMARY KEY AUTO_INCREMENT,
  room_type_id        SMALLINT UNSIGNED NOT NULL,
  room_number         VARCHAR(10) NOT NULL UNIQUE,
  floor               TINYINT NOT NULL DEFAULT 1,
  status              ENUM('available','occupied','maintenance','out_of_service') NOT NULL DEFAULT 'available',
  housekeeping_status ENUM('clean','dirty','inspected','cleaning') NOT NULL DEFAULT 'clean',
  notes               VARCHAR(255) NULL,
  created_at          DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at          DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  deleted_at          DATETIME NULL,
  FOREIGN KEY (room_type_id) REFERENCES room_types(id),
  INDEX idx_rooms_type_status (room_type_id, status),
  INDEX idx_rooms_housekeeping (housekeeping_status, status)
) ENGINE=InnoDB;

-- Seasonal and event prices. Higher priority wins when periods overlap.
CREATE TABLE seasonal_rates (
  id           INT UNSIGNED PRIMARY KEY AUTO_INCREMENT,
  room_type_id SMALLINT UNSIGNED NOT NULL,
  name         VARCHAR(80) NOT NULL,
  start_date   DATE NOT NULL,
  end_date     DATE NOT NULL,
  days_of_week SET('mon','tue','wed','thu','fri','sat','sun') NULL,  -- NULL = every day
  price        DECIMAL(12,2) NOT NULL,
  min_stay     TINYINT UNSIGNED NOT NULL DEFAULT 1,
  priority     TINYINT UNSIGNED NOT NULL DEFAULT 1,
  is_active    TINYINT(1) NOT NULL DEFAULT 1,
  FOREIGN KEY (room_type_id) REFERENCES room_types(id) ON DELETE CASCADE,
  INDEX idx_rates_lookup (room_type_id, start_date, end_date),
  CONSTRAINT chk_season_dates CHECK (end_date >= start_date),
  CONSTRAINT chk_season_price CHECK (price >= 0)
) ENGINE=InnoDB;

-- Dates a room is taken out of sale (renovation, owner stay). end_date is exclusive.
CREATE TABLE room_blocks (
  id         INT UNSIGNED PRIMARY KEY AUTO_INCREMENT,
  room_id    INT UNSIGNED NOT NULL,
  start_date DATE NOT NULL,
  end_date   DATE NOT NULL,
  reason     VARCHAR(255) NULL,
  created_by INT UNSIGNED NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (room_id)    REFERENCES rooms(id) ON DELETE CASCADE,
  FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL,
  INDEX idx_blocks_range (room_id, start_date, end_date)
) ENGINE=InnoDB;

-- Room status history (staff rooms page).
CREATE TABLE room_status_history (
  id         BIGINT UNSIGNED PRIMARY KEY AUTO_INCREMENT,
  room_id    INT UNSIGNED NOT NULL,
  old_status VARCHAR(30) NULL,
  new_status VARCHAR(30) NOT NULL,
  changed_by INT UNSIGNED NULL,
  note       VARCHAR(255) NULL,
  changed_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (room_id)    REFERENCES rooms(id) ON DELETE CASCADE,
  FOREIGN KEY (changed_by) REFERENCES users(id) ON DELETE SET NULL,
  INDEX idx_room_history (room_id, changed_at)
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- 4. RESERVATIONS
-- ---------------------------------------------------------------------
CREATE TABLE coupons (
  id         INT UNSIGNED PRIMARY KEY AUTO_INCREMENT,
  code       VARCHAR(40) NOT NULL UNIQUE,
  type       ENUM('percent','fixed') NOT NULL,
  value      DECIMAL(10,2) NOT NULL,
  min_nights TINYINT UNSIGNED NOT NULL DEFAULT 1,
  max_uses   INT UNSIGNED NULL,
  used_count INT UNSIGNED NOT NULL DEFAULT 0,
  valid_from DATE NULL,
  valid_to   DATE NULL,
  is_active  TINYINT(1) NOT NULL DEFAULT 1,
  CONSTRAINT chk_coupon_value CHECK (value > 0)
) ENGINE=InnoDB;

CREATE TABLE reservations (
  id                 INT UNSIGNED PRIMARY KEY AUTO_INCREMENT,
  reference          VARCHAR(20) NOT NULL UNIQUE,        -- e.g. GH-2611-8F3KQ2AB
  guest_id           INT UNSIGNED NOT NULL,
  created_by         INT UNSIGNED NULL,                  -- staff user; NULL = online booking
  source             ENUM('website','front_desk','phone','walk_in','ota') NOT NULL DEFAULT 'website',
  check_in           DATE NOT NULL,
  check_out          DATE NOT NULL,                      -- exclusive
  nights             SMALLINT UNSIGNED NOT NULL,
  adults             TINYINT UNSIGNED NOT NULL DEFAULT 1,
  children           TINYINT UNSIGNED NOT NULL DEFAULT 0,
  status             ENUM('pending','confirmed','checked_in','checked_out',
                          'cancelled','no_show','expired') NOT NULL DEFAULT 'pending',
  payment_method     ENUM('online','pay_on_arrival') NOT NULL,
  payment_status     ENUM('unpaid','partial','paid','refunded','partially_refunded') NOT NULL DEFAULT 'unpaid',
  coupon_id          INT UNSIGNED NULL,
  subtotal           DECIMAL(12,2) NOT NULL DEFAULT 0,
  discount_total     DECIMAL(12,2) NOT NULL DEFAULT 0,
  tax_total          DECIMAL(12,2) NOT NULL DEFAULT 0,
  total_amount       DECIMAL(12,2) NOT NULL DEFAULT 0,
  currency           CHAR(3) NOT NULL DEFAULT 'NGN',
  hold_expires_at    DATETIME NULL,                      -- unpaid online holds release after this
  special_requests   TEXT NULL,
  arrival_time       TIME NULL,
  actual_check_in    DATETIME NULL,
  actual_check_out   DATETIME NULL,
  confirmed_at       DATETIME NULL,
  expired_at         DATETIME NULL,
  cancelled_at       DATETIME NULL,
  cancel_reason      VARCHAR(255) NULL,
  cancellation_refund_amount DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  created_at         DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at         DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  FOREIGN KEY (guest_id)   REFERENCES guests(id),
  FOREIGN KEY (created_by) REFERENCES users(id)   ON DELETE SET NULL,
  FOREIGN KEY (coupon_id)  REFERENCES coupons(id) ON DELETE SET NULL,
  CONSTRAINT chk_res_dates   CHECK (check_out > check_in),
  CONSTRAINT chk_res_nights  CHECK (nights > 0),
  CONSTRAINT chk_res_amounts CHECK (subtotal >= 0 AND discount_total >= 0
                                    AND tax_total >= 0 AND total_amount >= 0),
  INDEX idx_res_dates        (check_in, check_out),
  INDEX idx_res_status       (status, payment_status),
  INDEX idx_res_status_in    (status, check_in),
  INDEX idx_res_hold         (status, hold_expires_at),
  INDEX idx_res_guest        (guest_id),
  INDEX idx_res_guest_dates  (guest_id, check_in, check_out)
) ENGINE=InnoDB;

-- One reservation can hold several rooms.
CREATE TABLE reservation_rooms (
  id             INT UNSIGNED PRIMARY KEY AUTO_INCREMENT,
  reservation_id INT UNSIGNED NOT NULL,
  room_id        INT UNSIGNED NOT NULL,
  room_type_id   SMALLINT UNSIGNED NOT NULL,
  check_in       DATE NOT NULL,
  check_out      DATE NOT NULL,
  is_active      TINYINT(1) NOT NULL DEFAULT 1,       -- 0 once cancelled, expired or checked out
  nightly_rate   DECIMAL(12,2) NOT NULL,
  line_total     DECIMAL(12,2) NOT NULL,
  adults         TINYINT UNSIGNED NOT NULL DEFAULT 1,
  children       TINYINT UNSIGNED NOT NULL DEFAULT 0,
  FOREIGN KEY (reservation_id) REFERENCES reservations(id) ON DELETE CASCADE,
  FOREIGN KEY (room_id)        REFERENCES rooms(id),
  FOREIGN KEY (room_type_id)   REFERENCES room_types(id),
  UNIQUE KEY uq_reservation_room (reservation_id, room_id),
  INDEX idx_rr_overlap (room_id, is_active, check_in, check_out),
  CONSTRAINT chk_rr_dates CHECK (check_out > check_in),
  CONSTRAINT chk_rr_rate  CHECK (nightly_rate >= 0 AND line_total >= 0)
) ENGINE=InnoDB;

-- Price of each night, stored so later rate changes never alter past bookings.
CREATE TABLE reservation_nights (
  id                  INT UNSIGNED PRIMARY KEY AUTO_INCREMENT,
  reservation_room_id INT UNSIGNED NOT NULL,
  stay_date           DATE NOT NULL,
  rate                DECIMAL(12,2) NOT NULL,
  UNIQUE KEY uq_night (reservation_room_id, stay_date),
  FOREIGN KEY (reservation_room_id) REFERENCES reservation_rooms(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE reservation_guests (                    -- extra people in the room
  id             INT UNSIGNED PRIMARY KEY AUTO_INCREMENT,
  reservation_id INT UNSIGNED NOT NULL,
  full_name      VARCHAR(120) NOT NULL,
  is_child       TINYINT(1) NOT NULL DEFAULT 0,
  FOREIGN KEY (reservation_id) REFERENCES reservations(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE reservation_status_history (
  id             BIGINT UNSIGNED PRIMARY KEY AUTO_INCREMENT,
  reservation_id INT UNSIGNED NOT NULL,
  old_status     VARCHAR(30) NULL,
  new_status     VARCHAR(30) NOT NULL,
  changed_by     INT UNSIGNED NULL,
  note           VARCHAR(255) NULL,
  changed_at     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (reservation_id) REFERENCES reservations(id) ON DELETE CASCADE,
  FOREIGN KEY (changed_by)     REFERENCES users(id)        ON DELETE SET NULL,
  INDEX idx_res_history (reservation_id, changed_at)
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- 5. SERVICES (spa, airport transfer, dining, laundry)
-- ---------------------------------------------------------------------
CREATE TABLE service_categories (
  id   SMALLINT UNSIGNED PRIMARY KEY AUTO_INCREMENT,
  name VARCHAR(80) NOT NULL UNIQUE
) ENGINE=InnoDB;

CREATE TABLE services (
  id           INT UNSIGNED PRIMARY KEY AUTO_INCREMENT,
  category_id  SMALLINT UNSIGNED NOT NULL,
  name         VARCHAR(120) NOT NULL,
  description  VARCHAR(255) NULL,
  price        DECIMAL(12,2) NOT NULL,
  pricing_unit ENUM('per_item','per_person','per_night','per_stay') NOT NULL DEFAULT 'per_item',
  is_taxable   TINYINT(1) NOT NULL DEFAULT 1,
  is_active    TINYINT(1) NOT NULL DEFAULT 1,
  FOREIGN KEY (category_id) REFERENCES service_categories(id),
  CONSTRAINT chk_service_price CHECK (price >= 0)
) ENGINE=InnoDB;

CREATE TABLE reservation_services (
  id             INT UNSIGNED PRIMARY KEY AUTO_INCREMENT,
  reservation_id INT UNSIGNED NOT NULL,
  service_id     INT UNSIGNED NOT NULL,
  quantity       SMALLINT UNSIGNED NOT NULL DEFAULT 1,
  unit_price     DECIMAL(12,2) NOT NULL,
  total          DECIMAL(12,2) NOT NULL,
  service_date   DATE NULL,
  added_by       INT UNSIGNED NULL,
  created_at     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (reservation_id) REFERENCES reservations(id) ON DELETE CASCADE,
  FOREIGN KEY (service_id)     REFERENCES services(id),
  FOREIGN KEY (added_by)       REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- 6. BILLING AND PAYMENTS
-- ---------------------------------------------------------------------
CREATE TABLE invoices (
  id             INT UNSIGNED PRIMARY KEY AUTO_INCREMENT,
  invoice_number VARCHAR(25) NOT NULL UNIQUE,          -- INV-2026-000123
  reservation_id INT UNSIGNED NOT NULL,
  guest_id       INT UNSIGNED NOT NULL,
  status         ENUM('draft','issued','paid','void') NOT NULL DEFAULT 'draft',
  subtotal       DECIMAL(12,2) NOT NULL DEFAULT 0,
  discount_total DECIMAL(12,2) NOT NULL DEFAULT 0,
  tax_total      DECIMAL(12,2) NOT NULL DEFAULT 0,
  total          DECIMAL(12,2) NOT NULL DEFAULT 0,
  amount_paid    DECIMAL(12,2) NOT NULL DEFAULT 0,
  currency       CHAR(3) NOT NULL DEFAULT 'NGN',
  issued_at      DATETIME NULL,
  due_date       DATE NULL,
  created_at     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (reservation_id) REFERENCES reservations(id),
  FOREIGN KEY (guest_id)       REFERENCES guests(id),
  INDEX idx_inv_res (reservation_id),
  CONSTRAINT chk_invoice_amounts CHECK (subtotal >= 0 AND discount_total >= 0
                                        AND tax_total >= 0 AND total >= 0 AND amount_paid >= 0)
) ENGINE=InnoDB;

CREATE TABLE invoice_items (
  id          INT UNSIGNED PRIMARY KEY AUTO_INCREMENT,
  invoice_id  INT UNSIGNED NOT NULL,
  item_type   ENUM('room','service','tax','discount','fee') NOT NULL,
  description VARCHAR(255) NOT NULL,
  quantity    DECIMAL(8,2) NOT NULL DEFAULT 1,
  unit_price  DECIMAL(12,2) NOT NULL,
  total       DECIMAL(12,2) NOT NULL,
  FOREIGN KEY (invoice_id) REFERENCES invoices(id) ON DELETE CASCADE,
  CONSTRAINT chk_invoice_item_amounts CHECK (quantity > 0 AND unit_price >= 0 AND total >= 0)
) ENGINE=InnoDB;

-- Money actually received or returned. Only status = 'success' counts toward the balance.
CREATE TABLE payments (
  id                INT UNSIGNED PRIMARY KEY AUTO_INCREMENT,
  reservation_id    INT UNSIGNED NOT NULL,
  invoice_id        INT UNSIGNED NULL,
  type              ENUM('payment','deposit','refund') NOT NULL DEFAULT 'payment',
  method            ENUM('card','bank_transfer','ussd','cash','pos','other') NOT NULL,
  channel           ENUM('online','front_desk') NOT NULL,
  gateway           VARCHAR(30) NULL,                  -- paystack | flutterwave | stripe
  gateway_reference VARCHAR(120) NULL UNIQUE,          -- our reference sent to the gateway
  gateway_txn_id    VARCHAR(120) NULL,                 -- gateway's id (needed for refunds)
  amount            DECIMAL(12,2) NOT NULL,
  currency          CHAR(3) NOT NULL DEFAULT 'NGN',
  status            ENUM('pending','success','failed','cancelled','refunded') NOT NULL DEFAULT 'pending',
  received_by       INT UNSIGNED NULL,
  paid_at           DATETIME NULL,
  note              VARCHAR(255) NULL,
  created_at        DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (reservation_id) REFERENCES reservations(id),
  FOREIGN KEY (invoice_id)     REFERENCES invoices(id) ON DELETE SET NULL,
  FOREIGN KEY (received_by)    REFERENCES users(id)    ON DELETE SET NULL,
  INDEX idx_pay_res (reservation_id),
  INDEX idx_pay_status (status, created_at),
  INDEX idx_pay_gateway_ref (gateway, gateway_reference),
  CONSTRAINT chk_payment_amount CHECK (amount > 0)
) ENGINE=InnoDB;

-- Each time a guest starts a gateway payment. A payment counts only after it is verified.
CREATE TABLE payment_attempts (
  id               BIGINT UNSIGNED PRIMARY KEY AUTO_INCREMENT,
  reservation_id   INT UNSIGNED NOT NULL,
  gateway          VARCHAR(30)  NOT NULL,
  reference        VARCHAR(120) NOT NULL,
  amount           DECIMAL(12,2) NOT NULL,
  currency         CHAR(3) NOT NULL DEFAULT 'NGN',
  status           ENUM('initiated','pending','success','failed','abandoned') NOT NULL DEFAULT 'initiated',
  gateway_response JSON NULL,
  verified_at      DATETIME NULL,
  created_at       DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at       DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  FOREIGN KEY (reservation_id) REFERENCES reservations(id) ON DELETE CASCADE,
  UNIQUE KEY uq_payment_attempt_reference (reference),
  INDEX idx_attempt_res_status (reservation_id, status),
  CONSTRAINT chk_attempt_amount CHECK (amount > 0)
) ENGINE=InnoDB;

-- Raw gateway webhook log. A repeated event id is ignored (idempotency).
CREATE TABLE payment_webhook_events (
  id          INT UNSIGNED PRIMARY KEY AUTO_INCREMENT,
  gateway     VARCHAR(30)  NOT NULL,
  event_id    VARCHAR(120) NOT NULL,
  event_type  VARCHAR(80)  NOT NULL,
  payload     JSON NOT NULL,
  processed   TINYINT(1) NOT NULL DEFAULT 0,
  received_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_event (gateway, event_id)
) ENGINE=InnoDB;

CREATE TABLE tax_rates (
  id         SMALLINT UNSIGNED PRIMARY KEY AUTO_INCREMENT,
  name       VARCHAR(60) NOT NULL,
  rate       DECIMAL(5,2) NOT NULL,                    -- percent
  applies_to ENUM('room','service','all') NOT NULL DEFAULT 'all',
  is_active  TINYINT(1) NOT NULL DEFAULT 1
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- 7. OPERATIONS
-- ---------------------------------------------------------------------
CREATE TABLE housekeeping_tasks (
  id           INT UNSIGNED PRIMARY KEY AUTO_INCREMENT,
  room_id      INT UNSIGNED NOT NULL,
  assigned_to  INT UNSIGNED NULL,
  task_type    ENUM('checkout_clean','daily_clean','deep_clean','turndown','inspection') NOT NULL,
  status       ENUM('pending','in_progress','done','verified') NOT NULL DEFAULT 'pending',
  priority     ENUM('low','normal','high') NOT NULL DEFAULT 'normal',
  notes        VARCHAR(255) NULL,
  due_at       DATETIME NULL,
  started_at   DATETIME NULL,
  completed_at DATETIME NULL,
  created_at   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (room_id)     REFERENCES rooms(id) ON DELETE CASCADE,
  FOREIGN KEY (assigned_to) REFERENCES users(id) ON DELETE SET NULL,
  INDEX idx_hk_status (status, assigned_to)
) ENGINE=InnoDB;

CREATE TABLE maintenance_requests (
  id          INT UNSIGNED PRIMARY KEY AUTO_INCREMENT,
  room_id     INT UNSIGNED NULL,
  reported_by INT UNSIGNED NULL,
  assigned_to INT UNSIGNED NULL,
  title       VARCHAR(150) NOT NULL,
  description TEXT NULL,
  priority    ENUM('low','normal','high','urgent') NOT NULL DEFAULT 'normal',
  status      ENUM('open','in_progress','resolved','closed') NOT NULL DEFAULT 'open',
  resolved_at DATETIME NULL,
  created_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (room_id)     REFERENCES rooms(id) ON DELETE SET NULL,
  FOREIGN KEY (reported_by) REFERENCES users(id) ON DELETE SET NULL,
  FOREIGN KEY (assigned_to) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- 8. GUEST CONTENT
-- ---------------------------------------------------------------------
CREATE TABLE reviews (
  id             INT UNSIGNED PRIMARY KEY AUTO_INCREMENT,
  reservation_id INT UNSIGNED NOT NULL UNIQUE,
  guest_id       INT UNSIGNED NOT NULL,
  rating         TINYINT UNSIGNED NOT NULL,
  title          VARCHAR(120) NULL,
  comment        TEXT NULL,
  is_published   TINYINT(1) NOT NULL DEFAULT 0,
  created_at     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (reservation_id) REFERENCES reservations(id) ON DELETE CASCADE,
  FOREIGN KEY (guest_id)       REFERENCES guests(id)       ON DELETE CASCADE,
  CONSTRAINT chk_rating CHECK (rating BETWEEN 1 AND 5),
  INDEX idx_reviews_published (is_published, created_at)
) ENGINE=InnoDB;

CREATE TABLE contact_messages (
  id         INT UNSIGNED PRIMARY KEY AUTO_INCREMENT,
  name       VARCHAR(100) NOT NULL,
  email      VARCHAR(190) NOT NULL,
  subject    VARCHAR(150) NULL,
  message    TEXT NOT NULL,
  is_read    TINYINT(1) NOT NULL DEFAULT 0,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_contact_unread (is_read, created_at)
) ENGINE=InnoDB;

CREATE TABLE gallery_images (
  id         INT UNSIGNED PRIMARY KEY AUTO_INCREMENT,
  category   VARCHAR(50)  NOT NULL,
  path       VARCHAR(255) NOT NULL,
  caption    VARCHAR(160) NULL,
  sort_order SMALLINT NOT NULL DEFAULT 0
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- 9. SYSTEM
-- ---------------------------------------------------------------------
CREATE TABLE settings (
  `key`      VARCHAR(80) PRIMARY KEY,
  `value`    TEXT NULL,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB;

CREATE TABLE notifications (
  id         INT UNSIGNED PRIMARY KEY AUTO_INCREMENT,
  user_id    INT UNSIGNED NULL,
  channel    ENUM('email','sms','in_app') NOT NULL,
  template   VARCHAR(60)  NOT NULL,
  recipient  VARCHAR(190) NOT NULL,
  payload    JSON NULL,
  status     ENUM('queued','sent','failed') NOT NULL DEFAULT 'queued',
  attempts   TINYINT UNSIGNED NOT NULL DEFAULT 0,
  sent_at    DATETIME NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL,
  INDEX idx_notif_queue (status, created_at)
) ENGINE=InnoDB;

CREATE TABLE audit_logs (
  id          BIGINT UNSIGNED PRIMARY KEY AUTO_INCREMENT,
  user_id     INT UNSIGNED NULL,
  action      VARCHAR(60) NOT NULL,
  entity_type VARCHAR(40) NOT NULL,
  entity_id   INT UNSIGNED NULL,
  old_values  JSON NULL,
  new_values  JSON NULL,
  ip_address  VARCHAR(45)  NULL,
  user_agent  VARCHAR(255) NULL,
  request_id  CHAR(36)     NULL,
  created_at  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL,
  INDEX idx_audit_entity (entity_type, entity_id),
  INDEX idx_audit_user (user_id, created_at),
  INDEX idx_audit_created (created_at)
) ENGINE=InnoDB;

-- Reservation status history is defined above; links to reservations are kept.

SET FOREIGN_KEY_CHECKS = 1;

-- =====================================================================
--  SEED DATA: roles, settings, tax, amenities, service categories
-- =====================================================================
INSERT INTO roles (slug, name) VALUES
  ('admin','Administrator'), ('manager','Manager'), ('receptionist','Receptionist'),
  ('housekeeping','Housekeeping'), ('accountant','Accountant'), ('guest','Guest');

INSERT INTO settings (`key`, `value`) VALUES
  ('hotel_name','Grand Hotel & Resort'),
  ('currency','NGN'),
  ('check_in_time','14:00'),
  ('check_out_time','12:00'),
  ('hold_minutes_unpaid_online','30'),
  ('allow_pay_on_arrival','1'),
  ('cancellation_free_hours','48'),
  ('default_payment_gateway','paystack');

INSERT INTO tax_rates (name, rate, applies_to) VALUES ('VAT', 7.50, 'all');

INSERT INTO amenities (name, icon) VALUES
  ('Free Wi-Fi','wifi'), ('Air Conditioning','snowflake'), ('Smart TV','tv'),
  ('Mini Bar','wine'), ('Private Balcony','balcony'), ('Ensuite Bathroom','bath'),
  ('Room Service','bell'), ('Safe','lock');

INSERT INTO service_categories (name) VALUES
  ('Dining'), ('Spa & Wellness'), ('Transport'), ('Laundry');

-- =====================================================================
--  SEED DATA: permissions and role mappings
-- =====================================================================
INSERT INTO permissions (slug, label) VALUES
  ('dashboard.view','View dashboard'),
  ('reservations.view','View reservations'),
  ('reservations.create','Create reservations'),
  ('reservations.update','Update reservations'),
  ('reservations.cancel','Cancel reservations'),
  ('reservations.check_in','Check guests in'),
  ('reservations.check_out','Check guests out'),
  ('rooms.view','View rooms'),
  ('rooms.manage','Manage rooms and room types'),
  ('guests.view','View guest records'),
  ('guests.manage','Manage guest records'),
  ('payments.view','View payments'),
  ('payments.record','Record payments'),
  ('payments.refund','Process refunds'),
  ('invoices.manage','Manage invoices'),
  ('staff.view','View staff'),
  ('staff.manage','Manage staff and roles'),
  ('housekeeping.manage','Manage housekeeping tasks'),
  ('maintenance.manage','Manage maintenance requests'),
  ('reports.view','View reports'),
  ('settings.manage','Manage hotel settings'),
  ('content.manage','Manage website content');

-- Admin: every permission.
INSERT INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r CROSS JOIN permissions p WHERE r.slug = 'admin';

-- Manager: everything except staff and settings administration.
INSERT INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r CROSS JOIN permissions p
WHERE r.slug = 'manager' AND p.slug NOT IN ('staff.manage','settings.manage');

-- Receptionist: front desk.
INSERT INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r CROSS JOIN permissions p
WHERE r.slug = 'receptionist' AND p.slug IN (
  'dashboard.view','reservations.view','reservations.create','reservations.update',
  'reservations.cancel','reservations.check_in','reservations.check_out',
  'rooms.view','guests.view','guests.manage','payments.view','payments.record','invoices.manage');

-- Housekeeping.
INSERT INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r CROSS JOIN permissions p
WHERE r.slug = 'housekeeping' AND p.slug IN ('dashboard.view','rooms.view','housekeeping.manage');

-- Accountant.
INSERT INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r CROSS JOIN permissions p
WHERE r.slug = 'accountant' AND p.slug IN (
  'dashboard.view','payments.view','payments.record','payments.refund','invoices.manage','reports.view');

-- The first administrator is created with: php scripts/create_admin.php
-- (no default password is stored in this file).
