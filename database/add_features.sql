-- Run once in phpMyAdmin (database hotel_db).
ALTER TABLE reservations ADD COLUMN IF NOT EXISTS reminder_sent_at DATETIME NULL;

CREATE TABLE IF NOT EXISTS guest_accounts (
  id            INT UNSIGNED PRIMARY KEY AUTO_INCREMENT,
  email         VARCHAR(190) NOT NULL UNIQUE,
  password_hash VARCHAR(255) NOT NULL,
  first_name    VARCHAR(60)  NOT NULL,
  last_name     VARCHAR(60)  NOT NULL,
  phone         VARCHAR(30)  NULL,
  created_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

INSERT IGNORE INTO settings (`key`, `value`) VALUES
  ('hotel_address', 'Enter the full hotel address here'),
  ('directions', 'Enter directions from the airport and main roads here'),
  ('backup_copy_dir', '');
