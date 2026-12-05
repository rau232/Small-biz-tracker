-- Apply to an existing database to enable per-staff module permissions.
USE small_biz_tracker;

CREATE TABLE staff_permissions (
  user_id INT UNSIGNED NOT NULL,
  module_key VARCHAR(40) NOT NULL,
  is_allowed TINYINT(1) NOT NULL DEFAULT 0,
  changed_by INT UNSIGNED NULL,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (user_id, module_key),
  CONSTRAINT fk_staff_perm_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
  CONSTRAINT fk_staff_perm_actor FOREIGN KEY (changed_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB;
