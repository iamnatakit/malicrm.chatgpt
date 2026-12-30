# R1 Phase 2 — CRM Core increment
Review candidate; not a production release. Requires migrations 001–013 through the migration runner. Back up and rehearse upgrades in staging first. No production email, hosting changes, or real customer data.

## Staff workspace
Open /crm.html on the development web server. Sign in using a provisioned staff account with crm.read (and crm.write to modify). The browser keeps the bearer token only in memory. No token storage in localStorage/sessionStorage; refresh requires login. HTTPS required off localhost. The same permissions apply to every new endpoint. Existing /api/leads and /api/customers remain available (customer IDs in GET responses are normalized to strings to avoid browser precision loss); use /api/crm/leads for the new lifecycle and audit trail.

## API specification
- GET /api/crm/dashboard — tenant-scoped customer/lead/ticket counts, open tasks, won amount, pipeline grouped by stage. Monetary values are decimal strings, no assumed currency.
- GET /api/crm/{kind}?after=0&customer_id=ID — kind leads, deals, tasks, tickets; customer_id optional; cursor pagination (100 rows per page).
- POST /api/crm/{kind} — leads: name, optional email; deals: customer_id, title, optional amount (decimal string), stage; tasks: customer_id, title, optional due_at UTC YYYY-MM-DD HH:MM:SS or null, completed boolean; tickets: customer_id, subject, optional status.
- GET/PATCH /api/crm/{kind}/{id} — editable fields exclude tenant_id, resource ID, and customer_id. Lead status new/qualified/lost; converted is immutable. Deal stage new/proposal/won/lost. Ticket status open/closed.
- POST /api/crm/leads/{id}/convert — qualified lead with valid email only. Creates/reuses customer by unique tenant/email without replacing existing profile; locks lead and returns same customer on retry. This is a deliberate staff action, not an automated merge.
- GET /api/crm/customers/{id}/360 — customer profile plus paginated related leads/deals/tasks/tickets and recent related activity (up to 100). Activity records created/updated/converted operations through new CRM endpoints; older routes and historical records are not retrospectively audited.

All identifiers supplied as strings; validation rejects unknown fields. Tenant/account ID is derived from verified bearer, not request body. No hard delete. 401 unauthorized, 403 insufficient permission, 404 missing/foreign resource, 409 lifecycle conflict, 400 invalid input.

## Tests
CI runs CRM core integration (conversion, retry, existing customer preservation, scoped CRUD, read-only/denied roles, foreign resource denial, customer 360, dashboard, journal) and HTTP smoke tests for new routes and assets. JS syntax can be checked with node --check backend/public/crm.js. Browser interaction, migration upgrade on production copies, and load testing remain pending.

## Remaining
Lead assignment, bulk import/export, contacts, appointment/calendar, full ticket reply UI, configurable sales pipelines, complete activity audit across legacy endpoints, dashboard drill-down/export, production UI hardening, self-service login recovery/MFA and other R1 release gates. No new external integrations or production secrets.
