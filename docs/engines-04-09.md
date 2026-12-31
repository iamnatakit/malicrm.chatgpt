# Engines 04–09
04 Sales operations: draft sales orders with transactional item creation and server-side prices. Quotes, invoices, tax and payments pending.
05 Task/project: create projects, add/list tasks. Assignment and UI pending.
06 Inbox: web conversation and customer-scoped message storage. External webhooks and staff replies pending.
07 Chatbot: tenant FAQ matching prototype, no model integration.
08 Social media: scoped draft creation/listing. Scheduling worker and provider APIs pending.
09 Commerce: active catalog, single-product draft order and own order history. Stock, checkout and payment pending.
All repositories require authenticated context before exposure. No new HTTP routes are exposed by this commit. Apply migration 005 after 004; existing volumes need manual migration. Integration tests and provider credentials are required before production.
