CREATE TABLE ai_knowledge (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, tenant_id BIGINT UNSIGNED NOT NULL,
 title VARCHAR(255) NOT NULL, body TEXT NOT NULL, published BOOLEAN NOT NULL DEFAULT FALSE,
 created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP, UNIQUE KEY(tenant_id,id), KEY(tenant_id,published,id),
 FOREIGN KEY(tenant_id) REFERENCES tenants(id)
) ENGINE=InnoDB;
CREATE TABLE ai_mock_runs (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, tenant_id BIGINT UNSIGNED NOT NULL, account_id BIGINT UNSIGNED NOT NULL,
 intent VARCHAR(32) NOT NULL, agent VARCHAR(32) NOT NULL, complexity TINYINT UNSIGNED NOT NULL, tier ENUM('cheap','medium','strong') NOT NULL,
 input_tokens INT UNSIGNED NOT NULL, output_tokens INT UNSIGNED NOT NULL,
 estimated_cost_usd DECIMAL(16,8) NOT NULL, baseline_cost_usd DECIMAL(16,8) NOT NULL,
 handoff_reason VARCHAR(32) NULL, created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
 UNIQUE KEY(tenant_id,id), KEY(tenant_id,id,agent), FOREIGN KEY(tenant_id,account_id) REFERENCES accounts(tenant_id,id)
) ENGINE=InnoDB;
CREATE TABLE ai_handoffs (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, tenant_id BIGINT UNSIGNED NOT NULL, run_id BIGINT UNSIGNED NOT NULL,
 request_text TEXT NOT NULL, status ENUM('pending','resolved') NOT NULL DEFAULT 'pending',
 resolved_by BIGINT UNSIGNED NULL, created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP, resolved_at DATETIME NULL,
 UNIQUE KEY(tenant_id,run_id), KEY(tenant_id,status,id), FOREIGN KEY(tenant_id,run_id) REFERENCES ai_mock_runs(tenant_id,id),
 FOREIGN KEY(tenant_id,resolved_by) REFERENCES accounts(tenant_id,id)
) ENGINE=InnoDB;
