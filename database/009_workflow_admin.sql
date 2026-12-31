CREATE TABLE workflow_event_rules (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, tenant_id BIGINT UNSIGNED NOT NULL, segment_id BIGINT UNSIGNED NOT NULL,
 event_kind ENUM('manual','customer_updated','deal_won') NOT NULL, subject VARCHAR(255) NOT NULL, body TEXT NOT NULL, enabled BOOLEAN NOT NULL DEFAULT TRUE,
 FOREIGN KEY (tenant_id,segment_id) REFERENCES customer_segments(tenant_id,id), KEY(tenant_id,event_kind,enabled)
) ENGINE=InnoDB;
CREATE TABLE workflow_admin_audit (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, tenant_id BIGINT UNSIGNED NOT NULL, run_id BIGINT UNSIGNED NOT NULL, account_id BIGINT UNSIGNED NOT NULL,
 action ENUM('retry','cancel') NOT NULL, created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
 FOREIGN KEY (tenant_id,run_id) REFERENCES workflow_runs(tenant_id,id)
) ENGINE=InnoDB;
