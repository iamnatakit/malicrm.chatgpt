# MALICRM.COM — Phase 9 Shared Plesk Staging Runbook (TH)

**สถานะ:** แผนและชุดตรวจสอบก่อนติดตั้งเท่านั้น; ยังไม่ได้สร้าง subdomain, DB หรือ deploy บน Plesk จริง. Phase 8 baseline `e4dca9b64b597a3ad3f1eafbcf04529a1551ef14`, PR #1 → develop (draft ณ เวลาตรวจสอบ). Phase 9 ไม่ merge หรือตั้งค่าการ deploy อัตโนมัติ. ตรวจ commit และ CI ใหม่ก่อนติดตั้งทุกครั้ง.

## A. ข้อมูลที่ผู้ดูแล Hosting ต้องยืนยัน (Gate A)
- [ ] URL staging ที่ได้รับอนุมัติ (เสนอ staging.malicrm.com); DNS และ TLS เฉพาะ subdomain; ป้องกันการเข้าถึงโดยบุคคลภายนอกด้วย Plesk password protection หรือ IP restriction ที่ไม่ทำลาย Bearer Authorization; noindex เป็นเพียงส่วนเสริม ไม่ใช่ access control.
- [ ] Web PHP และ PHP CLI **8.4** ที่ provider รองรับจริง; openssl, PDO MySQL, intl, session, JSON, ctype, iconv; Composer package platform requirements; private writable Symfony cache/log.
- [ ] MySQL **8.4** reference; provider ยืนยัน version, InnoDB, utf8mb4, migration account privileges (CREATE/ALTER/INDEX/REFERENCES รวมทั้ง DML และ GET_LOCK ตาม runner). MariaDB/older MySQL/PHP ต้องทดสอบ compatibility แยก ห้ามถือว่าผ่าน.
- [ ] ชื่อ DB และ DB user สำหรับ Staging เท่านั้น; user ไม่มีสิทธิ์เข้าถึง Production; Plesk DB server/port ระบุโดย provider. มีพื้นที่สำหรับ ZIP, extract, log, encrypted backup และ DB restore.
- [ ] เปลี่ยน document root เป็น backend/public ได้จริง; Apache rewrite + bearer header forwarding; Nginx-only ต้องมี equivalent routing โดย provider. ห้ามใช้ repository root/backend/config เป็น webroot.
- [ ] มี Plesk PHP scheduled task/CLI สำหรับ preflight และ migrate. ต้องมี private interactive CLI หรือขอ provider ดำเนินการสำหรับ account + MFA; ไม่มี private interactive path → Blocked. ห้ามเปิด migration/enrollment ผ่าน HTTP หรือใช้ Scheduled Tasks ที่ log secret.
- [ ] ยืนยันขีดจำกัด disk, CPU, RAM, DB connection, task/exec timeout; backup/restore policy, RPO/RTO; ทดสอบ staging จริงก่อนตัดสิน.
- [ ] ผู้อนุมัติและเวลา UAT, ผู้ประสานงาน provider; ไม่มี credentials ใน Git หรือ UAT evidence.

