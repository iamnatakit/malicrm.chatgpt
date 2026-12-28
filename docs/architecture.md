# R1 architecture

Shared MySQL database with tenant_id and customer_id; future dedicated databases via connection resolver. MySQL does not enforce native row-level security. Every read/write must be scoped by server-authenticated identity. Composite foreign keys protect integrity, not read access. Symfony voters and scoped repositories are mandatory. Redis, files, queues and AI retrieval require equivalent isolation. Production gate: negative cross-tenant/customer tests, secret scanning, backup restoration and security review.

R1: identity, tenant, customer portal, CRM, AI routing and email foundation. R2–R4: marketing, commerce, automation and enterprise scaling. All 26 engines remain target scope, not implemented.
