# IdolRanking deployment scripts

## Access-log GeoLite2 Country database

Access-country detection reads a local `GeoLite2-Country.mmdb` file. Hostinger's documented CDN headers provide IP forwarding but do not provide a verified country code for this application. The Laravel code makes no GeoIP network requests. The default private path is `storage/app/private/geoip/GeoLite2-Country.mmdb` in the Laravel checkout; set `GEOLITE2_COUNTRY_DB` to another absolute private path only when necessary. Never place this database under `public_html` or commit it. The PHP user must be able to read it. Without the file, newly recorded countries are NULL and the admin page shows `확인 불가`.

Create a free MaxMind GeoLite account and license key, then obtain the **GeoLite2 Country MMDB** from the MaxMind portal. Extract the `.mmdb` file and place it at the private path above. For updates, use MaxMind `geoipupdate` with its account ID, license key, and `GeoLite2-Country` edition in a private `GeoIP.conf`, or download a fresh MMDB through the account portal. Copy a validated new file to a temporary name in the same directory and rename it into place so requests do not read a partial file. Update regularly; MaxMind requires outdated GeoLite releases to be removed within 30 days of a new release. Keep account credentials outside Git and web directories. No new application cron or queue worker is needed.

The optional `TRUSTED_PROXY_IPS` setting accepts only verified ingress IPs/CIDRs. Leave it blank when Apache's `REMOTE_ADDR` already identifies the visitor. Do not trust an arbitrary `X-Forwarded-For` or country header. Access country uses the same resolved IP as IP restriction and is saved only at access time; historical NULL countries are not inferred later.

