ALTER TABLE workflow_runs MODIFY state ENUM('queued','done','cancelled','dead') NOT NULL DEFAULT 'queued', ADD attempts INT UNSIGNED NOT NULL DEFAULT 0, ADD retry_at DATETIME NULL, ADD last_error VARCHAR(100) NULL;
CREATE TABLE workflow_schedules (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, tenant_id BIGINT UNSIGNED NOT NULL, segment_id BIGINT UNSIGNED NOT NULL,
 interval_minutes INT UNSIGNED NOT NULL, next_at DATETIME NOT NULL, enabled BOOLEAN NOT NULL DEFAULT TRUE,
 subject VARCHAR(255) NOT NULL, body TEXT NOT NULL,
 FOREIGN KEY (tenant_id,segment_id) REFERENCES customer_segments(tenant_id,id),
 CHECK(interval_minutes BETWEEN 60 AND 525600), KEY(enabled,next_at)
) ENGINE=InnoDB;
