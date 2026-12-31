CREATE TABLE customer_segments (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, tenant_id BIGINT UNSIGNED NOT NULL,
 name VARCHAR(255) NOT NULL, criteria JSON NOT NULL, UNIQUE KEY (tenant_id,id),
 FOREIGN KEY (tenant_id) REFERENCES tenants(id)
) ENGINE=InnoDB;
CREATE TABLE workflow_runs (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, tenant_id BIGINT UNSIGNED NOT NULL,
 segment_id BIGINT UNSIGNED NOT NULL, run_key VARCHAR(100) NOT NULL,
 due_at DATETIME NOT NULL, state ENUM('queued','done','cancelled') NOT NULL DEFAULT 'queued',
 subject VARCHAR(255) NOT NULL, body TEXT NOT NULL, processed INT UNSIGNED NOT NULL DEFAULT 0,
 UNIQUE KEY (tenant_id,run_key), UNIQUE KEY (tenant_id,id), KEY (state,due_at,id),
 FOREIGN KEY (tenant_id,segment_id) REFERENCES customer_segments(tenant_id,id)
) ENGINE=InnoDB;
CREATE TABLE workflow_recipients (
 tenant_id BIGINT UNSIGNED NOT NULL, run_id BIGINT UNSIGNED NOT NULL, customer_id BIGINT UNSIGNED NOT NULL,
 PRIMARY KEY (tenant_id,run_id,customer_id),
 FOREIGN KEY (tenant_id,run_id) REFERENCES workflow_runs(tenant_id,id),
 FOREIGN KEY (tenant_id,customer_id) REFERENCES customers(tenant_id,id)
) ENGINE=InnoDB;
CREATE TABLE marketing_suppressions (
 tenant_id BIGINT UNSIGNED NOT NULL, customer_id BIGINT UNSIGNED NOT NULL,
 PRIMARY KEY (tenant_id,customer_id), FOREIGN KEY (tenant_id,customer_id) REFERENCES customers(tenant_id,id)
) ENGINE=InnoDB;
CREATE INDEX consent_latest ON consent_events(tenant_id,customer_id,purpose,id);
