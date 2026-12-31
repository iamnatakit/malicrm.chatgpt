# Phase 10 — Unified Enterprise Workspace

Entry: /workspace.html (root redirects). Existing modules remain available, using a shared session. PHP/MySQL only; no new runtime or migration. Use HTTPS on Plesk; HTTP is accepted only on localhost. The application must observe the correct HTTPS scheme and host. Do not bypass Origin checks for proxies.

- One login, HttpOnly SameSite Strict host cookie, one-hour expiration, server token revocation on logout. Same-origin custom request header required. Existing bearer API clients remain supported. No credentials in web storage.
- Role and entitlement filtered navigation, tenant KPI summary, customer and lead search, customer-linked CRM records, sandbox threads/orders and marketing journeys. Existing permissions apply to all APIs.
- Account section displays current email/MFA status and effective permissions; account/password editing and MFA enrollment are not added here. The previously reported local account.html is not present in the baseline and must be reconciled separately; do not overwrite unpushed laptop changes.
- No external service activation. The Python CI job is for the optional development-only service; it is not included in the Plesk deployment artifact.

## UAT (manual, after CI)
1. Login as staff on root; navigate every granted module and back without login prompts. Open a second tab; verify same tenant and logout invalidates both on next request.
2. Verify unauthorized modules are absent; direct access is denied. Test read-only and customer accounts; test subscription feature restrictions.
3. Lead search → lead detail → qualify and convert → customer 360 → create task/deal/ticket → verify links.
4. Open or create sandbox thread and order from Customer 360 with customer ID prefilled; verify link back via Customer 360. Inspect existing marketing journey links.
5. Test tenant A/B records; verify search, counts and customer detail cannot expose another tenant.
6. Test 375px phone and desktop widths, keyboard navigation, browser refresh, session expiry, MFA login, logout and back button.
7. Verify HTTPS and no external network calls; retain sandbox-only configuration. Do not deploy production without approval.

CI adds PHP integration and HTTP smoke tests plus JavaScript syntax checks. Browser UX/UAT and actual Plesk hosting are not verified by syntax or API smoke tests alone. Dashboard pending counts are not a persistent notification inbox. Thread navigation is limited by the existing inbox list pagination.
