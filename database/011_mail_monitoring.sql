ALTER TABLE email_jobs ADD message_ref CHAR(64) NULL UNIQUE, ADD reply_at DATETIME NULL, ADD bounce_at DATETIME NULL;
CREATE TABLE mail_tracking_links (
 token_hash CHAR(64) PRIMARY KEY, tenant_id BIGINT UNSIGNED NOT NULL, job_id BIGINT UNSIGNED NOT NULL, destination VARCHAR(2048) NOT NULL,
 FOREIGN KEY(tenant_id,job_id) REFERENCES email_jobs(tenant_id,id)
) ENGINE=InnoDB;
CREATE TABLE mail_feedback_receipts (
 tenant_id BIGINT UNSIGNED NOT NULL, receipt_hash CHAR(64) NOT NULL, job_id BIGINT UNSIGNED NOT NULL,
 PRIMARY KEY(tenant_id,receipt_hash), FOREIGN KEY(tenant_id,job_id) REFERENCES email_jobs(tenant_id,id)
) ENGINE=InnoDB;
