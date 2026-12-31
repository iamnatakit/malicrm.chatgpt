# Phase 5 — Omnichannel & Commerce Sandbox

Migration 016 adds sandbox thread mappings, webhook receipts, order idempotency and audit. Reuses existing conversations, inbox_messages, products, sales_orders and order_items. No vendor SDK, network calls, payment, fulfillment or external sending. Use an isolated staging database with synthetic customers/products. Product changes affect the existing tenant catalog; sandbox orders are marked but stored in sales_orders, so legacy reports may include them.

## Workspace
Open /sandbox.html. Grant staff inbox.manage and/or commerce.manage via tenant admin or trusted CLI; customer accounts can select Web Chat without a staff permission. Dashboard lists latest 100 items, paged messages. Staff link existing customer IDs to sandbox channel references, simulate inbound, assign enabled inbox agents, close/reopen threads and record local replies. Assignment is routing metadata, not per-agent access restriction. Authenticated Web Chat only exposes own web threads. No anonymous website widget.

Commerce staff create products, adjust price/active status, create draft orders of 1–20 unique items, each quantity 1–1000. THB assumed, price up to 99999999.99. Server calculates decimal totals from active product prices and snapshots unit prices. Request keys are tenant-scoped, duplicate matching payload returns same order, conflicting payload fails. Draft transitions to confirmed or cancelled, both terminal. No inventory, tax, shipping, payment or external order integration. Product display names are live catalog names, not historical snapshots.

## API
Prefix /api/sandbox:
- GET/POST inbox/threads, web/threads; customer POST uses empty JSON object.
- GET/POST inbox/threads/{id}/messages, web/threads/{id}/messages; GET supports after cursor.
- PATCH inbox/threads/{id} with status or assigned_account_id (null to unassign).
- POST inbox/simulate/{line|facebook} with event_id, external_ref, body.
- GET/POST commerce/products, commerce/orders; PATCH commerce/products/{id}, commerce/orders/{id}; GET commerce/orders/{id}, commerce/analytics.
- POST webhooks/{tenant}/{line|facebook} accepts only signed synthetic normalized payload.

## Webhook protocol (not provider API)
Disabled unless MALI_SANDBOX_WEBHOOK_ENABLED=1. Set MALI_SANDBOX_WEBHOOK_KEYS at runtime to JSON object keyed by exact tenant ID and channel (e.g. "42:line") with separately generated secrets at least 32 characters. Never commit secrets. Header X-Mali-Timestamp is Unix seconds (10 digits, within 300 seconds); X-Mali-Signature is lowercase hex HMAC-SHA256 of tenant + newline + channel + newline + timestamp + newline + exact raw request body. Verify before database access, reject payloads over 64 KiB; require mapped synthetic identity. Receipt uniqueness means duplicate event payload is idempotent, conflicting event ID rejected. Use shared TLS and reverse-proxy rate limits before any exposure. No official LINE/Meta signature/event parsing, token exchange, webhook verification challenge or outbound adapters; those require a separate authorized integration. Staff simulation endpoint uses bearer RBAC rather than HMAC. Webhook ingress default remains off.

## Checks
CI runs migration 001–015 then 016 and repeat, PHP lint, MySQL sandbox integration tests, HTTP smoke and existing regression suite. No production changes or vendor connections. Browser E2E and concurrency/load tests remain pending.