Hostinger normally resolves visitor addresses in `REMOTE_ADDR` on managed web hosting. Confirm this for the actual site before adding proxy CIDRs. If Apache still exposes an ingress address, verify the ingress ranges and forwarding behavior with Hostinger first. Use the existing Laravel trusted proxy configuration for the verified chain. [Hostinger CDN visitor IP documentation](https://www.hostinger.com/support/hostinger-cdn-visitor-ip-addresses-in-logs-and-analytics/)

## Historical visitor statistics

Preview a rebuild with `php artisan visitors:rebuild YYYY-MM-DD YYYY-MM-DD --dry-run` using inclusive, completed KST dates. The command displays stored and proposed daily UV/PV and verifies log retention, PV totals and visitor IDs against UTC or KST aggregation windows. Include both affected dates when UTC-keyed UV crosses the requested range. Review the output before repeating the command without `--dry-run`. Use `--allow-incomplete` only after the operator explicitly approves replacing totals from incomplete or unverifiable logs.

The rebuild uses access records with an eligible visitor ID and keeps the earliest UTC timestamp per cookie and KST day. Old access logs have no response status, so previously counted redirects and undetected automation remain in the historical source. The command updates daily aggregates and UV identities atomically and preserves access records.

## Google sign-in configuration

Google OAuth uses Laravel Socialite and the existing `member_social_accounts` table. Configure `GOOGLE_CLIENT_ID`, `GOOGLE_CLIENT_SECRET`, and `GOOGLE_REDIRECT_URI` in the application `.env` only. In Google Cloud Console, create a Web application OAuth client and register these exact authorized redirect URIs for the environments in use:

- Local: `http://idolranking.test/auth/google/callback`
- Production: `https://idolranking.com/auth/google/callback`

The entry URL is `/auth/google`; the callback is `/auth/google/callback`. The requested scopes are `openid`, `email`, and `profile`. Local testing requires the `idolranking.test` host to resolve to the local Apache site, file-backed sessions to work, and the local callback URI to match the Google client configuration exactly. Production must use the non-www HTTPS callback and refresh Laravel's configuration cache after changing `.env`. Do not place client credentials in this repository or expose them in logs.

Google's verified email can link a previously verified, active ordinary member. Unverified, suspended, withdrawn, dummy, and administrator accounts are not automatically linked. New Google members complete nickname and country selection before registration.

## idolranking.com 도메인 이전 점검 (2026-11-29)

2026-11-29 운영 `.env`의 임시 호스트 URL·경로와 Laravel 캐시를 수정해 `ViteManifestNotFoundException`을 해소했습니다. `https://idolranking.com/`은 200, `https://www.idolranking.com/`은 비-www HTTPS로 301 응답합니다. 현재 Laravel 경로는 `/home/u624668418/domains/idolranking.com/idolranking`, 공개 디렉터리는 `/home/u624668418/domains/idolranking.com/public_html`입니다. Hostinger cron에는 이전 임시 호스트의 `artisan` 경로가 남아 있으므로 hPanel에서 새 Laravel 경로로 수정해야 합니다.

운영 설정을 변경할 권한이 있는 작업자가 새 도메인 디렉터리의 Laravel `.env`에서 `APP_URL=https://idolranking.com`, `APP_PUBLIC_PATH=/home/u624668418/domains/idolranking.com/public_html`, `GOOGLE_REDIRECT_URI=https://idolranking.com/auth/google/callback`을 설정하고, 새 Laravel 경로에서 `php artisan optimize:clear`, `config:cache`, `route:cache`, `view:cache`를 실행해야 합니다. Google Cloud Console에도 같은 HTTPS 콜백 URI를 승인된 리다이렉트 URI로 등록해야 합니다. 기존 `.env`의 비밀값은 보존합니다.

Hostinger에서 `idolranking.com`을 기본 도메인으로, `www.idolranking.com`을 같은 사이트의 별칭으로 연결하고 두 이름의 SSL 및 HTTPS 강제를 유지합니다. www → non-www 301을 CDN/패널에서 설정할 수 있다면 그곳에 설정합니다. 그렇지 않으면 운영 전용 `public_html/.htaccess`의 `RewriteEngine On` 바로 아래에 저장소의 `public/.htaccess`와 같은 호스트 규칙을 넣습니다. 이 운영 파일은 배포 스크립트가 복사하지 않습니다. 규칙은 요청 경로와 기존 쿼리 문자열을 유지하며, non-www 요청에는 적용되지 않아 루프가 생기지 않습니다. 기존 HTTP → HTTPS 강제와 함께 적용한 뒤 `https://www.idolranking.com/경로?값=1`의 301 `Location`이 `https://idolranking.com/경로?값=1`인지, non-www 홈페이지가 200인지 확인합니다.

기존 배포 스크립트의 경로와 도메인 설정은 이전 임시 호스트 기준이므로, 다음 배포 전에 새 경로로 검토·수정해야 합니다. 이 문서는 운영 설정을 변경하거나 배포하지 않습니다.

These scripts deploy a specific Git commit from Windows to the verified Hostinger layout. They do not change the production `.env` or `APP_KEY`, run SQL during code deployment, or delete production files.

## Verified deployment settings

- SSH: `u624668418@145.79.26.175`, port `65002`
- Identity default: `$env:USERPROFILE\.ssh\idolranking_hostinger_ed25519`; override with `-SshKeyPath` when needed.
- Host key default: `$env:USERPROFILE\.ssh\known_hosts`; override with `-KnownHostsPath`. The verified host key must already be pinned as `[145.79.26.175]:65002`; SSH always uses `StrictHostKeyChecking=yes`.
- `deploy.ps1`, `initial-release.ps1`, and `database-operation.ps1` use the current Windows profile rather than a machine-specific account path. Each accepts `-SshKeyPath` and `-KnownHostsPath` overrides.
- Laravel checkout: `/home/u624668418/domains/idolranking.com/idolranking`
- Public web root and `APP_PUBLIC_PATH`: `/home/u624668418/domains/idolranking.com/public_html`
- Production branch: `main`
- PHP 8.4: `/opt/alt/php84/usr/bin/php`
- Composer: `/usr/local/bin/composer`, invoked through PHP 8.4

No private key, database password, or production `.env` belongs in this directory.

The PowerShell drivers verify that the private-key ACL is protected and grants full control only to the current Windows account. Standalone SSH commands close/disable stdin and have a 30-second timeout; coordinator operations and staging uploads also have bounded timeouts. Coordinator streaming still sends its script on stdin, and the two destructive confirmations still use the existing interactive local prompt and remote TTY.

## One-time coordinated first release

The one-time initial-release scripts still contain guards for the former temporary domain. They are historical and must not be run against the current production site. Use the routine deployment scripts below for future releases.

Use `initial-release.ps1` only for the reviewed initial release that combines code, the complete local database, and local uploaded media. This workflow is separate from ordinary code deployment and from the standalone SQL tools. It never applies historical SQL patches.

`-Commit` is required and must be the full 40-character SHA to deploy. The local driver requires a clean `main` worktree, fetches the current `origin/main` tip into `FETCH_HEAD`, and verifies the target commit is an ancestor of or equal to that tip. The remote coordinator repeats the SHA, branch, clean-worktree, origin reachability, and production-to-target fast-forward checks. The command also validates the verified SQL checksum, exact canonical table-name set (37 tables including `schema_patch_history`, excluding `fan_post_monthly_views`) and 58 foreign-key definitions, configured production database name and current 25-table baseline, local media inventory, remote destination collisions, Vite manifest, and SSH host key before maintenance mode. It builds from a clean Git archive in an isolated temporary directory, then uploads the dump, build, images, and media into a private mode-700 directory under the production home. No public destination is touched during staging.

The coordinator is streamed over SSH standard input for the non-interactive remote preflight, avoiding Windows command-line length limits. After the protected stage is created, the same coordinator is copied there and SHA-256 verified before stage validation and deployment. The interactive deploy runs from that verified staged file with a TTY and no piped stdin, so its second typed confirmation remains interactive and cannot be consumed as script input.

The remote coordinator uses ordinary pipes for media count/byte inventories and NUL-delimited `find` pipelines for collision checks; it does not depend on `/dev/fd` process substitution. If build, upload, staging validation, or the local confirmation fails before an interactive deployment attempt, the PowerShell driver removes only the current run's exact private stage after checking its generated path, canonical path, owner, mode `700`, and allowed top-level payload names. It leaves the stage untouched when any check fails. Once the remote deployment attempt begins, staging is retained for recovery inspection.

Local validation only (reads GitHub `origin/main`; no npm, SSH, upload, or production change). It requires the local `main` worktree to have no staged or unstaged tracked changes. Untracked developer files are ignored by validation and are never included in the committed-source Git archive or deployment payload; only the explicitly configured dump and media directories are considered as external inputs:

```powershell
.\scripts\deploy\initial-release.ps1 `
  -Commit 8e1e1d7cc7a496945cd3988de36f4f17b9c8fffa `
  -BaseUrl https://idolranking.com `
  -DatabaseDump (Join-Path $env:TEMP 'idolranking-release\idolranking-mariadb118-compatible.sql') `
  -Sha256 BA0C271DF57E377268A7FE4D9CA73FA4E2BFAD3AC4262BAC9EC819955080CACB `
  -TargetDatabase u624668418_idol `
  -ExpectedTableCount 37 `
  -ExpectedProductionTableCount 25 `
  -BackupDecision APPROVED-NO-BACKUP `
  -DryRun
```

The coordinated production command uses the same arguments, removes `-DryRun`, and adds `-Approved`. It requires the user to type the complete confirmation phrase locally, then again on the remote TTY. The phrase includes the exact commit, database name, dump SHA-256, 37 table count, and `APPROVED-NO-BACKUP`. Do not use it until reviewing the dry-run and staged-payload validation:

```powershell
.\scripts\deploy\initial-release.ps1 `
  -Commit 8e1e1d7cc7a496945cd3988de36f4f17b9c8fffa `
  -BaseUrl https://idolranking.com `
  -DatabaseDump (Join-Path $env:TEMP 'idolranking-release\idolranking-mariadb118-compatible.sql') `
  -Sha256 BA0C271DF57E377268A7FE4D9CA73FA4E2BFAD3AC4262BAC9EC819955080CACB `
  -TargetDatabase u624668418_idol `
  -ExpectedTableCount 37 `
  -ExpectedProductionTableCount 25 `
  -BackupDecision APPROVED-NO-BACKUP `
  -Approved
```

The remote coordinator takes the same non-blocking lock used by other deployment helpers and maintains one maintenance window. It rechecks Git and the DB identity before the window, fast-forwards only, runs Composer and Laravel commands with PHP 8.4, and imports the complete dump without running patches. To remain within the Hostinger database user's existing schema grants, it replaces all base tables inside the verified target database instead of dropping and recreating the database itself; the target database identity and `.env` remain unchanged. Preflight stops if views, triggers, routines, or events exist, because they are outside this reviewed dump. It validates the dump SHA-256, exact 37 table names, 58 foreign-key definitions, and MariaDB compatibility during staging and immediately before dropping existing tables. After import it checks both exact counts and table names. Table DDL is not transactional. It synchronizes media additively (no `--delete`) and refuses any existing unexpected storage path. Build assets are published additively with the Vite manifest moved into place last. It verifies unchanged `.env`, `public_html/index.php` and `.htaccess`, exact Git HEAD, HTTP routes, all four Vite entries, and `/fan-garden` redirecting to the homepage (302).
The remote coordinator's initial preflight fetches the current `origin/main` tip into `FETCH_HEAD` without switching the checked-out branch, then verifies the requested commit is contained in that tip and the production HEAD can fast-forward to it. A later fetch immediately before maintenance repeats the reachability check. It otherwise takes the same non-blocking lock used by other deployment helpers and maintains one maintenance window. It rechecks Git and the DB identity before the window, fast-forwards only, runs Composer and Laravel commands with PHP 8.4, and imports the complete dump without running patches. To remain within the Hostinger database user's existing schema grants, it replaces all base tables inside the verified target database instead of dropping and recreating the database itself; the target database identity and `.env` remain unchanged. Preflight stops if views, triggers, routines, or events exist, because they are outside this reviewed dump. It validates the dump SHA-256, exact 37 table names, 58 foreign-key definitions, and MariaDB compatibility once during staging and again immediately before dropping any existing table. After import it checks both exact counts and table names. Table DDL is not transactional. It synchronizes media additively (no `--delete`) and refuses any existing unexpected storage path. Build assets are published additively with the Vite manifest moved into place last. It verifies unchanged `.env`, `public_html/index.php` and `.htaccess`, exact Git HEAD, HTTP routes, all four Vite entries, and `/fan-garden` redirecting to the homepage (302).

### Uploaded image delivery in the initial release

Laravel stores public uploads on the `public` disk at `storage/app/public`, and image records are rendered as `/storage/...` URLs. In this split layout, the web server serves static paths from `public_html`; there is no Laravel route that streams ordinary uploaded images. The initial release therefore needs this mapping:

- Link source: `/home/u624668418/domains/idolranking.com/idolranking/storage/app/public`
- Link destination: `/home/u624668418/domains/idolranking.com/public_html/storage`
- Reason: make the existing `/storage/...` image URLs resolve to Laravel's public upload files.

The read-only inspection found the destination link missing. The coordinator will create it only during the approved maintenance window and only if the destination is still absent; it refuses to replace an existing file, directory, or different symlink. No symlink has been created on production during review. The preflight also found no file-content collisions among the local uploads and production destinations.

The database host configured on the production server resolves as a public-network endpoint. The workflow neither opens a port nor changes firewall rules and keeps the database password inside PHP memory, but deployment approval should be contingent on Hostinger's existing database ingress restrictions being confirmed.

The current Hostinger account was previously approved to skip a database backup. The script encodes that choice as `APPROVED-NO-BACKUP` and asks for it explicitly again. Database replacement is not transactional. If failure occurs after replacement begins, the coordinator does not retry or claim rollback; it leaves the site in maintenance mode and reports the stage and current Git commit for manual recovery. After a deployment attempt starts, private staged files are retained for inspection; remove them only after reviewing the reported state. Never invoke `database-operation.ps1 -Mode Replace` or historical patches as part of this first release.

### Resume after database import

If the initial release stops after importing the dump and leaves Laravel in maintenance mode, do not rerun the normal initial-release workflow: it would replace the database again. First inspect the reported production state and retain the exact protected staging directory. Recovery mode requires the production checkout to already equal the requested commit, a clean production working tree, maintenance mode still enabled, and a staged dump whose checksum and canonical schema validate. It compares every production table's row count with the staged dump before continuing. It does not fetch or change Git, run Composer, drop tables, or import SQL. After those checks pass it resumes additive media and Vite publication, the storage symlink check, Laravel cache refresh, protected-file checks, HTTP smoke tests, and turns maintenance mode off only after all checks pass. Any failure keeps maintenance mode enabled and retains the stage for inspection.

Use the run ID printed in the failed deployment's exact protected staging path (the 32 lowercase hexadecimal characters after `.idolranking-initial-release-`). Do not use recovery if the stage path, database verification, or maintenance state differs from the failed run.

```powershell
.\scripts\deploy\initial-release.ps1 `
  -Commit f66aa7e50ba590f66719d4b4be7c346374b75f3c `
  -BaseUrl https://idolranking.com `
  -Sha256 BA0C271DF57E377268A7FE4D9CA73FA4E2BFAD3AC4262BAC9EC819955080CACB `
  -TargetDatabase u624668418_idol `
  -ExpectedTableCount 37 `
  -ExpectedProductionTableCount 25 `
  -BackupDecision APPROVED-NO-BACKUP `
  -RecoverStageRunId 43ba9efbd7a747a9b77204879fd66eeb `
  -Approved
```

## Standard code deployment

### Laravel Scheduler and MySQL connection limit

Keep one Hostinger Cron Job running `cd /home/u624668418/domains/idolranking.com/idolranking && /opt/alt/php84/usr/bin/php artisan schedule:run` every minute. Inspect the hPanel Cron Jobs list for duplicate entries and old temporary-domain paths; the SSH shell has no `crontab` command. The six per-minute commands run in order inside one named `minute-automation` Scheduler callback using `Artisan::call()`. The callback holds a `withoutOverlapping()` lock, continues after individual command failures, and reuses the Laravel application's database connection. The command implementations retain their own ON/OFF settings, intervals, and duplicate protection. Daily retention and weekly jobs remain separate events.

The production database account has a confirmed 500-new-connections-per-hour limit. Six separate PHP subprocesses each minute could use roughly 360 connections/hour even with optional features disabled. The shared-process callback is expected to use about 60 connections/hour, plus occasional daily/weekly tasks, manual actions, deployment checks, and visitor requests. These figures are architectural estimates; verify actual usage in Hostinger after release. Do not configure persistent PDO connections to work around the limit.

The PowerShell entry point is intentionally code-only. SQL files are never discovered or applied by it.

```powershell
.\scripts\deploy\deploy.ps1 -Commit 8e1e1d7cc7a496945cd3988de36f4f17b9c8fffa -BaseUrl https://idolranking.com -DryRun
```

`-DryRun` is validation only: it checks that the exact commit object and required local deployment files exist. It does not create temporary files or logs, invoke npm, inspect SSH credentials, connect to production, upload files, or change production state.

Run an isolated local build separately before deployment:

```powershell
.\scripts\deploy\deploy.ps1 -Commit 8e1e1d7cc7a496945cd3988de36f4f17b9c8fffa -BaseUrl https://idolranking.com -Build
```

`-Build` creates a Git archive in a unique OS temporary directory and runs `npm ci` with a cache under that temporary directory, followed by `npm run build`. It never uses or changes the project's existing `node_modules`, `package.json`, or `package-lock.json`; archive, cache, logs, and installed dependencies are removed when the run finishes. It does not inspect SSH credentials or connect to production.

After reviewing the dry-run output, the production command is:

```powershell
.\scripts\deploy\deploy.ps1 -Commit 8e1e1d7cc7a496945cd3988de36f4f17b9c8fffa -BaseUrl https://idolranking.com
```

Use the full SHA of the approved release. The production command builds from a Git archive of that exact commit, rather than the current working tree. It transfers `public/build`, `public/images`, `public/favicon.ico`, `public/robots.txt`, and `public/ads.txt` to a unique mode-700 staging directory under the production home. Run `-DryRun` first, then `-Build`, review the generated manifest/assets, and only then run the production command. The remote script then:

1. Requires a clean `main` checkout and takes a non-blocking deployment lock.
2. Fetches only `origin/main`, verifies the requested commit is reachable from it, and proves the update is a fast-forward from the current production commit.
3. Enters Laravel maintenance mode, applies `git merge --ff-only`, installs Composer dependencies using PHP 8.4, and refreshes Laravel caches using PHP 8.4.
4. Copies release-owned assets without `--delete`. After syncing, it explicitly applies mode 755 to directories and 644 to regular files inside only `public_html/build` and `public_html/images/flags` using `find -P` (symlink targets are not followed), then verifies those final modes. This ensures newly copied flag SVGs remain readable despite restrictive staging permissions. `rsync --chmod` is retained only as a transfer hint; it is not trusted as the final permission check. The Vite manifest is published atomically after its files, and the production `.env` checksum is verified.
5. Opens the application only after filesystem checks pass, then verifies the homepage and both ranking pages, `/fan-garden` (302 redirect), every CSS path in the deployed manifest (HTTP 200, `Content-Type: text/css`), and all seven language flag SVGs (HTTP 200, `Content-Type: image/svg+xml`). A failed page-health check re-enters maintenance mode. An asset-only HTTP failure is reported as a failed deployment but does not take an otherwise healthy application back offline.

If a failure happens before application files change, the script attempts to clear maintenance mode. If asset publication or permission validation fails after the code/cache setup, it clears maintenance mode only while it still owns the deployment lock and only after verifying the requested clean Git commit, unchanged `.env`, and healthy homepage/ranking routes. If any guard or health check fails, the site remains in maintenance mode for manual inspection. Other failures after code changes also remain fail-closed; the script never guesses at a rollback. Private staging assets are retained outside the public root for review and are not automatically removed.

The standalone initial-release and resumed-recovery workflows are historical one-time procedures, not the routine deployment path. Use them only to recover their exact matching interrupted state; they can replace the selected database in initial-release mode. Routine updates use the code-only procedure below and never run SQL.

### Public files and uploads

The production `public_html/index.php` and `.htaccess` are never copied. `APP_PUBLIC_PATH` points Laravel at `public_html`, so Vite assets go to `public_html/build`. App-owned images and the favicon are synchronized additively; robots.txt and ads.txt are published as reviewed public files. No `--delete` option is used.

`robots.txt` and `ads.txt` are required release-owned public files and are published from the reviewed commit. A pre-existing `ads.txt` symlink is accepted only when it points to the application's own `public/ads.txt`; other symlink targets stop the release. `public_html/storage`, storage links, uploads, private moderator evidence, server-specific configuration, and all other public-root files are untouched. User-upload synchronization is deliberately not part of an ordinary code deployment.

## Explicit SQL patch mode

Run `database-operation.ps1` separately. It accepts one conventionally named file under `sql/patches`, requires the exact SHA-256, the target database and user, `-Approved`, and an exact typed confirmation. The remote helper shares the code-deployment lock, enters maintenance mode, verifies the checksum, checks `schema_patch_history`, runs only that file, records the patch only after successful import, refreshes Laravel caches, then smoke-tests the site. By default, the server-side MariaDB client prompts for the password interactively; it is never an argument or stored in a file. The direct mode accepts only local/private database hosts and does not open a public database port.

When the production database endpoint is reachable only from the local workstation, add `-UseSshTunnel -DatabaseHost 127.0.0.1`. This mode reads only the host, port, database name, and username from the bootstrapped production Laravel configuration over the existing pinned SSH connection, requires those database identifiers to match the approved arguments, then opens an SSH local forward bound exclusively to `127.0.0.1`. It requires the local MySQL client on `PATH` and prompts for the database password locally. The password is briefly stored in a per-user ACL-protected temporary MySQL option file (never in command arguments or repository files), which is deleted in `finally`. The existing remote helper remains responsible for the deployment lock, remote checksum validation, maintenance mode, failure handling, cache refresh, and smoke tests; it holds that lock while the local MySQL client performs the ledger preflight, imports the one staged patch, and records its filename. The tunnel process is stopped on success or failure. Public database hosts are not accepted as script parameters and no firewall or database listener is changed.

### Production database backup

The approved local backup location is `D:\backup\idolranking`; its ACL must allow only the current Windows user and local Administrators. Use the existing pinned SSH identity and a local tunnel bound to `127.0.0.1`, then run the installed MySQL 8.4 `mysqldump` with `--single-transaction --quick --routines --triggers --events --hex-blob --column-statistics=0 --no-tablespaces`. A timestamped SQL dump and sidecar manifest belong only in that restricted directory. The manifest records the database identifier, timestamp, size, and SHA-256, never credentials. For the approved deployment flow, the SQL file itself is not separately encrypted; do not move it outside the restricted directory or repository-external backup storage. Verify the checksum and test restore in a uniquely named isolated temporary MySQL instance, compare table and representative row counts, then stop and remove only that temporary instance. Production restore is a separate, explicitly approved operation using the existing `database-operation.ps1 -Mode Replace` safeguards; do not use it as a patch rollback shortcut.

Example (replace the placeholders with the reviewed patch, checksum, and actual database name/user):

```powershell
.\scripts\deploy\database-operation.ps1 `
  -Mode Patch `
  -SqlFile .\sql\patches\YYYYMMDD_001_reviewed_patch.sql `
  -Sha256 <64-CHAR-SHA256> `
  -TargetDatabase <DATABASE_NAME> `
  -DatabaseUser <DATABASE_USER> `
  -BaseUrl https://idolranking.com `
  -Approved `
  -DatabaseConfirmation 'APPLY PATCH YYYYMMDD_001_reviewed_patch.sql TO <DATABASE_NAME> WITH <UPPERCASE_SHA256>'
```

MariaDB DDL can commit implicitly. A failed patch is not retried or marked applied; inspect and reconcile the database before another attempt.

## Explicit full-database replacement mode

This is a separate destructive tool and is never called by `deploy.ps1`. Supply a single-database SQL dump outside the repository, its expected SHA-256, exact target database, expected base-table count, and a backup reference. Use `APPROVED-NO-BACKUP` only when skipping a backup has been explicitly approved for that replacement. The script rejects dumps with `CREATE DATABASE`, `DROP DATABASE`, or `USE` statements, uploads to a private staging directory, verifies the checksum remotely, then requires an exact local confirmation and a second remote confirmation before dropping and recreating the named database. MariaDB asks for the password interactively. It checks the imported table count and removes only its verified staging dump after success; a failed import leaves the protected dump for recovery. The replacement has a local preflight that parses the provided plain SQL dump; validate unusual binary payloads or client-specific dump formats separately before use.

```powershell
.\scripts\deploy\database-operation.ps1 `
  -Mode Replace `
  -SqlFile C:\secure-backups\idolranking-mariadb.sql `
  -Sha256 <64-CHAR-SHA256> `
  -TargetDatabase <DATABASE_NAME> `
  -DatabaseUser <DATABASE_ADMIN_USER> `
  -BaseUrl https://idolranking.com `
  -ExpectedTableCount 37 `
  -BackupReference <VERIFIED_BACKUP_REFERENCE_OR_APPROVED-NO-BACKUP> `
  -ConfirmSha256 <SAME-64-CHAR-SHA256> `
  -Approved `
  -DatabaseConfirmation 'REPLACE DATABASE <DATABASE_NAME> FROM DUMP <UPPERCASE_SHA256> TABLES 37 BACKUP <BACKUP_REFERENCE>'
```

Database replacement is not transactional. The database can be left empty or partially imported if an operation fails. Confirm Hostinger grants permit dropping and creating the exact database and have a verified recovery plan before use. The helper holds the shared deployment lock, enters maintenance mode before the database changes, refreshes Laravel caches, and performs the same smoke tests. It does not change Git code or public assets. If a schema change or smoke test fails after the database changes, it leaves the application in maintenance mode for manual recovery.

## Current release note

Historical incident note: an initial-release recovery run once resumed after a successful database import at commit `f66aa7e50ba590f66719d4b4be7c346374b75f3c`. This is not a current production-state claim or an instruction to run recovery. Recheck production state and only follow the recovery section if the exact stage and interrupted state still exist.

The reconciled local database and release dump now match the canonical `sql/deploy/mariadb11_schema.sql`: 37 tables, 58 foreign keys, `schema_patch_history` present, and `fan_post_monthly_views` absent. The MariaDB 11.8-compatible copy was generated separately from the preserved MySQL 8.4 original; only the verified `utf8mb4_0900_ai_ci` collation was changed to `utf8mb4_unicode_ci`. Current compatible-copy SHA-256: `BA0C271DF57E377268A7FE4D9CA73FA4E2BFAD3AC4262BAC9EC819955080CACB`. The dump files are sensitive, machine-local temporary artifacts outside Git; confirm availability and checksum before any future use.
