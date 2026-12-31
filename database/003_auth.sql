CREATE TABLE accounts (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 tenant_id BIGINT UNSIGNED NOT NULL,
 customer_id BIGINT UNSIGNED NULL,
 email VARCHAR(255) NOT NULL,
 password_hash VARCHAR(255) NOT NULL,
 role ENUM('staff','customer') NOT NULL,
 enabled BOOLEAN NOT NULL DEFAULT TRUE,
 UNIQUE KEY uq_account_email (tenant_id,email),
 FOREIGN KEY (tenant_id) REFERENCES tenants(id),
 FOREIGN KEY (tenant_id,customer_id) REFERENCES customers(tenant_id,id),
 CHECK ((role='customer' AND customer_id IS NOT NULL) OR (role='staff' AND customer_id IS NULL))
) ENGINE=InnoDB;
CREATE TABLE access_tokens (
 token_hash CHAR(64) PRIMARY KEY,
 account_id BIGINT UNSIGNED NOT NULL,
 expires_at DATETIME NOT NULL,
 FOREIGN KEY (account_id) REFERENCES accounts(id) ON DELETE CASCADE
) ENGINE=InnoDB;
