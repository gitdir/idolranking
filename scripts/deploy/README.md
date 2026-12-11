# IdolRanking deployment scripts

## Access-log client IP

The optional `TRUSTED_PROXY_IPS` setting accepts only verified ingress IPs/CIDRs. Leave it blank when Apache passes the visitor address as `REMOTE_ADDR`. Visitor logging uses the resolved IP for access records and restriction links. Country lookup and display are disabled. Existing access-log country values remain stored.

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

## 보상형 웹 광고 보류 및 재개

2026-11-30 기준 보상형 웹 광고의 운영 관리자 테스트를 중지했다. 운영 코드 `df547d1`과 광고 단위 `/23378428901/idolranking_rewarded`를 유지하고, 운영 `.env`의 `GAM_REWARDED_PRODUCTION_TEST=false`만 변경한 뒤 기존 PHP 8.4로 설정 캐시를 갱신했다. `HeartRewardManager`의 `watch_ads` 지급 차단, 관리자 보상 설정, DB는 그대로다. 홈·CORTIS 상세의 가로형 슬롯 `7068967960`과 팬포스트 상세의 사각형 슬롯 `9860451136`은 전후 운영 HTML에서 각각 슬롯과 로더가 한 번씩 출력됐다. 배너의 실제 광고 충전은 이 확인 범위에 포함되지 않았다.

### 이어받을 구현과 확인 결과

- `GetHeartsController`, `resources/views/get-hearts.blade.php`, `resources/js/rewarded-ad-preview.js`가 기존 카드와 모달을 사용한다. 동의 후에만 GPT를 로드하고 `OutOfPageFormat.REWARDED` 슬롯을 요청한다. 미지원, 미충전, 네트워크 오류, 중도 닫기, 중복 클릭을 처리한다. 운영 테스트는 플래그가 켜진 경우 실제 레벨 10 관리자에게만 표시되며, 더미 활동 중에도 실제 관리자 권한을 사용한다.
- 기존 로컬 Chrome 확인에서 공식 샘플 `/22639388115/rewarded_web_example`이 실제 송출됐다. 동의 전 광고 요청은 없었고, GPT 및 광고 요청은 HTTP 200이었다. `rewardedSlotReady`, `rewardedSlotGranted`, `rewardedSlotVideoCompleted`, `rewardedSlotClosed`가 발생했고 잔액과 보상 이력은 유지됐다. `GetHeartsTest` 25개와 Vite 빌드도 통과했다.
- 운영 광고 단위의 브라우저 테스트에서는 `slotRenderEnded`가 `isEmpty: true`를 반환했다. 이는 해당 요청에 광고가 채워지지 않았다는 결과다. Ad Exchange 자격, 해당 단위의 타기팅과 적격 수요는 미확인이다.
- 다른 PC에서 로컬 동작을 확인할 때는 `.env.example`을 참고해 로컬 `.env`에 `GAM_REWARDED_PREVIEW=true`를 설정하고 `php artisan config:clear`를 실행한다. 로컬 관리자 보상 설정에서 `watch_ads`가 활성화된 상태의 일반 회원으로 Get Hearts를 연다. 실제 샘플 검증은 이미 완료했으며 재개 시 소스 변경이 있거나 로컬 환경을 점검할 때 다시 실행한다.

### 재개 순서

1. Ad Manager에서 해당 광고 단위의 웹 보상형 인벤토리, Ad Exchange 자격 및 주문 항목 타기팅·적격 수요를 확인한다. 비인스트림 동영상 광고 차단 여부도 확인한다. 적격 수요가 확인되면 운영 `GAM_REWARDED_AD_UNIT` 값을 유지하고 운영 송출을 확인할 때만 `GAM_REWARDED_PRODUCTION_TEST=true`로 켠다. 운영 Laravel 디렉터리에서 `/opt/alt/php84/usr/bin/php artisan config:cache`를 실행한다. 관리자 브라우저 Console에서 `[Rewarded ad test]`를 필터링해 요청, 충전, 준비, 완료, 닫기를 확인한 뒤 테스트 플래그를 끈다.
2. Google이 문서화한 웹 SSV의 HTTPS GET 콜백에서 발신자 인증 방식, 고유 거래 ID, 재시도·타임스탬프 규칙, 서버 발급 참여 ID를 인증된 콜백으로 돌려받는 방법을 확인한다. 공개 도움말에서 이 세부 규격은 확인되지 않았다. 현재 콜백 엔드포인트는 없다. 모바일 규격이나 브라우저 완료 이벤트를 지급 근거로 사용하지 않는다.
3. 규격이 확인되면 참여 ID를 로그인 회원·세션과 광고 단위에 연결하고, 검증된 거래로만 기존 Heart 거래를 실행한다. `watch_ads` 활성 상태·보상액·KST 일일 한도와 한도 `0`의 무제한 동작을 기존 설정에서 읽는다. 회원 행 잠금과 고유 `operation_key`로 동시 지급 및 중복 콜백을 차단한다. 서버에서 지급을 확정한 뒤 화면의 잔액과 참여 횟수를 갱신한다. 변조·재전송·동시 요청·KST 자정 경계를 테스트한 후에만 지급을 활성화한다.

