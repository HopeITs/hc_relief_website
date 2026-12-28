# Security source and dependency audit — 2026-12-17

## Dynamic follow-up confirmation

After the performance run ended, `dynamic-probes.php` ran exclusively against `f2f_web_audit_20261217`. It refuses other database names and checks `SELECT DATABASE()`. Each scenario uses a transaction and rolls back in `finally`; final transaction level was zero. Detailed booleans are retained in `dynamic-probes.json`. This follow-up supersedes the earlier source-only status of SEC-01 below.

- **SEC-01 confirmed:** seeded data account had contacts.view revoked inside the transaction; `contacts_view_allowed=false`, but querying a newly inserted synthetic person's national number through AttachmentStore::findRecords returned that person (one hit). The sensitive query value is omitted from the result JSON.
- **Stale person save confirmed:** first service save changed a synthetic name; second save carrying an older full-person payload changed only notes intentionally but reverted the name. This tests the real PersonService and the editor's payload shape, rather than simultaneous browser requests.
- **Stale family questionnaire confirmed:** a fresh save changed rooms_count from 2 to 4; saving an older form with a new note reverted it to 2. Uses the real FamilySurvey::load/form/save methods and a new synthetic family and visit. Evidence: app/Livewire/Visits/FamilySurveyForm.php:119 and app/Services/Visits/FamilySurvey.php:185 onward.
- **Complaint prefix rendering confirmed:** the actual Blade timeline formatter displayed a normal human note; hid `sys:audit:human note`; and interpreted human-entered `sys:created` as a system creation message. No complaint was persisted.

No app code or dependency was changed. The new synthetic rows, grant revocation and generated audit events were rolled back. The script's first family fixture exceeded the code column length; it was corrected to five characters and the final full run completed all four scenarios.

Scope: local workspace and four unauthenticated localhost GET requests only. No production probes, exploit payloads, database mutations, load test, or dependency changes. Skill used: cybersec-devsecops-manager. Threat model: unauthenticated login/reset abuse; authenticated capability bypass and PII inference; malicious uploads; stale or cached sensitive responses; vulnerable dependencies. Source findings below are not claims of successful exploitation.

## Dependency checks

`composer audit --format=json`: 32 advisory entries across 8 packages: 8 high, 20 medium, 4 low. Some advisories overlap or concern features not enabled by this application; this is not 32 demonstrated application exploits. Exact IDs, affected ranges, severity and upstream links are retained in composer-audit.json.

| Package | Installed | Advisory entries |
| --- | --- | --- |
| guzzlehttp/guzzle | 8.6.4 | 1 high |
| laravel/framework | 13.45.0 | 6 medium |
| symfony/error-handler | see composer.lock | 1 medium |
| symfony/http-foundation | 7.4.25 | 3 high, 4 medium, 1 low |
| symfony/http-kernel | 7.4.25 | 1 high, 5 medium |
| symfony/mailer | see composer.lock | 1 medium, 1 low |
| symfony/mime | 7.4.24 | 3 high, 1 medium, 1 low |
| symfony/routing | see composer.lock | 2 medium, 1 low |

Ranges in the audit indicate patched release boundaries of Guzzle 8.8.1, Laravel 13.46.0 and Symfony 7.4.27 for the installed major/minor lines. These are advisory boundaries, not a tested upgrade resolution. Composer must resolve compatibility and the existing suite must run before updating. Composer itself also emitted an outdated-version security warning.

Notable upload-related upstream advisory: [CVE-2026-149603](https://symfony.com/cve-2026-149603), crafted multipart requests creating UploadedFile objects pointing to server files. Installed http-foundation is in the affected range. Application exploitability was not attempted or established.

`npm audit --json`: 0 vulnerabilities; audit metadata reports 81 dependencies. Full output retained in npm-audit.json. Both audits initially hit restricted-network DNS failures and succeeded after approved read-only network escalation.

## Source findings

### SEC-01 — National-number inference through attachment record picker (medium)

Evidence: app/Services/Attachments/AttachmentStore.php:273-305, especially :298. `findRecords()` authorizes `people.manage` for person records, then includes `national_number LIKE ?` without requiring `contacts.view`. app/Services/People/PeopleAccess.php:29-33 explicitly states national numbers follow contacts.view. The method is reached by app/Livewire/Attachments/Panel.php:187.

Reproduction scenario for an isolated test: grant a user people.manage and the read permissions needed to open the drawer, withhold contacts.view; search for a known national-number fragment in the add-attachment person picker. A matching person's name/id can reveal whether the fragment exists. Repeated prefix queries could infer a number. This was traced in source, not run against user data. Default data-entry role includes contacts.view, so the gap particularly matters for custom capability grants.

Recommendation: only add the national-number search predicate when contacts.view is granted. Add a regression test for a custom capability account.

### SEC-02 — CSP lacks script-source restrictions (hardening gap)

Evidence: app/Http/Middleware/SecurityHeaders.php:21. Observed login response has `base-uri 'self'; object-src 'none'; frame-ancestors 'none'; form-action 'self'`; it has neither default-src nor script-src. Framing/forms/objects are constrained, but injected script execution is not constrained by this policy. No actual XSS was demonstrated. Introduce a tested nonce/hash policy compatible with Livewire/Alpine rather than breaking interactive pages.

### SEC-03 — Private attachment bytes remain browser-cacheable for five minutes (privacy hardening)

Evidence: app/Services/Attachments/AttachmentStore.php:528 sets `Cache-Control: private, max-age=300`. Logout/revocation prevents future authorized network downloads but cannot revoke a fresh browser-cache copy. For identity documents on shared staff computers consider `private, no-store`; this does not remove previously downloaded files. No user-document access was attempted.

## Verified controls and limits

- GET /ar/login returned 200 and Cache-Control no-store, private.
- GET /ar/families, /ar/admin/accounts, /ar/attachments/1 each returned 302 to /ar/login without authentication.
- Security headers were present on all four responses. No HSTS expected over local HTTP; code adds it for secure production/staging requests.
- Password links are signed, expire after 60 minutes and bind to password/email; generated root comes from configured APP_URL. Reset rotates remember token and deletes database sessions. Login/reset routes have throttles.
- Upload code checks size, extension and byte-detected MIME; uses random names and private storage; rejects path traversal; downloads recheck per-center record capabilities. The upstream dependency advisory still warrants updating.
- Livewire persistent middleware reapplies locale/account/center constraints. Relevant services recheck authorization; no general authorization bypass was established.
- These checks do not establish production WAF/TLS, backup encryption, malware scanning, penetration-test coverage or load capacity.