## B. รับและตรวจสอบ Release (Gate B)
1. เลือก Actions run จาก PR #1 ที่ head SHA ตรงกับ candidate ที่ review แล้ว และ PHP + Python research jobs ผ่าน; Python เป็น CI เท่านั้น. ไม่ต้อง merge เพื่อทดสอบ staging. ห้ามเลือก zip จาก main/develop ที่ไม่ตรง.
2. ดาวน์โหลด artifact Phase 9 (MALICRM-Phase9-Plesk); outer archive มี ZIP และ .sha256. ตรวจบน workstation: `sha256sum -c MALICRM-Phase9-Plesk.zip.sha256` (Windows ใช้ Get-FileHash -Algorithm SHA256 เทียบกับไฟล์ .sha256). แตก ZIP แล้วตรวจ `SHA256SUMS.txt` และ BUILD_COMMIT.txt ก่อนเพิ่ม config. Composer vendor และ build-time composer.lock อยู่ใน ZIP; dependency lock ยังไม่ได้ commit จึงล็อกตัว artifact ไม่ใช่ทุก future build.
3. ตรวจว่าไม่มี .env, hosting.local.php, database dump, ai-service, router.php, issue-token.php หรือ test fixtures. database/*.sql เป็น migration schema เท่านั้น. Upload ด้วย File Manager/SFTP ไปยัง directory ส่วนตัวที่ staging subdomain เป็นเจ้าของ. **อย่า upload ZIP หรือ manifest ไป public root**.
4. ตัวอย่าง path เชิงแนวคิด: <staging-private>/release/backend/public เป็น document root; <staging-private>/release/database เป็น migration directory. Path ที่แท้จริงต้องมาจาก Plesk ไม่ใช่เดาจาก domain. ตั้งสิทธิ์แบบ least privilege; ไม่ใช้ chmod 777.
5. ปิด debug และไม่เปิดเผย PHP errors; no logs with Authorization, passwords, OTP, secrets, PII. หากมี reverse proxy ให้ตรวจ HTTPS enforcement และ Origin/Bearer behavior จริง; ไม่ใช้ PHP built-in server ใน hosting.

## C. Staging configuration (Gate C)
- สร้าง DB ใหม่และ account แยกผ่าน Plesk; ไม่มี Production customer records. ใช้ synthetic `@example.invalid` และ mock channel IDs เท่านั้น.
- ตั้ง APP_ENV=prod สำหรับ staging ซึ่งหมายถึง Symfony production mode ไม่ใช่ Production website.
- ใช้ environment ของ hosting หรือ copy backend/config/hosting.example.php เป็น hosting.local.php ภายนอก webroot. สร้าง random APP_SECRET 32 bytes ขึ้นไปด้วยเครื่องมือ trusted เช่น openssl rand -hex 32 และเก็บ encrypted backup แยก. ไม่ใช้ secret เดิมของ PROD. Environment มี precedence เหนือ local config; ยืนยัน web/CLI ค่าตรงกัน.
- กำหนดชัดเจน MAIL_DELIVERY_ENABLED=0, MAIL_OPEN_TRACKING_ENABLED=0, MALI_SANDBOX_WEBHOOK_ENABLED=0, AI_MOCK_DRIVER=php, MALI_REQUIRE_PRIVILEGED_MFA=1. ไม่ตั้ง AI_MOCK_URL, AI_MOCK_INTERNAL_KEY หรือ MALI_SANDBOX_WEBHOOK_KEYS. Billing มีเฉพาะ sandbox ไม่มี real gateway. ไม่ใส่ SMTP/LINE/Meta/Payment API keys. ปิด mail/worker scheduled tasks. ไม่เปิด outbound ingress webhook จริง.
- ไม่ใช้ MIGRATION_DIR override; packaged /database ถูกกำหนดเป็นค่า default.
- ตรวจ CLI แบบ read-only ผ่าน Plesk Scheduled PHP script หรือ trusted CLI:
```
<provider PHP 8.4 executable> backend/bin/staging-preflight.php --before EXPECTED_STAGING_DB
```
  ใช้ actual DB name ของ staging ที่ตรวจสอบกับ Plesk UI. Exit 0 หมายถึงเฉพาะ CLI/config/schema checks ผ่าน, ไม่ยืนยัน physical isolation, web handler, grants, data provenance หรือ backup. หาก FAIL หยุดก่อน migration. ห้ามใช้กับ PROD. ไม่เปิดสคริปต์เป็น web endpoint. หาก DB มี data legacy ไม่มี journal ให้หยุดและขอแผน legacy migration แยก.

## D. Backup, migration และ bootstrap (Gate D)
- [ ] Backup staging DB, code/config และ key ตามสภาพก่อนเปลี่ยน. สำหรับ DB ใหม่ บันทึก empty baseline; ห้าม backup/import PROD มาใช้. เก็บ encrypted backup นอก webroot และทดสอบ restore DB แยก; บันทึกเวลาและ row count. หยุด writes ระหว่าง migrate.
- [ ] เมื่อ Gate A–C ผ่านและ backup verified ให้รัน `php backend/bin/migrate.php` ผ่าน PHP 8.4/one-time task บน staging เท่านั้น. ไม่ใช้ --confirm-legacy-011 กับ DB ใหม่. บันทึก exit/output ที่ไม่มี secret. เมื่อ fail หยุด ไม่แก้ schema_migrations เอง.
- [ ] รัน `php backend/bin/staging-preflight.php --after EXPECTED_STAGING_DB` ตรวจ applied checksums 001–019. รัน migrate ซ้ำเพื่อทดสอบ idempotence. ปิด one-time task. เว็บ /health และ /ready ต้องตอบ 200, /ready ต้อง ready.
- [ ] Bootstrap staging-only tenant ผ่าน approved Plesk SQL UI: `INSERT INTO tenants(name) VALUES ('UAT Bootstrap');` จด generated tenant ID. Private terminal: `php backend/bin/account.php create TENANT_ID admin@example.invalid staff -` ป้อน one-time strong password ผ่าน stdin แบบไม่ echo/log (provider secure terminal). จด generated account ID. Grant `users.manage` โดย `php backend/bin/account.php grant TENANT_ID ACCOUNT_ID users.manage`; อนุมัติ `php backend/bin/platform-admin.php grant ACCOUNT_ID` เฉพาะ trusted staging operator. `php backend/bin/mfa.php enroll ACCOUNT_ID` ผ่าน private interactive terminal; ไม่บันทึก secret หรือ OTP. MFA enforcement คง ON ตลอด; รอ next TOTP step ก่อน login. หากไม่มี private terminal ให้ provider ช่วย ไม่สร้าง web bootstrap endpoint.
- [ ] สร้าง plan และ provision Tenant A/B ผ่าน /saas.html, เจ้าของแต่ละ tenant ต้อง enroll MFA ก่อน login. Grant RBAC เฉพาะสิทธิ์ UAT ที่ระบุ; สร้าง customer A/B ผ่าน CRM แล้วสร้าง linked customer account ผ่าน admin console; ไม่ import production.

## E. UAT execution & evidence
ใช้ [r1-phase9-uat-cases.csv](r1-phase9-uat-cases.csv) (UTF-8, status NOT_RUN ณ วันจัดทำ) ทำสำเนา private สำหรับผลจริง; ห้าม commit logs/PII/secret/OTP/token ลง public repo. บันทึก Build SHA, host, DB alias, tester, UTC+7 timestamp, status PASS/FAIL/BLOCKED, evidence ID, defect ID. Expected HTTP negative tests ใช้ account และ fixture ของ UAT เท่านั้น. ตรวจ HTTP headers (GET /health), php handler และ private files จาก workstation บน staging; ไม่ส่ง scan ไป Production. ตรวจ HTTPS certificate และ HTTP→HTTPS, 401/403 ขณะไม่ auth, 404 cross-tenant where specified. UI consoles อาจเปิด static asset ได้ การป้องกันคือ API auth และ staging perimeter.
- Baseline performance target ที่เสนอ (ต้องอนุมัติก่อน): 5 concurrent synthetic users / 10 นาที ภายใต้ limit provider, p95 interactive API ≤2s (ไม่รวม network variability), error rate <1%, zero tenant leakage; หยุดถ้า provider resource alert หรือ 5xx ต่อเนื่อง. ไม่มี load test จริงใน Phase 9 นี้.
- Gate release: 100% critical/high execution tests PASS (excluding decision record UAT-066), 0 unresolved critical/high, regression CI passed for candidate, backup restore timed and verified, MFA for privileged users, no actual outbound messages or real charges, no public files/credentials, documented medium/low exceptions approved. No-Go if blocked gate. User/business owner signs UAT and approves release separately.
- Rollback staging: suspend access/requests, preserve redacted evidence, restore paired prior release + matching DB backup and matching APP_SECRET, rerun read-only preflight and /ready; never point staging at PROD. If data loss or schema mismatch unclear, stop and use provider help.
- Production remains untouched; actual release/merge requires separately authorized process.

## F. Evidence summary template
Matrix contains 66 rows: 26 Critical (including final decision), 34 High, 6 Medium; all NOT_RUN until executed on actual staging.
Candidate SHA: ___ | CI run: ___ | UAT start/end: ___ | Provider/plan: ___ | PHP web/CLI: ___ | MySQL: ___ | Staging URL: ___
Cases: total ___ / PASS ___ / FAIL ___ / BLOCKED ___ / NOT_RUN ___ | C/H defects ___ | Restore elapsed ___ | RPO/RTO target ___
Ops sign-off ___ | Security review ___ | Business owner ___ | Decision GO / NO-GO ___ | Date ___
