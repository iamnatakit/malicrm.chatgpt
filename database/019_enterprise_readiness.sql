CREATE TABLE account_mfa (
 account_id BIGINT UNSIGNED PRIMARY KEY, secret_box VARCHAR(128) NOT NULL,
 last_step BIGINT NOT NULL DEFAULT -1, enrolled_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
 FOREIGN KEY(account_id) REFERENCES accounts(id) ON DELETE CASCADE
) ENGINE=InnoDB;
CREATE TABLE mfa_sessions (
 token_hash CHAR(64) PRIMARY KEY, FOREIGN KEY(token_hash) REFERENCES access_tokens(token_hash) ON DELETE CASCADE
) ENGINE=InnoDB;
CREATE TABLE privacy_consent_audit (
 event_id BIGINT UNSIGNED PRIMARY KEY, tenant_id BIGINT UNSIGNED NOT NULL, actor_id BIGINT UNSIGNED NOT NULL,
 FOREIGN KEY(event_id) REFERENCES consent_events(id), FOREIGN KEY(tenant_id,actor_id) REFERENCES accounts(tenant_id,id)
) ENGINE=InnoDB;
CREATE TABLE privacy_requests (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, tenant_id BIGINT UNSIGNED NOT NULL, customer_id BIGINT UNSIGNED NOT NULL,
 kind ENUM('access','correction','erasure','restriction','portability','objection') NOT NULL,
 status ENUM('open','reviewing','closed') NOT NULL DEFAULT 'open', created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
 updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
 KEY(tenant_id,customer_id,id), KEY(tenant_id,status,id),
 FOREIGN KEY(tenant_id,customer_id) REFERENCES customers(tenant_id,id)
) ENGINE=InnoDB;
CREATE TABLE privacy_request_audit (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, request_id BIGINT UNSIGNED NOT NULL, tenant_id BIGINT UNSIGNED NOT NULL,
 actor_id BIGINT UNSIGNED NOT NULL, status ENUM('open','reviewing','closed') NOT NULL, created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
 FOREIGN KEY(request_id) REFERENCES privacy_requests(id), FOREIGN KEY(tenant_id,actor_id) REFERENCES accounts(tenant_id,id)
) ENGINE=InnoDB;
CREATE INDEX ix_token_expiry ON access_tokens(expires_at);
CREATE INDEX ix_ai_tenant_time ON ai_mock_runs(tenant_id,created_at);
