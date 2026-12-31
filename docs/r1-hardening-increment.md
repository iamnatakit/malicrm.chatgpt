# R1 hardening increment — review candidate
This change does not certify R1 as production-ready. No real mail, production database or main branch is changed.

## Local staging
Copy .env.example to .env; set unique database credentials and an APP_SECRET of at least 32 characters.
Start MySQL with docker compose up -d mysql, then run docker compose run --rm backend php bin/migrate.php. Start backend with docker compose up -d backend. /health checks liveness and /ready checks the migration and database. /ready does not certify Redis or other dependencies.

For a legacy database with all 001–011 migrations already applied, back up and restore to a test instance first, inspect exact legacy schema and run the migration command with --confirm-legacy-011 only after operator verification. The runner checks expected table names, not complete legacy column/index parity. Do not use on a partially migrated schema. A started/failed migration is never silently replayed: reconcile DDL and restore from backup before retrying; MySQL DDL is not transactional. SQL parser supports the existing simple DDL format only, not stored procedure delimiters or semicolons embedded in literals.

## Auth and permissions
POST /api/auth/login accepts JSON tenant_id (string), email, password. HTTPS required off localhost. Returns one-hour opaque bearer or 401/429. POST /api/auth/logout revokes the supplied bearer.
Staff access is default-deny after migration 012: explicitly grant crm.read, crm.write, marketing.manage, workflow.read, workflow.manage, mail.read to authorized accounts using the trusted CLI account.php grant TENANT ACCOUNT PERMISSION. Revoke similarly. No automatic permission grant is performed on existing staff accounts. Customer self-profile continues to use account context.
CLI account.php create TENANT EMAIL staff - (or customer CUSTOMER_ID) and reset TENANT ACCOUNT read passwords from stdin; pass passwords through a secure local prompt/pipe, never command-line arguments, logs, or source. Reset revokes existing tokens. Self-service recovery/MFA and production proxy/rate-limit policies remain pending. Login limits 10/account/hr and 60/IP/hr; plan cleanup and monitoring of auth_rate_limits, and configure trusted proxies before deployment.

## CRM
GET/POST /api/customers; GET/PATCH /api/customers/{id}. GET list supports after cursor. Email and full_name create a profile transactionally; PATCH updates full_name. No deletes. All operations require explicit staff grants and derive tenant from bearer. Customer ID across tenant returns 404.

## Mail
MAIL_DELIVERY_ENABLED stays off. If all workers are stopped, php bin/recover-mail.php --workers-stopped quarantines stale sending jobs to uncertain after 15 minutes. Operators reconcile against MTA/provider logs; never blindly retry ambiguous sends. No external MTA/SMTP/IMAP, DNS verification, live delivery or automatic reconciliation implemented.

## Release gates remaining
Composer dependency lock, legacy migration rehearsal and checksums, MFA/self-service reset, broader CRUD and portal UI, full route-by-route authorization and concurrency testing, mail sink and transport, full audit/PDPA policy, TLS/production Plesk configuration, backup restore, load testing, dependency/secret scanning. Keep main unchanged until review.
