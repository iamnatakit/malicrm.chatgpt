CREATE TABLE tenant_mail_settings (
 tenant_id BIGINT UNSIGNED PRIMARY KEY, sender_email VARCHAR(254) NOT NULL, enabled BOOLEAN NOT NULL DEFAULT FALSE, verified BOOLEAN NOT NULL DEFAULT FALSE, hourly_limit INT UNSIGNED NOT NULL DEFAULT 30, FOREIGN KEY(tenant_id) REFERENCES tenants(id), CHECK(hourly_limit BETWEEN 1 AND 1000)
) ENGINE=InnoDB;
CREATE TABLE mail_hourly_usage (
 tenant_id BIGINT UNSIGNED NOT NULL, hour_utc DATETIME NOT NULL, attempts INT UNSIGNED NOT NULL DEFAULT 0, PRIMARY KEY(tenant_id,hour_utc), FOREIGN KEY(tenant_id) REFERENCES tenants(id)
) ENGINE=InnoDB;
ALTER TABLE email_jobs ADD claimed_at DATETIME NULL, ADD finished_at DATETIME NULL, ADD failure_code VARCHAR(64) NULL, ADD unsubscribe_hash CHAR(64) NULL UNIQUE;
