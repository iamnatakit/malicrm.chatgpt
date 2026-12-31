# R1 Phase 3 — Customer Portal and Tenant Administration

Review candidate. No production deployment, customer data or email transmission.
Apply database migrations through 014 using the versioned runner. Test the upgrade on a restored backup first.

## Workspace
- /crm.html staff CRM (dashboard, publication flags, customer-facing ticket replies)
- /portal.html customer workspace (profile, explicitly shared deals/tasks, support tickets/replies)
- /admin.html tenant user administration and audit log.

Use HTTPS off localhost. Tokens are in browser memory only; sessions expire after one hour. Pages require separate login.
Tenant admin permission users.manage is provisioned exclusively by trusted operator CLI:
`php backend/bin/account.php grant TENANT_ID ACCOUNT_ID users.manage`
Only non-protected accounts in the same tenant can be managed. Admin accounts, including self, cannot be modified through these APIs. The existing CLI can manage them. No default administrator is created. Account types staff/customer are immutable; staff permissions are individually assignable (not arbitrary new roles). Customer accounts must link an existing same-tenant customer with matching email. Administrator-provisioned credentials must be delivered securely; self-service recovery and forced first-login password change are not implemented.

## API
- GET/POST /api/admin/accounts — paginate, create account (email, role, password, optional staff permissions, customer_id for customer).
- PATCH /api/admin/accounts/{id} — exactly one of enabled (boolean), permissions (array), password (12–72 bytes). Revokes all sessions and journals action. users.manage cannot be assigned via API.
- GET /api/admin/audit — paginated action metadata only, no credentials.
- GET /api/portal/overview — current customer's profile and shared-record counts.
- GET /api/portal/{deals|tasks|tickets} — paginated owned and explicitly published items.
- POST /api/portal/tickets — subject, body; creates own public ticket and first message atomically.
- GET/POST /api/portal/tickets/{id}/replies — customer-facing messages only, ownership checked, open ticket required for new messages.
- GET/POST /api/crm/tickets/{id}/replies — staff permissions required; same tenant and published ticket only.
- PATCH /api/me/profile — existing self-profile API.
- CRM core deal/task/ticket create/update accepts portal_visible boolean. All preexisting and new staff-created items default private; customer-created tickets are public by design. Legacy reply records are not exposed in the portal.

Pagination: after is unsigned identifier string; next_cursor null indicates end. No cross-tenant IDs are accepted from the client for authorization. Staff must review contents before publication; sharing is not automatic.

## Validation
CI integration includes delegated roles, prohibition on granting users.manage, protected admin, cross-tenant account mutation, session revocation on permission change/disable/password reset, default-private publication, cross-customer and cross-tenant isolation, closed/unpublished ticket, legacy message exclusion, and HTTP route smoke. Local Node syntax checks available. Browser interaction, production backup/restore, MFA/self-service recovery, full role templates/custom roles, security scanning and deployment gates remain pending.
