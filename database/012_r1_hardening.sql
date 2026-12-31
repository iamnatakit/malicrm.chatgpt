CREATE TABLE account_permissions (
 account_id BIGINT UNSIGNED NOT NULL,
 permission VARCHAR(64) NOT NULL,
 PRIMARY KEY(account_id,permission),
 FOREIGN KEY(account_id) REFERENCES accounts(id) ON DELETE CASCADE
) ENGINE=InnoDB;
CREATE TABLE auth_rate_limits (
 bucket CHAR(64) NOT NULL,
 window_start DATETIME NOT NULL,
 attempts INT UNSIGNED NOT NULL DEFAULT 0,
 PRIMARY KEY(bucket,window_start),
 KEY ix_auth_window(window_start)
) ENGINE=InnoDB;
ALTER TABLE email_jobs MODIFY body MEDIUMTEXT NOT NULL,
 MODIFY state ENUM('queued','sending','accepted','failed','cancelled','uncertain') NOT NULL DEFAULT 'queued',
 ADD KEY ix_mail_recovery(state,claimed_at);
ALTER TABLE workflow_runs MODIFY body MEDIUMTEXT NOT NULL;
ALTER TABLE workflow_schedules MODIFY body MEDIUMTEXT NOT NULL;
ALTER TABLE landing_pages MODIFY body MEDIUMTEXT NOT NULL;
