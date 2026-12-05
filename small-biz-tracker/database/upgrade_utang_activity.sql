-- Apply to an existing Small Biz Tracker database to enable credit sales.
USE small_biz_tracker;

ALTER TABLE sales
  ADD COLUMN payment_type ENUM('cash','credit') NOT NULL DEFAULT 'cash' AFTER change_amount;

CREATE TABLE customer_debts (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  customer_name VARCHAR(100) NOT NULL,
  customer_contact VARCHAR(50) NULL,
  sale_id INT UNSIGNED NULL UNIQUE,
  original_amount DECIMAL(12,2) NOT NULL,
  balance DECIMAL(12,2) NOT NULL,
  status ENUM('open','paid') NOT NULL DEFAULT 'open',
  user_id INT UNSIGNED NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_debt_status (status),
  CONSTRAINT chk_debt_amounts CHECK (original_amount > 0 AND balance >= 0 AND balance <= original_amount),
  CONSTRAINT fk_debt_sale FOREIGN KEY (sale_id) REFERENCES sales(id) ON DELETE SET NULL,
  CONSTRAINT fk_debt_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE debt_payments (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  debt_id INT UNSIGNED NOT NULL,
  user_id INT UNSIGNED NULL,
  amount DECIMAL(12,2) NOT NULL,
  note VARCHAR(200) NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT chk_payment_amount CHECK (amount > 0),
  CONSTRAINT fk_payment_debt FOREIGN KEY (debt_id) REFERENCES customer_debts(id),
  CONSTRAINT fk_payment_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB;
