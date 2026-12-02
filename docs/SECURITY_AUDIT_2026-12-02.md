# Security Review — 2026-12-02

## Executive result

**Status: code-level baseline is strong; production release is not yet security-approved.**

- Repository: crm029/cosmetic, public repository, branch main.
- Reviewed the current 156-file repository tree and the authentication, authorization, payment, upload, database, session, logging, routing, and deployment-related code available in GitHub.
- Scanned the complete Git history: **874 commits, 0 Gitleaks findings**. The report was generated with redaction enabled.
- Current GitHub Actions run: successful. **160 tests passed (766 assertions)**.
- Composer dependency audit: passed in CI.
- PHP syntax checks, fresh SQLite migrations/seeders, scheduled-task validation, JavaScript syntax, and Blade compilation: passed in CI.

This is a code and repository review, not a penetration test or a verification of the live hosting account.

## Controls confirmed in code

| Area | Finding |
|---|---|
| Authentication | Admin password login and customer OTP login are implemented. |
| Admin authorization | Admin routes use authentication plus an admin middleware. Admin access additionally requires TOTP MFA. |
| Password hashing | The User model uses Laravel's hashed cast. Bcrypt is configured with 12 rounds. |
| Session security | Session encryption is enabled by default in the sample environment; production code enforces Secure, HttpOnly, and SameSite=Lax. Session IDs are regenerated on authentication. |
| Rate limiting | Admin login, customer OTP send/verify, MFA, order tracking, payment retry, checkout, coupon, and contact endpoints have throttles. Some limits are keyed by both IP and identity. |
| CSRF | Laravel's web middleware provides CSRF protection for state-changing web forms. |
| Input validation | Controllers validate form input server-side. |
| SQL injection | Application queries use Eloquent/query-builder bindings. Dynamic stock SQL uses bound values. |
| XSS | Blade output is escaped by default; JSON-LD uses JSON_HEX flags; CSP uses per-response script nonces. |
| Security headers | CSP, X-Content-Type-Options, X-Frame-Options, Referrer-Policy, Permissions-Policy, and conditional HSTS are present. |
| Uploads | Image uploads are type/size constrained; GLB uploads receive structural validation and external resource references are rejected. |
| Payments | Payment is confirmed by server-side Zarinpal verify using the stored order amount and authority; callback parameters alone do not mark an order paid. |
| Inventory | Stock reservations and fulfillment use database transactions and row locks; duplicate fulfillment is guarded. |
| Dependencies | Composer lockfile exists, Composer audit runs in CI, and Dependabot checks Composer and GitHub Actions weekly. |
| Secrets in Git | .env is ignored, the sample environment contains placeholders, and the full-history Gitleaks scan found no matches. |

## Changes made during this review

1. Changed shared store settings caching to be scoped to the current HTTP request, preventing stale settings from leaking between requests in long-lived application/test processes.
2. Added a dedicated daily security log channel at storage/logs/security.log, retained for 30 days.
3. Added security events for failed/successful administrator login, failed customer OTP verification, failed administrator MFA enrollment/verification, and denied access to admin routes.
4. Updated the about-page feature assertion to match the redesigned heading markup.
5. Re-ran CI successfully: 160 tests and 766 assertions passed.

Security logs intentionally record IP, user ID where available, and only the last three digits of a mobile number; they do not record passwords, OTP values, or API credentials.

## Findings requiring action before production approval

### High priority — hosting document root

The hosting layout previously described for this project places the Laravel application folders under public_html and uses a root-level rewrite to route requests into public/. Laravel's recommended arrangement is to make the domain document root point directly to the project's public/ directory.

The actual DirectAdmin domain configuration and the root-level .htaccess were not available through GitHub, so their effectiveness cannot be certified here. Configure the document root as:

/home/nayric/domains/cosmetic.nayrica.ir/public_html/public

Keep app, bootstrap, config, database, resources, routes, storage, vendor, and .env outside the web document root. Do not remove the existing deployment rewrite until the new document root has been tested.

### High priority — 0098SMS credentials in request URL

The current 0098SMS integration uses the provider's documented GET-style link API and sends account parameters in the query string. Query strings may be captured by provider, proxy, or web-server access logs. The application does not intentionally log the request URL, but that does not remove upstream exposure.

Ask 0098SMS whether the account supports a credential-safe POST/SOAP endpoint or another authenticated API. Do not change GET to POST without provider documentation because that may break delivery. If access logs may already contain the password, rotate the SMS password after checking the provider's supported method.

### High priority — production configuration is not observable from GitHub

Verify directly in DirectAdmin/server configuration before launch:

- APP_ENV=production
- APP_DEBUG=false
- A unique APP_KEY stored only in the server environment
- APP_URL=https://...
- HTTPS certificate and HTTP-to-HTTPS redirect
- SESSION_SECURE_COOKIE=true
- Database credentials are unique to this application and have only required database privileges
- .env, logs, backups, Git metadata, and application source are not directly web-accessible
- storage and bootstrap/cache have minimum required write permissions

The application forces HTTPS URL generation and secure session cookies in production, but this alone does not prove that the web server redirects HTTP requests.

### Medium priority — password reset flow

A password_reset_tokens table exists and Laravel's password broker is configured with a 60-minute expiry and a 60-second throttle. However, the current routes/controllers do not implement an active password-reset request and reset-link flow. Customer access currently uses OTP; administrator password recovery is a console-only MFA recovery process, not a password reset link.

Do not treat timed password reset as implemented until a complete reset flow is added and tested. If password reset is introduced, use expiring, single-use, hashed tokens and rate limits.

### Medium priority — CORS

There is no config/cors.php and no API route file in the current project. No permissive CORS allow-origin policy was found; browser same-origin behavior is therefore the current default. If a separate frontend or API is added, explicitly configure an allowlist of exact trusted origins and test preflight requests. Do not enable wildcard origins with credentials.

### Medium priority — security monitoring

Security events now go to storage/logs/security.log. This is application-level event recording, not an alerting/monitoring service. Configure log rotation/retention and an alert or periodic review process on the host. Never expose the log file publicly.

### Medium priority — MySQL and external provider testing

CI uses SQLite. It does not prove MySQL locking/concurrency behavior. Before accepting real orders, test migrations and concurrent checkout/stock reservation on the exact MySQL version used by the host. Run Zarinpal sandbox tests for success, failure, repeated callbacks, amount mismatch, and retry. Run 0098SMS delivery tests using the real account.

### Repository visibility

The GitHub repository is currently public, so source code is publicly readable. No credential matches were found in the complete Git history scan. If source confidentiality is required, make the repository private only after changing the deployment poller to authenticate to GitHub; its current public codeload download method will not work with a private repository.

## Release gate

Do not mark the store production-ready until the document-root and production-environment checks, SMS credential handling, MySQL concurrency tests, payment/SMS sandbox tests, backup/restore test, and host-level log/access restrictions have been completed.

A clean automated scan and passing tests reduce risk; they do not prove that the application is unhackable.
