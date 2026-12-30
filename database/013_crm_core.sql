ALTER TABLE accounts ADD UNIQUE KEY uq_account_tenant_id(tenant_id,id);
ALTER TABLE leads ADD customer_id BIGINT UNSIGNED NULL, ADD KEY ix_lead_customer(tenant_id,customer_id), ADD CONSTRAINT fk_lead_customer FOREIGN KEY (tenant_id,customer_id) REFERENCES customers(tenant_id,id);
ALTER TABLE deals ADD KEY ix_deal_stage(tenant_id,stage,id);
ALTER TABLE customer_tasks ADD KEY ix_task_due(tenant_id,completed,due_at,id);
ALTER TABLE tickets ADD KEY ix_ticket_status(tenant_id,status,id);
CREATE TABLE crm_activity (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 tenant_id BIGINT UNSIGNED NOT NULL,
 customer_id BIGINT UNSIGNED NULL,
 account_id BIGINT UNSIGNED NOT NULL,
 resource ENUM('leads','deals','tasks','tickets') NOT NULL,
 resource_id BIGINT UNSIGNED NOT NULL,
 action ENUM('created','updated','converted') NOT NULL,
 created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
 KEY ix_activity_customer(tenant_id,customer_id,id),
 FOREIGN KEY (tenant_id,customer_id) REFERENCES customers(tenant_id,id),
 FOREIGN KEY (tenant_id,account_id) REFERENCES accounts(tenant_id,id)
) ENGINE=InnoDB;
