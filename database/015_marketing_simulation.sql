ALTER TABLE campaigns ADD UNIQUE KEY uq_campaign_tenant(tenant_id,id);
CREATE TABLE marketing_templates (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, tenant_id BIGINT UNSIGNED NOT NULL,
 name VARCHAR(255) NOT NULL, subject VARCHAR(255) NOT NULL, body TEXT NOT NULL,
 created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
 UNIQUE KEY (tenant_id,id), FOREIGN KEY (tenant_id) REFERENCES tenants(id)
) ENGINE=InnoDB;
CREATE TABLE marketing_campaign_config (
 tenant_id BIGINT UNSIGNED NOT NULL, campaign_id BIGINT UNSIGNED NOT NULL, segment_id BIGINT UNSIGNED NOT NULL,
 trigger_kind ENUM('manual','lead_converted') NOT NULL, start_activity_id BIGINT UNSIGNED NULL,
 PRIMARY KEY (tenant_id,campaign_id), FOREIGN KEY (tenant_id,campaign_id) REFERENCES campaigns(tenant_id,id),
 FOREIGN KEY (tenant_id,segment_id) REFERENCES customer_segments(tenant_id,id)
) ENGINE=InnoDB;
CREATE TABLE marketing_steps (
 tenant_id BIGINT UNSIGNED NOT NULL, campaign_id BIGINT UNSIGNED NOT NULL, step_no SMALLINT UNSIGNED NOT NULL,
 template_id BIGINT UNSIGNED NOT NULL, delay_minutes INT UNSIGNED NOT NULL,
 PRIMARY KEY (tenant_id,campaign_id,step_no), FOREIGN KEY (tenant_id,campaign_id) REFERENCES marketing_campaign_config(tenant_id,campaign_id),
 FOREIGN KEY (tenant_id,template_id) REFERENCES marketing_templates(tenant_id,id),
 CHECK (step_no BETWEEN 1 AND 10), CHECK (delay_minutes<=43200)
) ENGINE=InnoDB;
CREATE TABLE marketing_journeys (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, tenant_id BIGINT UNSIGNED NOT NULL, campaign_id BIGINT UNSIGNED NOT NULL,
 customer_id BIGINT UNSIGNED NOT NULL, next_step SMALLINT UNSIGNED NOT NULL DEFAULT 1, due_at DATETIME NOT NULL,
 state ENUM('pending','completed','blocked','cancelled') NOT NULL DEFAULT 'pending', reason VARCHAR(50) NULL,
 created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
 UNIQUE KEY (tenant_id,id), UNIQUE KEY (tenant_id,campaign_id,customer_id),
 KEY ix_journey_due (tenant_id,campaign_id,state,due_at,id),
 FOREIGN KEY (tenant_id,campaign_id) REFERENCES marketing_campaign_config(tenant_id,campaign_id),
 FOREIGN KEY (tenant_id,customer_id) REFERENCES customers(tenant_id,id)
) ENGINE=InnoDB;
CREATE TABLE marketing_simulation_events (
 tenant_id BIGINT UNSIGNED NOT NULL, journey_id BIGINT UNSIGNED NOT NULL, step_no SMALLINT UNSIGNED NOT NULL,
 outcome ENUM('simulated','blocked') NOT NULL, reason VARCHAR(50) NULL,
 created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
 PRIMARY KEY (tenant_id,journey_id,step_no), FOREIGN KEY (tenant_id,journey_id) REFERENCES marketing_journeys(tenant_id,id)
) ENGINE=InnoDB;
CREATE TABLE marketing_campaign_audit (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, tenant_id BIGINT UNSIGNED NOT NULL, campaign_id BIGINT UNSIGNED NOT NULL,
 account_id BIGINT UNSIGNED NULL, action VARCHAR(40) NOT NULL, created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
 FOREIGN KEY (tenant_id,campaign_id) REFERENCES marketing_campaign_config(tenant_id,campaign_id),
 FOREIGN KEY (tenant_id,account_id) REFERENCES accounts(tenant_id,id)
) ENGINE=InnoDB;
CREATE INDEX ix_crm_marketing_activity ON crm_activity(tenant_id,resource,action,id,customer_id);
