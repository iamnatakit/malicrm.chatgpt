CREATE TABLE platform_admins (
 account_id BIGINT UNSIGNED PRIMARY KEY, created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
 FOREIGN KEY(account_id) REFERENCES accounts(id)
) ENGINE=InnoDB;
CREATE TABLE saas_plans (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, code VARCHAR(64) NOT NULL UNIQUE, name VARCHAR(255) NOT NULL,
 monthly_price DECIMAL(12,2) NOT NULL, user_limit INT UNSIGNED NOT NULL, customer_limit INT UNSIGNED NOT NULL,
 email_limit INT UNSIGNED NOT NULL, ai_limit INT UNSIGNED NOT NULL, marketing BOOLEAN NOT NULL, inbox BOOLEAN NOT NULL,
 commerce BOOLEAN NOT NULL, ai BOOLEAN NOT NULL, created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
 CHECK(monthly_price>=0), CHECK(user_limit>=1)
) ENGINE=InnoDB;
CREATE TABLE saas_subscriptions (
 tenant_id BIGINT UNSIGNED PRIMARY KEY, plan_id BIGINT UNSIGNED NOT NULL, status ENUM('active','suspended') NOT NULL DEFAULT 'active',
 updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
 FOREIGN KEY(tenant_id) REFERENCES tenants(id), FOREIGN KEY(plan_id) REFERENCES saas_plans(id)
) ENGINE=InnoDB;
CREATE TABLE saas_meter (
 tenant_id BIGINT UNSIGNED NOT NULL, period_start DATE NOT NULL, resource ENUM('email','ai') NOT NULL, used INT UNSIGNED NOT NULL DEFAULT 0,
 PRIMARY KEY(tenant_id,period_start,resource), FOREIGN KEY(tenant_id) REFERENCES tenants(id)
) ENGINE=InnoDB;
CREATE TABLE saas_invoices (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, tenant_id BIGINT UNSIGNED NOT NULL, plan_id BIGINT UNSIGNED NOT NULL,
 period_start DATE NOT NULL, amount DECIMAL(12,2) NOT NULL, currency CHAR(3) NOT NULL DEFAULT 'THB',
 status ENUM('open','paid_simulated','void') NOT NULL DEFAULT 'open', created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP, paid_at DATETIME NULL,
 UNIQUE KEY(tenant_id,id), UNIQUE KEY(tenant_id,period_start), FOREIGN KEY(tenant_id) REFERENCES tenants(id), FOREIGN KEY(plan_id) REFERENCES saas_plans(id)
) ENGINE=InnoDB;
CREATE TABLE saas_payment_simulations (
 tenant_id BIGINT UNSIGNED NOT NULL, invoice_id BIGINT UNSIGNED NOT NULL, reference VARCHAR(100) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 amount DECIMAL(12,2) NOT NULL, created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
 PRIMARY KEY(tenant_id,invoice_id), UNIQUE KEY(tenant_id,reference), FOREIGN KEY(tenant_id,invoice_id) REFERENCES saas_invoices(tenant_id,id)
) ENGINE=InnoDB;
CREATE TABLE saas_audit (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, account_id BIGINT UNSIGNED NOT NULL, tenant_id BIGINT UNSIGNED NULL,
 resource VARCHAR(32) NOT NULL, resource_id BIGINT UNSIGNED NOT NULL, action VARCHAR(32) NOT NULL, created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
 FOREIGN KEY(account_id) REFERENCES accounts(id), FOREIGN KEY(tenant_id) REFERENCES tenants(id)
) ENGINE=InnoDB;
