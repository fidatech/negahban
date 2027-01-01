# Negahban · نگهبان

**A self-hosted security & quality watchman for the Fida Technologies fleet.**

Negahban points a battery of scanners at your own sites and systems and gives
each one a prioritized, bug-bounty-style report: what's weak, where, how bad,
and how to fix it — plus a letter grade so you can see the strength of every
site at a glance.

It is a **defensive assessment tool**. It *discovers and reports* problems
using standard, authorized, open-source scanners. It does not craft or keep
exploit payloads.

> ⚠️ **Only scan systems you own or are explicitly authorized to test.**
> Active modules are disabled until you mark a target *authorized*, and won't
> touch production unless you opt in per-target. Keep it that way.

---

## What it checks

| Module | Group | What it finds | Engine |
|---|---|---|---|
| `headers` | passive | Missing HSTS/CSP/X-Frame-Options, version banners, insecure cookie flags | native PHP |
| `tls` | passive | Weak protocols/ciphers, bad/expiring certs, Heartbleed/ROBOT etc. | testssl.sh |
| `exposed_files` | passive | Served `.env`, `.git`, DB dumps, `phpinfo`, Telescope/Ignition, backups | native PHP |
| `frontend_slop` | passive | Lorem ipsum, leaked stack traces, raw AI output, broken links, mixed content | native PHP |
| `lighthouse` | passive | Performance / SEO / accessibility / best-practices below target | Lighthouse |
| `secrets_repo` | code | Committed API keys, tokens, private keys, DB creds (full git history) | gitleaks |
| `code_quality` | code | Debug leftovers (`dd`/`console.log`), string-interpolated SQL, disabled TLS verify, `eval`, god-files, TODO clusters, PHPStan errors | PHPStan + heuristics |
| `nuclei` | **active** | Known CVEs, default creds, exposed panels, misconfigurations | nuclei |
| `zap_active` | **active** | Injection-class issues (SQLi, XSS, traversal…) via spider + active scan | OWASP ZAP |

**active** = intrusive. Never runs unless the target is authorized (and, on
production, has an active module explicitly enabled). DoS/fuzz nuclei
templates are excluded by default.

Each site gets a **score (0–100)** and **grade (A–F)**: start at 100, lose
weighted points per finding on a diminishing curve, so one critical and ten
lows don't look the same.

---

## Quick start (Docker — everything included)

The scanner image carries the whole toolchain (nuclei, testssl.sh, lighthouse
+ Chromium, gitleaks, PHPStan), so you don't install anything by hand.

```bash
cp .env.example .env
# set DB_PASSWORD, and a strong NEGAHBAN_ZAP_API_KEY if you'll use ZAP

docker compose build
docker compose up -d

# one-time app setup inside the app container
docker compose exec app composer install
docker compose exec app php artisan key:generate
docker compose exec app php artisan migrate --seed

# create your first admin (or set NEGAHBAN_ADMIN_* in .env before seeding)
docker compose exec app php artisan tinker --execute="\
  App\Models\User::create(['name'=>'You','email'=>'you@fida.af',\
  'password'=>Hash::make('use-a-strong-one'),'role'=>'admin']);"
```

Open **http://localhost:8000**, sign in, add targets.

The `worker` container runs the queue (scans happen there), and `scheduler`
runs the nightly sweep at 02:30.

To enable the active ZAP scanner, set in `.env`:
```
NEGAHBAN_ZAP_ENABLED=true
NEGAHBAN_ZAP_API_KEY=your-strong-key   # must match docker-compose zap service
```

## Manual install (your own server)

