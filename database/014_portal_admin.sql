ALTER TABLE deals ADD portal_visible BOOLEAN NOT NULL DEFAULT FALSE, ADD KEY ix_deal_portal(tenant_id,customer_id,portal_visible,id);
ALTER TABLE customer_tasks ADD portal_visible BOOLEAN NOT NULL DEFAULT FALSE, ADD KEY ix_task_portal(tenant_id,customer_id,portal_visible,id);
ALTER TABLE tickets ADD portal_visible BOOLEAN NOT NULL DEFAULT FALSE, ADD KEY ix_ticket_portal(tenant_id,customer_id,portal_visible,id);
ALTER TABLE ticket_replies ADD author_role ENUM('legacy','staff','customer') NOT NULL DEFAULT 'legacy', ADD KEY ix_reply_portal(tenant_id,ticket_id,id);
CREATE TABLE account_admin_audit (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 tenant_id BIGINT UNSIGNED NOT NULL,
 actor_id BIGINT UNSIGNED NOT NULL,
 target_id BIGINT UNSIGNED NOT NULL,
 action ENUM('created','permissions_changed','enabled','disabled','password_reset') NOT NULL,
 created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
 KEY ix_admin_audit(tenant_id,id),
 FOREIGN KEY(tenant_id,actor_id) REFERENCES accounts(tenant_id,id),
 FOREIGN KEY(tenant_id,target_id) REFERENCES accounts(tenant_id,id)
) ENGINE=InnoDB;
