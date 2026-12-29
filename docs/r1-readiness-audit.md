# MALI CRM R1 Readiness Audit
Date: 2026-12-29
Repository: iamnatakit/malicrm.chatgpt
Audited ref: develop @ 72697ac938fb9b0facc96331e05068763f05de52

## Executive decision
R1 is NOT production-ready. Keep develop separate from main. Do not enable outbound email or deploy this branch to production until the P0 items below are resolved and verified.

## Verified repository facts
- Symfony/PHP foundation, MySQL schema files 001-011, Docker Compose, CRM endpoints, repositories, workflow/email components and a GitHub Actions workflow exist.
- develop is 13 commits ahead of main at the time of this audit.
- The available Foundation CI run for commit 72697ac reported success. Its workflow performs PHP syntax checks, ownership.php, Composer validation/install, and Python unit tests. It does not run MySQL integration tests or end-to-end tests.

## P0 blockers
1. Database lifecycle: Compose mounts SQL files into MySQL docker-entrypoint-initdb.d. These scripts run only when the MySQL data directory is initialized for the first time; this is not a repeatable upgrade/migration system. Add a versioned migration runner and test clean install plus upgrade from an existing database.
2. Runtime mail transport: the PHP CLI image does not install/configure a local MTA or sendmail-compatible binary. PHP mail() therefore cannot be assumed to work in this container. Add an explicit supported MTA/relay configuration and a test mail sink; keep production delivery disabled until verified.
3. Delivery state recovery: jobs can remain in state=sending if the worker/container stops after the claim transaction commits and before finish(). Add lease expiry/reclaim, idempotency strategy, bounded retry/backoff and dead-letter handling for email jobs.
4. Email correctness: OutboundMessage creates an open pixel but does not rewrite links for click tracking. Reply/DSN adapters are not wired to real IMAP/SMTP feedback sources. Do not claim automatic reply/bounce tracking until these integrations exist.
5. Authentication: current API uses manually issued bearer tokens. There is no complete customer/staff login lifecycle, password reset, revocation/session policy, MFA, brute-force protection or rate limiting. Implement and test authentication before public exposure.
6. Authorization: enforce tenant-scoped staff permissions and customer-self access consistently across every endpoint and repository. Current controllers cover only a small subset of resources.
7. Integration testing: CI does not provision MySQL/Redis or execute crm_integration.php, migration tests, HTTP authorization tests, tenant-crossing tests, mail worker tests or browser tests. Add these to CI.
8. Production configuration: Compose lacks service health checks/readiness ordering, secret management beyond environment variables, TLS termination, persistent application logs/metrics, backup/restore verification and operational runbooks.

## P1 R1 completion work
- Add a proper migration tool and schema version table.
- Implement login, password hashing/verification, token issue/revoke/expiry, password reset and staff/customer authorization policies.
- Add tenant-scoped CRUD APIs for customers, leads, contacts, deals, tasks and tickets, with validation and pagination.
- Add integration tests proving Tenant A cannot read or mutate Tenant B data and customer accounts cannot read or mutate another customer's profile.
- Add email test transport (Mailpit or equivalent), delivery leases, retry/dead-letter, quota enforcement, unsubscribe and consent checks.
- Add deployment, backup/restore, monitoring and rollback procedures.

## Release gates
R1 may be considered stable only when:
- Fresh installation and upgrade migrations pass against MySQL 8.4.
- All PHP and Python tests pass in CI, including DB-backed integration and HTTP tests.
- Tenant/customer isolation negative tests pass for every resource.
- No secrets or real customer data are committed.
- Email tests pass against a non-production mail sink; production mail remains disabled until DNS and hosting delivery are verified.
- A staging deployment, backup restore and rollback rehearsal succeed.

## Scope guard
Do not start R2 features until the release gates above are satisfied and the R1 pull request is reviewed and merged deliberately.