Requirements: PHP 8.2+, Composer, MySQL 8 (or SQLite), Redis (optional),
Node 18+ (for Lighthouse). Install the scanner binaries and put them on PATH,
or set their paths in `.env` (`NEGAHBAN_BIN_*`):
[nuclei](https://github.com/projectdiscovery/nuclei) ·
[testssl.sh](https://testssl.sh) ·
[lighthouse](https://github.com/GoogleChrome/lighthouse) ·
[gitleaks](https://github.com/gitleaks/gitleaks) · PHPStan.

```bash
composer install
cp .env.example .env && php artisan key:generate
php artisan migrate --seed
php artisan serve
php artisan queue:work --queue=scans --timeout=1200   # in a second shell
```

Modules whose binary is missing simply skip (reported as *skipped* on the
report) — so Negahban is useful on day one with just the native PHP modules,
and gets deeper as you install more tools.

---

## Adding your domains

Dashboard → **Add target**:

- **URL** — the site to scan (`https://app.example.com`).
- **Environment** — `staging` or `production`. Staging can be actively scanned
  once authorized; production needs you to also tick an active module.
- **Repository URL** *(optional)* — enables `secrets_repo` and `code_quality`.
  Give the scanner host read access (deploy key) for private repos.
- **Modules** — leave all unticked to run every passive module; tick the
  active ones only when you mean it.
- **Authorized** — the attestation that unlocks active scanning.

Or from the CLI:

```bash
php artisan negahban:scan                 # queue a scan of every active target
php artisan negahban:scan realisterp.com  # one target (id or host match)
php artisan negahban:scan 5 --sync        # run inline and print the grade
```

The nightly sweep (02:30) is defined in `routes/console.php`.

---

## How the authorization gate works

`Target::canRunIntrusive()` is the single guard:

1. No `authorized_at` → **passive only**, always.
2. Authorized **staging** → active modules allowed.
3. Authorized **production** → active modules allowed **only if** you
   explicitly enabled at least one active module for that target.

`resolvedModules()` drops any intrusive module that the gate disallows, so a
misconfigured scan can never become an attack. This is covered by
`tests/Unit/TargetAuthorizationTest.php`.

---

## Extending

Add a scanner in three steps:

1. Implement `App\Services\Scanner\Contracts\ScannerModule` (see any module in
   `app/Services/Scanner/Modules/`). Emit `FindingData` objects.
2. Register it in `config/negahban.php` under `modules` with a slug, label,
   group, and whether it's `intrusive`.
3. Done — it shows up in the target form, the manager runs it, and its
   findings are graded automatically.

Tune severity weights and grade thresholds in the same config file, and the
sensitive-path / slop-marker wordlists too.

---

## Production-readiness (the 32 rules)

Negahban itself was built against your checklist. Highlights:

- **Security:** Argon2id hashing (`config/hashing.php`), server-side RBAC
  (`User::canOperate`, request authorization), no raw-SQL interpolation
  (Eloquent + bindings), rate-limited login and scan endpoints, Secure /
  HttpOnly / SameSite cookies, secrets only in `.env`.
- **Reliability:** every external scanner call has a hard timeout
  (`ProcessRunner`), a failed module never sinks a scan, structured logs with
  no secrets, queued jobs with a failure path that un-sticks "running" scans.
- **Speed/interface:** paginated lists, cached score/grade roll-ups (no
  recompute on read), responsive + RTL-aware dark UI, reduced-motion respected,
  empty-states, skeleton-free instant reads.
- **Scaling:** stateless app + DB/Redis, all heavy work on the `scans` queue,
  proxy/load-balancer trusted, unique jobs prevent duplicate scans.

Rules needing multiple servers (27, 29, 30) apply once you scale out; on a
single box they're marked N/A, per your checklist.

---

## Layout

```
app/Services/Scanner/         the engine
  Contracts/ScannerModule.php  module interface
  Support/                     FindingData, Severity, ScanContext, ProcessRunner
  Modules/                     one file per scanner
  ScannerManager.php           orchestrates a scan
app/Services/Grading/          score + letter grade
app/Jobs/RunScanJob.php        queued scan (unique per target)
app/Http/                      controllers, auth, request validation
config/negahban.php            module registry, weights, wordlists
resources/views/               dashboard, targets, scan reports
docker/scanner/Dockerfile      app + full toolchain image
```

Built for **Fida Technologies** · فدا تکنالوژی
