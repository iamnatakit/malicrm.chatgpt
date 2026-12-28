CREATE TABLE leads (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 tenant_id BIGINT UNSIGNED NOT NULL,
 name VARCHAR(255) NOT NULL,
 email VARCHAR(255),
 status ENUM('new','qualified','converted','lost') NOT NULL DEFAULT 'new',
 created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
 UNIQUE KEY uq_lead (tenant_id,id),
 KEY ix_lead_status (tenant_id,status),
 FOREIGN KEY (tenant_id) REFERENCES tenants(id)
) ENGINE=InnoDB;
CREATE TABLE deals (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 tenant_id BIGINT UNSIGNED NOT NULL,
 customer_id BIGINT UNSIGNED NOT NULL,
 title VARCHAR(255) NOT NULL,
 amount DECIMAL(15,2) NOT NULL DEFAULT 0,
 stage ENUM('new','proposal','won','lost') NOT NULL DEFAULT 'new',
 UNIQUE KEY uq_deal (tenant_id,id),
 FOREIGN KEY (tenant_id,customer_id) REFERENCES customers(tenant_id,id),
 CHECK (amount >= 0)
) ENGINE=InnoDB;
CREATE TABLE customer_tasks (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 tenant_id BIGINT UNSIGNED NOT NULL,
 customer_id BIGINT UNSIGNED NOT NULL,
 title VARCHAR(255) NOT NULL,
 due_at DATETIME,
 completed BOOLEAN NOT NULL DEFAULT FALSE,
 FOREIGN KEY (tenant_id,customer_id) REFERENCES customers(tenant_id,id)
) ENGINE=InnoDB;
