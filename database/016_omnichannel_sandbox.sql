CREATE TABLE sandbox_threads (
 tenant_id BIGINT UNSIGNED NOT NULL, conversation_id BIGINT UNSIGNED NOT NULL,
 channel ENUM('web','line','facebook') NOT NULL, external_ref VARCHAR(128) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 assigned_account_id BIGINT UNSIGNED NULL, status ENUM('open','closed') NOT NULL DEFAULT 'open',
 PRIMARY KEY(tenant_id,conversation_id), UNIQUE KEY(tenant_id,channel,external_ref),
 FOREIGN KEY(tenant_id,conversation_id) REFERENCES conversations(tenant_id,id),
 FOREIGN KEY(tenant_id,assigned_account_id) REFERENCES accounts(tenant_id,id)
) ENGINE=InnoDB;
CREATE TABLE sandbox_webhook_receipts (
 tenant_id BIGINT UNSIGNED NOT NULL, channel ENUM('line','facebook') NOT NULL,
 event_id VARCHAR(128) CHARACTER SET ascii COLLATE ascii_bin NOT NULL, payload_hash CHAR(64) NOT NULL,
 conversation_id BIGINT UNSIGNED NOT NULL, created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
 PRIMARY KEY(tenant_id,channel,event_id),
 FOREIGN KEY(tenant_id,conversation_id) REFERENCES sandbox_threads(tenant_id,conversation_id)
) ENGINE=InnoDB;
CREATE TABLE sandbox_orders (
 tenant_id BIGINT UNSIGNED NOT NULL, order_id BIGINT UNSIGNED NOT NULL,
 request_key VARCHAR(100) CHARACTER SET ascii COLLATE ascii_bin NOT NULL, payload_hash CHAR(64) NOT NULL,
 created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
 PRIMARY KEY(tenant_id,order_id), UNIQUE KEY(tenant_id,request_key),
 FOREIGN KEY(tenant_id,order_id) REFERENCES sales_orders(tenant_id,id)
) ENGINE=InnoDB;
CREATE TABLE sandbox_audit (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, tenant_id BIGINT UNSIGNED NOT NULL,
 account_id BIGINT UNSIGNED NOT NULL, resource ENUM('thread','product','order') NOT NULL,
 resource_id BIGINT UNSIGNED NOT NULL, action VARCHAR(40) NOT NULL, created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
 KEY(tenant_id,id), FOREIGN KEY(tenant_id,account_id) REFERENCES accounts(tenant_id,id)
) ENGINE=InnoDB;
