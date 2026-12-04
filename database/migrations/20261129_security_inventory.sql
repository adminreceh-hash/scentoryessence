-- Apply once to an existing database after a verified backup.
CREATE TABLE IF NOT EXISTS login_attempts (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    username VARCHAR(100) NOT NULL,
    ip_hash CHAR(64) NOT NULL,
    success TINYINT(1) NOT NULL DEFAULT 0,
    attempted_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_login_attempts_throttle (username, ip_hash, success, attempted_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS stock_movements (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    entity_type ENUM('material', 'bulk', 'product') NOT NULL,
    entity_id INT NOT NULL,
    quantity_delta DECIMAL(12,2) NOT NULL,
    unit VARCHAR(20) NOT NULL,
    source_type VARCHAR(50) NOT NULL,
    source_id BIGINT UNSIGNED NULL,
    user_id INT NULL,
    note VARCHAR(255) NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_stock_movements_entity (entity_type, entity_id, created_at),
    KEY idx_stock_movements_source (source_type, source_id),
    KEY idx_stock_movements_user (user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Establish an auditable opening balance when the ledger is enabled on an
-- existing installation. The NOT EXISTS guards keep this migration rerunnable.
INSERT INTO stock_movements (entity_type, entity_id, quantity_delta, unit, source_type, source_id, note)
SELECT 'material', m.id, m.stock, m.unit, 'migration_opening_balance', m.id, 'Saldo awal saat aktivasi ledger'
FROM materials m
WHERE m.stock <> 0
  AND NOT EXISTS (
      SELECT 1 FROM stock_movements sm
      WHERE sm.entity_type = 'material' AND sm.entity_id = m.id
        AND sm.source_type = 'migration_opening_balance'
  );

INSERT INTO stock_movements (entity_type, entity_id, quantity_delta, unit, source_type, source_id, note)
SELECT 'bulk', b.formula_id, b.volume_ml, 'ml', 'migration_opening_balance', b.formula_id, 'Saldo awal saat aktivasi ledger'
FROM bulk_liquids b
WHERE b.volume_ml <> 0
  AND NOT EXISTS (
      SELECT 1 FROM stock_movements sm
      WHERE sm.entity_type = 'bulk' AND sm.entity_id = b.formula_id
        AND sm.source_type = 'migration_opening_balance'
  );

INSERT INTO stock_movements (entity_type, entity_id, quantity_delta, unit, source_type, source_id, note)
SELECT 'product', p.id, p.stock, 'pcs', 'migration_opening_balance', p.id, 'Saldo awal saat aktivasi ledger'
FROM products p
WHERE p.stock <> 0
  AND NOT EXISTS (
      SELECT 1 FROM stock_movements sm
      WHERE sm.entity_type = 'product' AND sm.entity_id = p.id
        AND sm.source_type = 'migration_opening_balance'
  );
