# Engines 10–15
10 Ticket reply storage with customer ownership check.
11 Landing page draft and published lookup; render body as escaped text, not trusted HTML. Editor, publication authorization and lead capture pending.
12 Marketing rule schema and follow-up eligibility policy; event scheduler pending.
13 Email queue and PHP native mail transport; no automatic delivery worker enabled. Consent, suppression, quota, retry and sender configuration must be enforced before sending. mail() true means accepted for local delivery, not delivered.
14 Open/click signal repository with hashed opaque tokens. Tracking endpoint, token persistence in outgoing messages, signed destination links, IMAP reply and bounce processing pending. Opens/clicks are imperfect signals.
15 Ad budget draft repository; no live ad creation or spending.
Apply 006 after earlier migrations. All new repositories require trusted authenticated context; no new HTTP endpoints. Tests and deployment not verified.
