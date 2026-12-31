# MALI CRM Enterprise

R1 foundation — development only; not production ready.

Deployment target: Plesk Shared Hosting, Symfony 7.4 LTS, PHP 8.4, MySQL 8.4, HTML/CSS/JavaScript. PHP-native mock AI is the default; Python and Redis are optional research/development tools, not production hosting dependencies. See [Shared Plesk deployment checklist](docs/plesk-shared-deployment.md).

Public source repository; never commit credentials or customer data. No license granted by public visibility alone.

Initial SQL and authorization policy are reference scaffolding, not a complete CRM. See docs/architecture.md.

Phase 8 readiness candidate: [enterprise controls, staging UAT and deployment package](docs/r1-phase8-enterprise.md). PHP-only production target; actual Plesk staging validation and release approval remain pending.

Phase 9: [Shared Plesk staging runbook](docs/r1-phase9-staging-runbook.md) · [UAT case matrix](docs/r1-phase9-uat-cases.csv). CI prepares the staging ZIP; no hosting deployment or live integration.
