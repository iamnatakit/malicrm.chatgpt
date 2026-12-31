# R1 Phase 4: Marketing Studio (simulation only)

Open /marketing.html as a staff account with marketing.manage. Existing CRM, workflow scheduler, and mail delivery interfaces remain unchanged. Migration 015 is additive. No new runtime dependencies.

## Operating workflow
1. Create immutable plain-text email templates. Create a new template for revisions.
2. Create a customer segment using email domain, won deal and/or open ticket conditions.
3. Create a draft campaign with one to ten steps. First delay can be zero; later delays are 1–43,200 minutes after the previous simulated step.
4. Activate **simulation**. Manual campaigns require explicit Enroll batch. Preview counts up to 100 not-yet-enrolled matching customers; blocked customers are counted separately.
5. Auto responder campaigns observe committed CRM lead-converted activity after the activation activity-ID watermark; they do not retroactively enroll older activity. A tick enrolls up to 100 matching customers once per campaign, then processes up to 100 due journeys. Activation watermark is a staging boundary, not a durable event delivery offset; simultaneous transactions near activation require operational review.
6. Click Process due steps or schedule the explicit CLI command on staging: `php backend/bin/marketing-simulate.php TENANT_ID CAMPAIGN_ID`. No cron is installed automatically. Repeat ticks for additional batches. All dates are UTC. Pause prevents new enrollment and execution; resume retains due dates. Cancel a pending journey to stop it.
7. Latest 100 journeys/events and aggregate counts are visible. Enrollment and before every simulated step check latest email_marketing consent and marketing_suppressions. Existing trusted mail-feedback adapter adds suppression upon reply/bounce. Blocked/cancelled journeys are terminal; no automatic re-enrollment.

## API
All endpoints below start with /api/marketing-studio and require staff bearer token and marketing.manage. Tenant comes exclusively from token.
- GET/POST templates, segments, campaigns
- GET analytics (simulation counts only)
- GET/PATCH campaigns/{id}; PATCH status active or paused
- POST campaigns/{id}/preview, enroll, tick (empty JSON object)
- POST campaigns/{id}/cancel with journey_id string

## Safety and limitations
The simulator never inserts into email_jobs, calls a transport, modifies sender settings, or reports real sends/opens/clicks. Keep MAIL_DELIVERY_ENABLED=0; do not activate legacy live workflow or mail processes. Existing legacy workflows are independent of Marketing Studio. Templates/steps are immutable and journey enrollment is unique by tenant/campaign/customer. Campaign status transitions and tick/enroll/cancel are audited; campaign locking serializes operations. Actual deliverability, tracking attribution, webhook/provider adapters, configurable event triggers, event outbox, bulk pagination, editable template versions, production scheduling and browser E2E remain future work. Real mailing requires a separately reviewed implementation and explicit authorization.