공식 자료는 [Ad Manager 웹 보상형 광고 및 SSV 안내](https://support.google.com/admanager/answer/9116812)와 [GPT 보상형 광고 예제](https://developers.google.com/publisher-tag/samples/display-rewarded-ad)를 참조한다.

## Standard code deployment

### Laravel Scheduler and MySQL connection limit

Keep one Hostinger Cron Job running `cd /home/u624668418/domains/idolranking.com/idolranking && /opt/alt/php84/usr/bin/php artisan schedule:run` every minute. Inspect the hPanel Cron Jobs list for duplicate entries and old temporary-domain paths; the SSH shell has no `crontab` command. The seven per-minute commands run in order inside one named `minute-automation` Scheduler callback using `Artisan::call()`. The callback holds a `withoutOverlapping()` lock, continues after individual command failures, and reuses the Laravel application's database connection. The command implementations retain their own ON/OFF settings, intervals, and duplicate protection. Daily retention and weekly jobs remain separate events.

The production database account has a confirmed 500-new-connections-per-hour limit. Seven separate PHP subprocesses each minute could use roughly 420 connections/hour even with optional features disabled. The shared-process callback is expected to use about 60 connections/hour, plus occasional daily/weekly tasks, manual actions, deployment checks, and visitor requests. These figures are architectural estimates; verify actual usage in Hostinger after release. Do not configure persistent PDO connections to work around the limit.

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

Use the full SHA of the approved release. The production command builds from a Git archive of that exact commit, rather than the current working tree. It transfers `public/build`, `public/images`, `public/favicon.ico`, `public/robots.txt`, `public/ads.txt`, and `public/llms.txt` to a unique mode-700 staging directory under the production home. Run `-DryRun` first, then `-Build`, review the generated manifest/assets, and only then run the production command. The remote script then:

1. Requires a clean `main` checkout and takes a non-blocking deployment lock.
2. Fetches only `origin/main`, verifies the requested commit is reachable from it, and proves the update is a fast-forward from the current production commit.
3. Enters Laravel maintenance mode, applies `git merge --ff-only`, installs Composer dependencies using PHP 8.4, and refreshes Laravel caches using PHP 8.4.
4. Copies release-owned assets without `--delete`. After syncing, it explicitly applies mode 755 to directories and 644 to regular files inside only `public_html/build` and `public_html/images/flags` using `find -P` (symlink targets are not followed), then verifies those final modes. This ensures newly copied flag SVGs remain readable despite restrictive staging permissions. `rsync --chmod` is retained only as a transfer hint; it is not trusted as the final permission check. The Vite manifest is published atomically after its files, and the production `.env` checksum is verified.
5. Opens the application only after filesystem checks pass, then verifies the homepage, both ranking pages, the directly accessible `/fan-garden` preview, every CSS path in the deployed manifest (HTTP 200, `Content-Type: text/css`), and all ten language flag SVGs (HTTP 200, `Content-Type: image/svg+xml`). A failed page-health check re-enters maintenance mode. An asset-only HTTP failure is reported as a failed deployment but does not take an otherwise healthy application back offline.

If a failure happens before application files change, the script attempts to clear maintenance mode. If asset publication or permission validation fails after the code/cache setup, it clears maintenance mode only while it still owns the deployment lock and only after verifying the requested clean Git commit, unchanged `.env`, and healthy homepage/ranking routes. If any guard or health check fails, the site remains in maintenance mode for manual inspection. Other failures after code changes also remain fail-closed; the script never guesses at a rollback. The driver removes the current run's private staging directory after the remote coordinator exits, on success or failure. Cleanup requires the exact generated path, expected owner and mode, no symlinks or unexpected top-level files, and an available deployment lock. A failed safety check leaves that stage for manual inspection. The local archive, npm cache and build are removed after the transcript closes using a Windows long-path-aware API; a cleanup failure reports its actual error and path.

The standalone initial-release and resumed-recovery workflows are historical one-time procedures, not the routine deployment path. Use them only to recover their exact matching interrupted state; they can replace the selected database in initial-release mode. Routine updates use the code-only procedure below and never run SQL.

## 다국어 공개 URL 및 SEO

`PREFIXED_PUBLIC_URLS`의 기본값은 `false`다. 활성화 범위는 홈, `/ranking/idol`, `/ranking/group`, `/idol/{slug}`, `/group/{slug}`의 GET/HEAD다. 한국어는 비접두사 정규 경로를 사용한다. 나머지 접두사는 `en`, `ja`, `es`, `id`, `pt-br`, `zh-cn`, `zh-tw`, `th`, `vi`이며 내부 로케일의 `pt-BR`, `zh-CN`, `zh-TW` 표기는 유지한다. 접두사 라우트 이름은 `localized.{prefix}.{기존 이름}`이다. 활성화 시 기본 화면 라우트 27개와 상세 라우트 패턴 18개가 등록된다. 랭킹 성별·월 필터와 홈 정렬 링크는 같은 언어를 유지한다. 홈 더보기 JSON은 현재 홈 경로의 기존 요청 규격으로 응답하고, 전체 팬포스트 목록은 기존 주소를 사용한다.

활성화된 화면의 표시 언어는 URL로 정한다. 정상적인 공개 HTML 페이지 방문은 URL 언어를 세션에도 저장해 접두사 없는 기능 화면에 이어 준다. 백그라운드 요청, 리디렉션, 404는 선호를 변경하지 않는다. `POST /language`는 선호를 저장하고 대상 화면에서는 지원 쿼리(홈의 `sort`, `ref`, 랭킹의 `gender`, `month`, 상세의 `sort`, `page`)와 함께 해당 화면으로 이동한다. 홈 더보기의 일회성 요청 문맥은 언어 전환에 붙이지 않는다. 상세에서는 기존 불변 슬러그와 팬포스트 탐색 문맥을 유지하고 정렬과 페이지 쿼리는 canonical 및 대체 링크에 포함하지 않는다. 기존 숫자 아이돌 URL은 공개된 대상의 기존 비접두사 정규 URL로 301 리디렉션한다. 범위 밖 공개 화면과 관리자·OAuth·로그인·API·자산의 주소는 그대로 사용한다. 번역 API의 명시적 지원 대상 언어는 세션 선호와 독립적으로 유효하며, 이 호환 동작은 플래그를 꺼도 유지된다.

플래그를 활성화하면 홈과 두 랭킹에 절대 자기 canonical과 열 가지 언어의 상호 `hreflang`을 제공한다. `x-default`는 대응하는 비접두사 한국어 URL이다. 지역 표기는 HTML과 `hreflang`에서 `pt-BR`, `zh-CN`, `zh-TW`를 사용한다. 랭킹에 남는 성별·과거 월 쿼리는 모든 대체 URL에 일관되게 적용한다. 사이트맵에는 쿼리가 없는 기본 접두사 주소 27개와 색인 자격을 갖춘 상세 번역본이 추가되며 기존 항목과 `robots.txt`는 유지한다.

상세의 기존 영어 색인 자격은 유지하며 영어 정규 URL은 `/en`으로 이동한다. 비영어 상세는 해당 언어의 저장된 소개가 있고, 문장 부호와 공백을 제외한 글자가 8자 이상이며, 이름이나 영어 대체 본문의 반복 및 일반 자리표시자에 해당하지 않을 때만 사이트맵과 상호 `hreflang`에 포함한다. 공식 이름을 공유하거나 번역 이름이 없어도 실제 번역 소개가 있으면 포함할 수 있다. 소개가 부족한 언어도 접근과 투표가 가능하며, 자기 canonical과 `noindex, follow`를 제공하고 대체 링크와 JSON-LD를 출력하지 않는다. 비공개·비활성 대상은 대상에서 제외한다. 한국어 상세가 자격을 갖추지 못하면 대체 링크에 한국어와 `x-default`를 넣지 않는다. 이 기준은 저장된 데이터와 문자열을 검사하므로 번역의 언어·정확성을 자동으로 판별하지 않는다. 번역을 생성하거나 기존 내용을 수정하지 않는다.

배포 후 비접두사 홈·랭킹은 한국어, `/en` 홈·랭킹은 영어로 응답하는지 확인한다. 활성화 후 검색 엔진에 사이트맵을 다시 제출하기 전에 열 가지 언어 × 세 화면의 30개 주소를 쿠키 없는 GET으로 확인한다. 모두 HTTPS에서 HTTP 200이어야 하며, canonical과 `og:url`은 동일한 절대 URL이어야 한다. 각 응답의 HTML `lang`, 제목, 설명, H1, 본문의 번역 문구와 JSON-LD 페이지 URL을 확인한다. 대체 링크는 자기 참조를 포함해 열 가지 언어와 `x-default`가 한 번씩 있어야 하며, 각 대응 페이지도 같은 링크를 반환해야 한다. `/sitemap.xml`에서 27개 접두사 기본 URL이 한 번씩 나오는지 확인하고 랭킹 필터 쿼리나 범위 밖 경로가 새로 추가되지 않았는지 확인한다. 사이트맵과 대체 링크에 `/ko`가 없는지, non-www HTTPS, 검색과 팬 가든의 기존 `noindex`도 확인한다.

인증이 없는 HTML에도 세션 및 CSRF 데이터가 있을 수 있으므로 현재 공개 HTML을 공유 캐시 대상으로 전환하지 않는다. 언어가 다른 탭에서 OAuth 복귀, 초대 링크, 번역 오류·제한 응답도 운영과 같은 조건에서 검증한다.

배포 전에 운영 플래그 값을 확인한다. 이미 `true`이면 배포 즉시 한국어 기본 경로와 영어 접두사 경로가 적용된다. 실제 공개 개인·그룹의 번역본과 번역 부족본을 각각 골라 표시 언어·H1·메타데이터·사이트맵·상호 대체 링크·`noindex`를 확인한다. 비활성 상세와 타입이 다른 접두사 경로의 404, 숫자 주소 301, 정렬·페이지·팬포스트 문맥과 기존 투표 주소도 확인한다.

설정을 변경할 때는 같은 체크아웃에서 Laravel 설정 캐시와 라우트 캐시를 함께 다시 생성하고 일치 여부를 확인한다. 긴급 전체 롤백은 값을 `false`로 되돌린 뒤 두 캐시를 다시 생성하고 비접두사 홈·랭킹·상세가 기존 세션 언어 동작으로 복귀하는지 확인한다. 접두사 라우트, 탐색 링크, `hreflang`, 사이트맵 항목이 모두 사라졌는지 확인하고 CDN에서 영향받은 HTML과 사이트맵 캐시를 갱신한다. 기본 언어 변경만 되돌릴 때는 이전 URL 매핑을 복원하는 새 커밋을 정방향 배포한다. 캐시에 남은 `/ko → 비접두사` 301과 역방향 강제 리디렉션이 충돌하지 않도록 CDN의 관련 301·HTML·사이트맵을 정리하고, 비접두사 URL에서 `/ko`로 강제 이동시키지 않는다. DB 패치나 데이터 복원은 필요하지 않다.

### 한국어 기본 URL 전환 점검

태국어·베트남어 공개 전에는 각 언어의 개인정보 처리방침·이용약관을 현지 검토자가 확인한다. 소스 번역에는 운영자 확인이 필요한 항목이 남아 있으므로 실제 운영자 정보와 승인된 문서를 확인한 뒤 공개한다.

기존 `/ko`와 지원되는 하위 GET/HEAD 주소는 쿼리를 보존해 대응 한국어 주소로 301 이동한다. 허용되지 않는 경로와 비공개·비활성 상세는 404다. 운영 Apache/CDN에서 `/en`을 루트로 보내는 별도 규칙이 있는지 확인하고 제거한다. `/ko/`의 끝 슬래시가 별도 301을 만들지 않도록 운영 전용 `public_html/.htaccess`의 끝 슬래시 규칙에도 저장소 `public/.htaccess`의 한국어 별칭 예외를 반영한다. 기존 배포 스크립트는 운영 전용 파일을 덮어쓰지 않는다. `/ko`, `/ko/`, 랭킹, 개인·그룹 상세를 쿼리와 함께 요청해 301 한 번으로 정규 주소에 도달하는지 확인한다.

비접두사 기존 영어 URL은 한국어를 제공하므로 영어 검색 신호는 `/en`의 자기 canonical, 상호 대체 링크, 사이트맵을 통해 재수집된다. 기존 영어 URL에서 `/en`으로 강제 이동시키면 한국어 정규 URL을 사용할 수 없으므로 리디렉션하지 않는다. 운영 검증 뒤 검색 엔진에 사이트맵을 다시 제출하고 영어 URL 재색인과 한국어 주소 통합을 모니터링한다.

## 팬 가든 성장단계 설정 배포

`20261202_003_manage_fan_garden_growth_settings.sql`은 기존 `site_settings`에 기본 설정 7건만 추가한다. 운영 DB의 새 일관 백업을 `D:\backup\idolranking`에 접근 제한해 저장하고 크기·SHA-256 매니페스트를 검증한다. 동일한 MariaDB 11.8.9의 격리 복원 후 다음 명령으로 패치와 기존 회원·투표·꽃·배치 건수 보존을 시험한다. 성공한 백업과 `.rehearsal.json`을 사용해 정확한 커밋을 연속 배포한다. 실패 시 유지보수 모드와 패치 이력을 확인하고 백업을 보존한다.

```powershell
.\scripts\deploy\rehearse-growth-settings.ps1 -Backup <덤프-경로> -MariaDbBin <MariaDB-11.8.9-bin> -ExpectedTables 70 -AppRoot D:\www\idolranking
.\scripts\deploy\deploy.ps1 -Commit <푸시한-전체-SHA> -BaseUrl https://idolranking.com -BeforeCodePatch 20261202_003_manage_fan_garden_growth_settings.sql -SchemaVerifier verify-fan-garden-growth-settings.php -VerifiedBackup <덤프-경로>
```

일반 상품 관리는 이 배포에 포함하지 않는다. 성장 설정 패치 외의 운영 SQL은 실행하지 않는다.

## Fan Garden flower image uploads

Enable PHP 8.4 Imagick in the Apache or hosting web PHP runtime and in the CLI used to run tests. ImageMagick needs PNG and GIF decoding and a libwebp build that decodes animated WebP and writes lossless WebP frames. The app assembles those frames itself to preserve exact GIF frame boundaries, delays, and repeat counts. No ImageMagick executable or shell access is needed at runtime. For Windows, use the official Imagick build matching the installed PHP version, architecture and thread-safety mode, and load its bundled ImageMagick DLLs before restarting Apache. For Hostinger, enable Imagick on the site's selected PHP version through the hosting controls or administrator.

Use the target CLI to check `php --ri imagick`. Confirm the web handler separately by uploading a transparent PNG, a multi-frame GIF and an animated WebP in the flower admin. Verify that the preview updates, both animations play, and the WebP URLs return `Content-Type: image/webp`. Configure PHP's `upload_max_filesize` for the 8 MiB application limit and `post_max_size` above it for multipart overhead. Check that the PHP upload temp directory and the app's public storage disk are writable. Back up both the DB and public Fan Garden storage before deploying or restoring media.

When an upload fails, check the site's PHP Imagick configuration, supported formats, upload limits, temp and public storage permissions, and application logs. Existing files and DB references remain available on conversion failure. After a committed replacement the previous unreferenced UUID file can be gone. Recover a previous image from the matching media backup, then reconcile its DB path and verify its public response. The basic deployment script preserves the public storage disk. Rollback of the upload code does not restore removed files. Use the same revision of the DB and media backups when restoring both.

### Public files and uploads

For Fan Garden patch 009, publish the verified lossless WebP replacements alongside the old files before applying SQL. Use protected media staging for the public-disk flowers, and staged release files for the seed button and pot under public_html/images/fan-garden/. Verify HTTP 200 with image/webp before switching database paths, then deploy the WebP-only renderer. Check for any environment-specific legacy uploads before switching.

The production `public_html/index.php` and `.htaccess` are never copied. `APP_PUBLIC_PATH` points Laravel at `public_html`, so Vite assets go to `public_html/build`. App-owned images and the favicon are synchronized additively. The fixed Fan Garden UI tree is published under `public_html/assets/fan-garden/`. Flower files belong to the public storage disk and are prepared with the protected media workflow. Before applying patch `008`, verify the shared seed and migrated catalog images through `/storage/fan-garden/flowers/`. Keep these files in the media backup. No `--delete` option is used.

`robots.txt`, `ads.txt`, and `llms.txt` are required release-owned public files and are published from the reviewed commit. The deployment checks that `/llms.txt` returns HTTP 200 with `text/plain`. A pre-existing symlink for one of these files is accepted only when it points to the corresponding file in the application's `public/` directory. `public_html/storage`, storage links, uploads, private moderator evidence, server-specific configuration, and all other public-root files are untouched. User-upload synchronization is deliberately not part of an ordinary code deployment.

For the first flower-catalog release, prepare the shared seed and four legacy catalog images through protected media staging and verify their public storage URLs. With the pre-growth application still running, apply pending `006`, `007`, and `008` in order under the deployment lock. Keep maintenance active throughout that SQL sequence because `007` writes an intermediate seed path. The previous application can run against the final additive schema while the new exact commit is deployed. Keep the original image files, all patch ledger entries, and the protected DB/media backups for recovery.

Keep `public/llms.txt` in English and link only to current public features at their canonical URLs. Homepage meta descriptions have dedicated translations in `lang/*/seo.php`. The English homepage still prefers the admin social description, then the admin site description, then the English homepage fallback. Localized meta descriptions are independent of the existing Open Graph and JSON-LD descriptions.

## Coordinated schema and code deployment

For Fan Missions, pass the four `20261205_001` through `20261205_004` SQL filenames in ledger order as an array to `-PatchName` during isolated rehearsal and to `-BeforeCodePatch` during deployment. Use `verify-fan-missions.php` and the same verified production backup for both steps. The coordinator keeps maintenance active while applying all four patches, deploying the exact code SHA, and verifying the preserved attendance, balances, Heart history, and votes before reopening. If a patch fails, inspect the actual schema and ledger under the existing deployment lock before attempting a forward repair.

For the Fan Garden sales limit release, capture and verify the native dump in the restricted backup directory, then use the existing rehearsal runner with the sales limit patch and verifier. The verifier compares product, inventory, and transaction row hashes and checks the purchase ledger counts before and after deployment. Use the current production base table count and the matching MariaDB version.

```powershell
.\scripts\deploy\rehearse-growth-settings.ps1 -Backup <dump> -MariaDbBin <11.8.9-bin> -ExpectedTables <production-count> -AppRoot <local-checkout> `
  -PatchName 20261202_006_add_fan_garden_sales_limit.sql -VerifierName verify-fan-garden-sales-limit.php
.\scripts\deploy\deploy.ps1 -Commit <full-pushed-SHA> -BaseUrl https://idolranking.com `
  -BeforeCodePatch 20261202_006_add_fan_garden_sales_limit.sql `
  -SchemaVerifier verify-fan-garden-sales-limit.php -VerifiedBackup <dump>
```

For the seed product release, the existing coordinator also accepts one `-BeforeCodePatch` without an after-code patch. Back up the current production database into the restricted backup directory and restore it with the same MariaDB 11.8.9 version before touching production. Run `rehearse-seed-release.ps1 -Backup <dump> -MariaDbBin <11.8.9-bin> -ExpectedTables <production-count> -AppRoot <local-checkout>`; it verifies existing records and the seed backfill on an isolated loopback server and writes the checksum sidecar. The release command is:

```powershell
.\scripts\deploy\deploy.ps1 -Commit <full-pushed-SHA> -BaseUrl https://idolranking.com `
  -BeforeCodePatch 20261202_002_manage_fan_garden_seeds.sql `
  -SchemaVerifier verify-fan-garden-seeds.php -VerifiedBackup <dump>
```

The coordinator holds the existing lock and maintenance mode from preflight through the seed patch, exact code SHA, assets, caches, and verifier. It records the patch only after successful SQL execution. On failure, keep maintenance active, inspect the actual schema and ledger, and use a forward repair or the preserved backup and prior commit for a separately reviewed recovery. The default seed image must already be available under public storage.

Use one coordinated deployment when a forward patch, new code, and a second forward patch have to run in that order. Confirm the Hostinger Cron still runs one `schedule:run` per minute and that no separate worker or scheduled command accesses this checkout. The release keeps the existing deployment flock for the entire operation. Laravel file maintenance suppresses new scheduled events, and the preflight verifies the synchronous queue and waits for existing scheduler/worker processes to drain. The public site reopens only after both ledger entries, asset publication, cache refresh, the release verifier, and the preserved entry-point checks pass.

Use the existing backup directory and verify the dump's byte count and SHA-256. In the same verified SSH checkout, `release-database.php backup` streams the native MariaDB dump on stdout using the configured connection. Capture the stream byte-for-byte in the ACL-restricted backup directory and create the same-name `.json` sidecar with `size` and `sha256`. The connection password stays in the native client's environment for its lifetime. Continue to use the existing tunnel procedure when the hosting database client cannot reach the configured endpoint.

For Fan Garden 004/005, run `rehearse-fan-garden.ps1 -Backup <dump> -MariaDbBin <MariaDB-11.8.9-bin> -ExpectedTables <production-count>` from the release source. It starts a temporary loopback-only server in the restricted backup directory, restores the dump, checks the table count, and exercises both patch transitions with representative garden records. It writes a rehearsal sidecar with the backup and patch checksums.

```powershell
.\scripts\deploy\deploy.ps1 -Commit <full-pushed-SHA> -BaseUrl https://idolranking.com `
  -BeforeCodePatch 20261201_004_unify_fan_garden_item_master.sql `
  -AfterCodePatch 20261201_005_separate_fan_garden_pots.sql `
  -SchemaVerifier verify-fan-garden-release.php -VerifiedBackup <dump>
```

For per-item Welcome Item grants and placement, rehearse both patches on the verified production backup with the matching MariaDB version, then deploy the exact pushed commit:

For the 2026-12-10 Fan Garden capacity and one-time Welcome Item placement release, verify the current production MariaDB version and base table count rather than relying on older observations. Rehearse the verified native backup with `rehearse-growth-settings.ps1`, passing both `20261210_001_add_fan_garden_capacity_settings.sql` and `20261210_002_add_fan_garden_welcome_auto_placements.sql` in `-PatchName`, `-ExpectedAddedTables 1`, the actual `-ExpectedVersion`, and `-VerifierName verify-fan-garden-capacity-and-welcome-placement.php`. Deploy the exact pushed SHA with both filenames in `-BeforeCodePatch`, the same verifier in `-SchemaVerifier`, and that rehearsal's `-VerifiedBackup`. Both patches must complete under the coordinated lock before the new code runs. The patches add settings and an empty marker table; they do not backfill or alter existing gardens.

For the Fan Garden resize release, back up the current production database and verify its version and table count. Rehearse `20261210_003_add_fan_garden_placement_scale.sql` with `rehearse-growth-settings.ps1`, the matching MariaDB binaries, `-ExpectedAddedTables 0`, and `-VerifierName verify-fan-garden-placement-scale.php`. Deploy the exact pushed SHA with the patch in `-BeforeCodePatch`, the verifier in `-SchemaVerifier`, and the rehearsed dump in `-VerifiedBackup`. The column defaults to 1.000, preserving existing placements. Apply the patch before the resize code under the coordinated maintenance lock.

```powershell
.\scripts\deploy\rehearse-growth-settings.ps1 -Backup <dump> -MariaDbBin <11.8.9-bin> -ExpectedTables <production-count> -AppRoot <local-checkout> `
  -PatchName 20261210_001_add_fan_garden_capacity_settings.sql,20261210_002_add_fan_garden_welcome_auto_placements.sql `
  -ExpectedAddedTables 1 -ExpectedVersion <production-version> -VerifierName verify-fan-garden-capacity-and-welcome-placement.php
.\scripts\deploy\deploy.ps1 -Commit <full-pushed-SHA> -BaseUrl https://idolranking.com `
  -BeforeCodePatch 20261210_001_add_fan_garden_capacity_settings.sql,20261210_002_add_fan_garden_welcome_auto_placements.sql `
  -SchemaVerifier verify-fan-garden-capacity-and-welcome-placement.php -VerifiedBackup <dump>
```

Both columns are additive and the legacy settings remain available to the prior application. If a patch fails, leave maintenance active and verify the existing columns and ledger records before repairing the release. To run the prior code, retain applied columns and ledger entries, restore compatible code and assets, and verify them before reopening.

Review the recovery path before starting. Keep the previous deployed SHA, the verified dump, and the private stage containing the prior Vite manifest. If a failure follows any attempted patch, keep maintenance enabled, inspect the actual schema and ledger, and reconcile any partial DDL before retrying. If code must return to the prior behavior after only 004, retain the additive catalog schema and the ledger entry. If 005 succeeded, restore compatibility before running the prior code, using a reviewed, separately recorded forward repair that adds the original nullable `pot_inventory_idx`, its `uq_fg_flower_pot` unique key, and `fk_fg_flowers_5` referencing `fan_garden_inventory(idx)`. The Fan Garden preflight requires zero old links, so the restored column starts with the expected NULLs. Keep 004's catalog references and any newer rows, and retain both patch history entries. Restore the prior code and release assets through a forward Git revert or continue with a forward fix. Verify the resulting schema and code together, refresh Laravel caches, then reopen. A full production restore requires separate approval.

The forward repair for a fully applied 005 is:

```sql
ALTER TABLE fan_garden_flowers
    ADD COLUMN pot_inventory_idx BIGINT UNSIGNED NULL AFTER growth_stage,
    ADD UNIQUE KEY uq_fg_flower_pot (pot_inventory_idx),
    ADD CONSTRAINT fk_fg_flowers_5 FOREIGN KEY (pot_inventory_idx) REFERENCES fan_garden_inventory (idx);
```

While still in maintenance, a recovery operator holds the same `~/.idolranking-deploy/deploy.lock` and drains the scheduler before taking either recovery path. For this release a rollback restores the saved Vite manifest and the four modified Fan Garden SVGs from the previous production SHA, then verifies their paths and permissions. The old hashed Vite files remain available because asset publication is additive. Apply the verified forward Git revert with fast-forward semantics, then refresh config, route and view caches. Bring the app up only after checking that the selected code can read the restored schema. Keep the backup and private stage available for review.

## Explicit SQL patch mode

For isolated MariaDB rehearsal, query the live production `SELECT VERSION()` and base-table count through the existing pinned SSH connection immediately before backup. Pass the numeric version as `-ExpectedVersion` to `rehearse-growth-settings.ps1`. Its resolver checks `-MariaDbBin` if supplied, then `IDOLRANKING_TOOLS_DIR\<version>` (default: `tools\mariadb` on the checkout drive). It validates `mariadbd.exe --version` and the install, client, and admin executables; if missing it downloads that exact Windows ZIP from the official MariaDB archive. On this workstation the reusable 12.3.4 binaries are in `D:\tools\mariadb\12.3.4`. The earlier copy lived under `%TEMP%\idolranking-mariadb-12.3.4`, so a manually passed path disappeared when temporary files were cleared. Only uniquely named `restore-*` data directories are removed after successful rehearsal; persistent binaries are retained. A new PC may set `IDOLRANKING_TOOLS_DIR` to a durable writable tools directory. This does not change the local MySQL installation.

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
# Fan Garden Welcome Item backfill

웰컴 아이템은 기존 `fan_garden_items`, `fan_garden_inventory`, `fan_garden_placements`, `fan_garden_item_transactions`, `site_settings`를 사용하므로 SQL 패치가 필요하지 않습니다. 운영에서 관리자 화면 `웰컴 아이템 관리`로 상품을 등록하고 이미지를 저장한 뒤 현재 상품을 선택하고 자동 지급을 켭니다. 상품은 무료·영구 장식으로 공개 상점에 노출되지 않습니다.

기존 회원에게 지급하기 전에 운영 데이터베이스를 백업하고 검증합니다. 배포된 정확한 코드 SHA와 관리자 설정을 확인한 뒤 다음 명령을 같은 PHP 런타임과 앱 경로에서 실행합니다.

```bash
php artisan fan-gardens:backfill-welcome --dry-run
php artisan fan-gardens:backfill-welcome
php artisan fan-gardens:backfill-welcome --dry-run
```

명령은 활성 비탈퇴 회원의 기존 정원만 대상으로 합니다. 비어 있는 정원에는 중앙 배치하고 기존 배치가 있는 정원에는 인벤토리만 지급합니다. 기존 거래 이력의 회원별 고정 키로 삭제하거나 웰컴 상품을 변경해도 다시 지급하지 않습니다. 자동 지급이 꺼져 있으면 지급 없이 종료합니다.

## Agency localization data update (future production release)

This is a data update using the existing `idols.agency` and `idol_localizations.agency` columns; there is no schema patch. Do not run it as part of an unrelated deployment. Review the mappings in `app/Support/AgencyName.php` against official company spellings first, especially any names newly appearing in the production read-only audit. The command preserves the base and Korean-locale source values, writes one English value to all nine non-Korean locales, and reports unresolved sources without changing them.

1. Deploy the reviewed code and built assets using the normal SHA-based release procedure. Before changing production data, use the existing database backup procedure above to create and verify a consistent full production backup in the restricted backup directory. Record its SHA-256, size and database identity. Retain the verified backup for recovery.
2. During the maintenance window, with the scheduler drained and the existing shared deploy lock held, run `php artisan idols:normalize-agencies` from that exact release to list resolved and unresolved records. Compare the list and counts with a read-only snapshot of `idols` and `idol_localizations`. Stop if the resolved mapping is inaccurate.
3. Run `php artisan idols:normalize-agencies --apply --backup=/private/restricted/agency-before-YYYYMMDD.json` using a new protected path outside the public tree. The command refuses to overwrite an existing backup and prints its SHA-256. Save the checksum and file size with the release record. This JSON is an additional affected-row backup; it does not replace the full database backup.
4. Run the read-only command again. Confirm it reports the same unresolved entries and that no resolved rows still need modification. Query all nine non-Korean `idol_localizations.agency` values for every resolved profile and confirm they match the selected English name. Compare all Korean-locale and base source values with the pre-update backup. Keep unresolved and empty agency values unchanged.
5. Verify the idol and group detail pages in Korean, English and another non-Korean locale, including SEO metadata, before reopening. On failure, keep maintenance active and use the verified backup plus a reviewed recovery procedure; do not replay an old schema patch.

The command is idempotent. Run it again only after checking its audit output and using a new backup path. Never put its JSON backup, the full database dump, credentials, or temporary verification files into Git or the public web root.

For the 2026-12-10 Fan Garden category update, apply only `20261210_004_reclassify_fan_garden_products.sql` before the code release. Take a native production backup, verify size and SHA-256, and rehearse it on an isolated MariaDB instance matching the observed production version with `rehearse-growth-settings.ps1` (`-ExpectedAddedTables 0`, `-VerifierName verify-fan-garden-categories.php`). Deploy with `-BeforeCodePatch 20261210_004_reclassify_fan_garden_products.sql`, the same verifier, and `-VerifiedBackup`. The verifier checks the category mapping and unchanged member, vote, Heart, garden, and post records. The historical local-only 005 and 006 fan-post badge patches are retained for local ledger provenance and are not applied to production.

For multiple debut dates in one country, apply `20261210_007_allow_multiple_idol_country_debuts.sql` before the matching code release. Inspect the production patch ledger and both existing unique indexes first. Create and verify a restricted native backup, then rehearse the patch on an isolated MariaDB instance matching the observed production version with `rehearse-growth-settings.ps1`, `-ExpectedAddedTables 0`, and `-VerifierName verify-idol-debut-country-indexes.php`. Deploy with `-BeforeCodePatch 20261210_007_allow_multiple_idol_country_debuts.sql`, the same verifier, and `-VerifiedBackup`. The verifier checks the old and new index definitions, ledger checksum, and unchanged member, Heart, vote, post, idol, request, and debut rows.


## 보상형 웹 광고 참여 지급 준비 (2026-12-11)

로컬 DB에 `20261211_003_create_rewarded_ad_participations.sql`을 체크섬과 `schema_patch_history` 확인 후 적용했다. 운영 DB에는 적용하지 않았다. 운영 배포에서는 기존 백업·패치 잠금·체크섬 절차로 코드보다 먼저 적용한다.

실제 Heart 지급은 `/admin/hearts/settings/watch_ads`의 `실제 하트 지급` 스위치로 관리한다. 기존 DB에 해당 `site_settings` 행이 없으면 기본값은 꺼짐이다. 광고 표시는 같은 화면의 `watch_ads` 사용 설정으로 제어하며, 모든 방문자에게 버튼을 표시하고 비회원 클릭 시 로그인 안내를 표시한다. 두 설정은 변경 즉시 반영되며 `GAM_REWARDED_PREVIEW`와 `GAM_REWARDED_PRODUCTION_TEST`는 더 이상 표시 조건이 아니다. 운영은 `/23378428901/idolranking_rewarded`, 로컬은 `/22639388115/rewarded_web_example`을 사용한다. 실제 지급이 꺼져도 광고를 볼 수 있고 완료 안내에는 Heart 미지급 사실을 표시한다. 로컬 샘플은 어떤 설정에서도 실제 Heart를 지급하지 않는다. 운영 지급은 현재 꺼진 상태로 유지한다.

현재 지급은 인증된 회원의 GPT `rewardedSlotGranted` 이벤트 요청에 의존한다. 서버는 토큰 소유·작업자·10분 만료·1회 사용·설정·KST 일일 한도와 거래 중복을 검사하지만 실제 광고 시청을 독립적으로 인증하지는 못한다. 웹 SSV 인증·거래·참여 연동 규격이 확인되면 서버 검증을 지급 조건에 추가한다. 현재 `/ads/rewarded/callback`은 구현하지 않았고 Ad Manager의 SSV URL은 비워 둔다.
