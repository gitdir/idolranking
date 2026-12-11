`20261210_001_add_fan_garden_capacity_settings.sql` adds default placement (50) and inventory (100) limits to `site_settings`. Existing items remain unchanged. Apply before the code release and clear the settings cache.

# SQL deployment

SQL files are the source of truth for database deployment. Laravel migrations and Eloquent are not used for schema management.

## Fresh installation

`deploy/mariadb11_schema.sql` is the authoritative fresh-install schema snapshot. Run it first, then run `deploy/mariadb11_seed.sql` for essential Heart reward configuration:

```sh
mariadb --default-character-set=utf8mb4 -u DB_USER -p DB_NAME < sql/deploy/mariadb11_schema.sql
mariadb --default-character-set=utf8mb4 -u DB_USER -p DB_NAME < sql/deploy/mariadb11_seed.sql
```

Use an empty database. Create the database and a least-privilege database account through the hosting administrator's secure process. Enter passwords interactively; keep credentials outside the repository and environment files protected.

The seed preserves the `watch_ads` reward configuration (50 Hearts, daily limit 10) but sets `is_enabled = 0`. Keep it unavailable until rewarded-ad delivery is implemented and verified.

**Reconciled initial release state:** the local database and the latest external release dump match the canonical schema: 37 tables, 58 foreign keys, `schema_patch_history` present, and `fan_post_monthly_views` absent. The unused legacy table was confirmed empty and removed locally after explicit approval; patch `20261018_001_drop_unused_fan_post_monthly_views.sql` documents the guarded operation for databases that still have it. The external dump is sensitive and is never stored in Git.

## Scheduled Fan Post likes

`20261202_004_create_fan_post_automated_likes.sql` is the historical patch for the retired private store. The current code and fresh-install schema use `fan_post_likes`. Keep both patch files unchanged and choose the upgrade path from the patch ledger and actual table names:

| Database state | Action |
| --- | --- |
| Neither patch recorded and neither table exists | Skip 004 and 005. This includes fresh installations. |
| 004 recorded, original table exists, and 005 and the archive are absent | After switching to the shared writer, apply `20261202_005_archive_fan_post_automated_likes.sql` under the normal patch lock. Verify row counts and foreign keys before recording it. |
| Both patches recorded and only the archive exists | No action required. |
| Any other combination | Inspect the ledger and table definitions before retrying. MySQL and MariaDB commit the rename separately from the ledger insert. |

The rename preserves the historical private rows and their foreign keys. The application reads and writes only the shared recommendation table.

## Partial idol dates

The baseline schemas store birth and debut dates as VARCHAR(10). Birth dates remain nullable and recorded debut dates remain required. Apply patch `20261201_001_support_partial_idol_dates.sql` once on existing databases before accepting partial values. Before applying it, check the four source columns for zero dates or invalid legacy parts. Verify row counts, NULL counts, and existing values after conversion. The patch changes column types and does not backfill missing months or days.

## 팬 가든 스키마

`20261203_001_create_fan_garden_item_refunds.sql`은 구매 거래의 `inventory_idx`가 가리키는 개별 소유품에 대한 환불 이력을 추가한다. 원본 구매 한 건과 소유품 한 건에는 각각 환불 한 건만 허용한다. 기존 구매·소유품·Heart 이력은 변경하지 않으며, 연결이 없거나 불일치하는 과거 구매는 환불하지 않는다. 기존 DB에 패치를 적용한 뒤 환불 코드를 배포한다. 신규 DB는 기준 스키마에 이 테이블을 포함한다.

`20261202_007_add_fan_garden_admin_only_products.sql`은 일반 상품·씨앗·꽃이 공유하는 상품 테이블에 관리자 전용 여부를 추가한다. 기존 상품은 공개 기본값 0을 유지한다. 이후 관리자 전용 상품 구매는 기존 이력의 사유 `admin_test_purchase`로 구분하며 공개 판매량에는 집계하지 않는다. 기존 이력과 소유품은 변경하지 않는다.

`20261202_006_add_fan_garden_sales_limit.sql`은 일반 상품의 누적 판매 제한(0은 무제한)과 성공 구매 이력 집계 인덱스를 추가한다. 기존 상품은 기본값 0을 사용하며, 기존 구매·소유품 행은 유지한다. 누적 판매량은 `acquire/purchase` 이력에서 계산하므로 별도 백필이 필요 없다. 기존 DB에는 이 패치를 코드보다 먼저 적용한다.

`20261202_003_manage_fan_garden_growth_settings.sql`은 기존 `site_settings`에 애정도 환산율과 1~6단계 기본값 7건을 추가한다. `20261202_002` 이후 적용하고 설정 캐시를 비운다. 기존 투표·꽃·배치 데이터는 변경하지 않는다. 신규 DB는 `deploy/mariadb11_seed.sql`에서 같은 값을 생성한다.

`20261202_001_manage_fan_garden_flower_products.sql`은 팬 가든 패치 `012` 이후 상품명, 등장 가중치와 성장 이미지의 상품 FK 및 단계별 치수를 추가한다. 기존 성장 이미지는 연결되는 상품 ID에 복사하고 원본 행과 심어진 꽃의 상품 ID는 보존한다. 코드 변경 전에 적용하며, 2~6단계 그림이 없는 기존 상품은 관리자 화면에서 단계 이미지를 등록해야 신규 추첨에 포함된다.

`20261201_012_create_fan_garden_visitors.sql`은 기존 정원과 회원을 참조하는 최근 방문자 테이블을 추가한다.

`20261201_011_add_fan_garden_title.sql`은 `fan_gardens`에 선택 가든 제목 열을 추가한다. 기존 제목은 NULL로 시작하며 기존 배치와 리비전은 보존한다.

`20261201_010_create_fan_garden_guestbook.sql`은 기존 회원 데이터를 유지하면서 방명록 글과 신고 테이블을 추가한다. 기존 환경에는 방명록 코드보다 먼저 적용한다.

20261201_009_standardize_fan_garden_webp_paths.sql은 008 이후 기본 카탈로그와 공통 씨앗의 검증된 WebP 경로 7개를 전환한다. 각 WebP를 기존 파일과 함께 먼저 배치하고 공개 응답을 확인한다. 사용자 지정 이전 포맷은 해당 환경의 파일을 검증한 뒤 별도로 경로를 전환한다.

`20261201_008_manage_fan_garden_flowers_in_storage.sql`은 `007` 이후 꽃 카탈로그에 종·색상 코드를 추가하고 공통 씨앗과 기존 기본 그림을 공개 디스크로 전환한다. 적용 전 [꽃 미디어 파일](../docs/fan-garden-assets.md)을 공개 디스크에 준비한다. 신규 DB도 같은 미디어 파일과 상대 경로를 사용한다.

`20261201_007_move_fan_garden_seed_asset.sql`은 `006`의 공통 씨앗 레코드 경로를 고정 자산 루트로 옮긴다. 신규 시드는 현재 경로를 사용한다.

`20261201_006_add_fan_garden_growth_images.sql`은 기존 DB에 성장 그림 테이블과 공통 1단계 씨앗 한 건을 추가한다. `005` 이후, 코드를 배포하기 전에 적용한다. 신규 설치는 기준 스키마와 시드에 포함된다. 기존 꽃·배치 행은 유지한다.

[팬 가든 DB 구조](../docs/fan-garden-database.md)에 테이블 관계와 저장·만료 규칙을 정리했다. 기존 DB에는 20261201_002_create_fan_garden.sql을 이력·잠금·SHA-256 확인 후 한 번만 적용한다. 부분 실패 시 실제 테이블 상태를 먼저 점검한다. 신규 DB는 팬 가든 테이블을 포함한 전체 스키마를 사용한다. 이 패치는 기존 회원·하트·정원 이미지 데이터를 수정하지 않는다.

팬 가든 테이블이 이미 있는 DB에는 `20261201_003_add_fan_garden_item_rotation.sql`을 별도로 적용한다. 상품의 회전 허용 여부와 배치 각도를 추가하며 기존 값의 기본은 비허용과 0°다.

## Existing databases and future patches

팬 가든 화분 분리 패치 `20261201_005_separate_fan_garden_pots.sql`은 `_004` 이후 적용한다. 꽃과 화분의 연결 열·외래 키·고유 인덱스만 제거한다. 기존 꽃 이력, 화분 소유품과 독립 배치가 유지되는지 확인한다.

팬 가든 기존 DB에는 회전 패치 이후 `20261201_004_unify_fan_garden_item_master.sql`을 적용한다. 적용 전후 꽃·배치 건수, 좌표와 각도를 비교하고 모든 꽃의 마스터 외래 키를 확인한다. 신규 DB는 최신 스키마와 `deploy/mariadb11_seed.sql`을 사용한다.

Patch `20261130_005_enable_attendance_soft_deletion.sql` makes `members.heart_balance` and `heart_histories.balance_after` signed before adding nullable `daily_check_ins.deleted_at`. Verify both columns fit in signed BIGINT before applying. The existing attendance member/date uniqueness and Heart reversal unique keys stay in place. Fresh installations already have these definitions in both schema snapshots. Apply to existing databases after confirming the column is missing and recording the patch only after all three statements succeed.

Public identifiers: apply `20261130_003_add_public_identifiers.sql` to add nullable unique columns, run `php artisan public-ids:backfill` and confirm zero missing identifiers, then apply `20261130_004_require_public_identifiers.sql`. Keep this order for existing databases; never rerun the backfill to change assigned identifiers. Fresh installations use the updated canonical schema. Public idol/group URLs use immutable English-name slugs, and Fan Post URLs use case-sensitive random 12-character codes. Internal `idx` relationships remain unchanged.

Patch `20261130_002_add_access_log_country.sql` adds a nullable ISO country snapshot and a country/date index to `member_access_logs`. Visitor logging no longer populates or displays this field. The column, index, and historical values remain in place. Member profile country is independent.

Patch `20261130_001_create_legal_documents.sql` adds per-language Privacy Policy and Terms of Service HTML with update actor and timestamp. It creates no rows, so existing translated legal documents remain visible until an administrator saves a replacement. Apply this patch before using the legal settings editor; public routes retain their translation fallback if the table is absent.

Patch `20261129_001_create_instagram_collection.sql` adds disabled Instagram Graph API settings and an import ledger keyed by Meta media ID. It preserves history when a linked Fan Post is removed. Apply this patch before enabling the Instagram settings tab or scheduled collection. Existing Fan Posts and idols are unchanged.

Patch `20261129_002_add_instagram_shortcode.sql` adds a unique shortcode key to the Instagram import ledger. Apply it after `_001`; existing ledger rows remain intact and can be recognized by their Meta media ID.

Patch `20261129_003_track_fan_post_auto_language.sql` records whether a Fan Post language was selected manually or detected from its body. It marks existing Instagram and community imports as automatic without changing their language codes or content. Apply it after the Instagram and community import tables exist.

Patch `20261129_004_create_youtube_collection.sql` adds disabled YouTube Data API settings, resolved channel IDs, permanent video import IDs, and collection history. It uses existing YouTube Fan Posts and leaves existing posts unchanged. Apply it before enabling the YouTube admin tab or Scheduler collection. The API key is entered in the admin tab and encrypted at rest.

Patch `20261129_005_allow_system_site_setting_updates.sql` makes `site_settings.updated_by_member_idx` nullable for automated system updates. Existing administrator member IDs, the index, and the foreign key remain unchanged. Apply it before relying on automatic dummy voting to record its last execution minute.

Patch `20261128_003_create_community_scraping.sql` adds soft-deleted community sources, persisted Seoul-day collection schedules, and permanent import history. Apply it before enabling the administrator's scraping controls. The global and source switches default to OFF; no source is seeded.

Patch `20261128_004_add_scrape_collection_method.sql` adds the per-source `http` or `browser` collection method. Existing sources remain `http`. Apply the patch before selecting Browser in the administrator UI.

Patch `20261128_002_create_weekly_dummy_member_creations.sql` adds a weekly creation ledger with a unique Seoul Monday date. Apply it before enabling weekly dummy creation in administrator settings. The member and ledger row are created in one transaction; existing member records are unchanged.

Treat `deploy/mariadb11_schema.sql` as the baseline for future production patches. For an existing database, first verify its schema against that baseline and back it up. Apply only new, unapplied forward patches needed after the baseline. Do not replay the legacy schema or historical patches after a fresh installation; those files describe earlier development changes and can duplicate objects already in the deployment snapshot. If an older database differs from the baseline, prepare a reviewed forward patch for its specific differences instead of replaying the historical patch set.

Name new patches `YYYYMMDD_NNN_short_description.sql`, for example `20261014_001_add_member_status_index.sql`. Use the authoring date, increment `NNN` for multiple patches on that date, and keep each patch focused and immutable after release. Write MariaDB 11.8 SQL and keep it compatible with local MySQL 8.4 where practical.

`schema_patch_history` is an empty patch ledger in a fresh installation. It tracks only patches applied after the deployment baseline; do not populate it with or replay the historical patch list. Before applying a new patch, check whether its exact filename is already recorded. Apply one patch at a time, inspect the result, then insert its filename and optional operator/notes. Never record a patch before it succeeds. MariaDB DDL may commit implicitly, so inspect and reconcile a partially applied patch before retrying. The history table does not execute, validate, or roll back patches.

기존 로컬 DB에서 `idol_votes.country_code_at_vote`와 패치 이력이 모두 없으면 `20261029_001_add_vote_country_snapshot.sql`만 적용한다. 두 기준 스키마에는 이미 `CHAR(2) CHARACTER SET ascii COLLATE ascii_bin NULL` 열이 있다. 과거 투표의 국가는 추정하거나 백필하지 않는다. 신규 투표는 처리 시점의 실제 활동 회원 국가를 기록하며, 같은 작업 키로 재시도해도 기존 스냅샷은 유지한다. 적용 후 열 정의를 확인하고 Git 원본의 SHA-256과 함께 이력을 기록한다.

For an existing database that matches the baseline but lacks `schema_patch_history`, back it up and apply `patches/20261013_001_create_schema_patch_history.sql` through the dedicated bootstrap path in `database-operation.ps1`. That path permits this exact patch only when the ledger table is absent, then records the bootstrap after the CREATE succeeds. Do not run this bootstrap patch on a fresh installation; the table is already in the deployment schema. This records only creation of the ledger and does not mean earlier historical patches should be replayed or entered. Other patches fail closed while the ledger is absent.

Patch `20261018_001_drop_unused_fan_post_monthly_views.sql` removes the legacy `fan_post_monthly_views` table, which is not referenced by application code. It is destructive: immediately before applying it, verify the table exists and `SELECT COUNT(*) FROM fan_post_monthly_views` returns zero. The supported database-operation runner enforces both checks before entering maintenance mode; stop if the table contains any rows. The table's FK is removed with the table. The canonical fresh-install snapshot already omits this legacy table and includes `schema_patch_history`, so after this patch the database inventory should match 37 tables and 58 FKs.

Patch `20261014_001_add_fan_post_language_code.sql` applies only to an existing database at the deployment baseline. It adds nullable `fan_posts.language_code`; existing rows remain `NULL` because their original language is unknown. Record this patch in `schema_patch_history` after it succeeds. Fresh installations already include the column in `deploy/mariadb11_schema.sql` and must not run the patch separately.

Patch `20261014_002_create_fan_post_translations.sql` creates `fan_post_translations` for existing databases. If applying both October 14 patches to a database at the earlier baseline, apply `_001` before `_002`; fresh installations already include both schema changes and must not replay them. The table stores one cached translation per post and target language. A cached row is valid only while its `source_hash` matches the SHA-256 hash of the current original title and content; invalidate or replace cached translations when either source text changes. Do not create a translation for the post's original language.

Use the same source hash algorithm when generating or validating a cache: SHA-256 of the exact original title, one line-feed byte (`\n`), then the original content (treat SQL `NULL` content as an empty string). Do not trim or normalize the source text before hashing.

Patch `20261015_001_add_fan_post_comment_translations.sql` applies to an existing database at the deployment baseline. It adds nullable `fan_post_comments.language_code` and creates `fan_post_comment_translations`; existing comments remain `NULL` because their source languages are unknown. New comments record the selected source language, defaulting to the current interface locale when omitted. Do not infer a language from a member's country or label an unknown source language.

Comment translations are stored separately from the original comment, one cache row per comment and target language. Original comment text is never changed. A cache entry is valid only while its `source_hash` matches SHA-256 of the exact original comment text; do not trim or normalize it. Editing the comment makes prior cache entries stale, so they must be invalidated or replaced before being served. Do not create a translation for a known original language. Comment deletion is currently a soft delete, so the parent row remains and its cache rows are not orphaned. The restrictive foreign key prevents hard deletion while cache rows remain; any future permanent deletion must remove translations in the same transaction before deleting the comment.

Patch `20261016_001_create_daily_check_ins.sql` adds the text-only `daily_check_ins` table and nullable `min_heart_amount` / `max_heart_amount` settings. Existing fixed reward actions continue to use `heart_amount`; the patch initializes the Daily Check-in range to its current `heart_amount` without changing existing Heart history. Fresh installs include the range columns and seed the current Daily Check-in reward as an equal min/max range. Configure a wider range explicitly when enabling random rewards. The table's unique `(member_idx, check_in_date)` key enforces one row per member per UTC calendar day, and `check_in_date` is not backfilled from Heart history. Check-in messages and `awarded_hearts` are independent public records; `language_code` may remain `NULL` when the source language is unknown. Both member foreign keys are restrictive, so permanent member deletion requires handling check-in records under the application's retention policy.

Patch `20261016_002_create_daily_check_in_translations.sql` creates the separate translation cache for existing databases and must be applied after `_001`. Fresh installations already include the table in the deployment schema. Original check-in messages remain unchanged. Each cached translation is keyed by check-in, source language, and target language; it is served only when `source_hash` matches SHA-256 of the exact original message. Unknown source languages are not guessed or translated. The restrictive foreign key means permanent check-in deletion must remove its translation rows in the same transaction first.

Patch `20261016_003_add_member_heart_history_order_index.sql` adds an index for a member's newest-first Heart History query. Apply it once to existing databases at the deployment baseline and record it in `schema_patch_history`. Fresh installations already include the index in the deployment schema.

Patch `20261016_004_create_fan_post_comment_reports.sql` creates `fan_post_comment_reports` for existing databases at the deployment baseline. It allows one report per comment and reporting member, records the effective activity member separately from the authenticated actor, and uses the existing `pending`, `reviewing`, `reviewed`, and `rejected` statuses. Apply it once and record it in `schema_patch_history`. Fresh installations already include the table in the deployment schema. Comments are soft-deleted, so their report records remain attached; restrictive foreign keys prevent orphaning if hard deletion is introduced.

Patch `20261017_001_add_idol_social_links.sql` adds nullable `sns_links` text columns to `idols` and `idol_registration_requests`. New values are JSON arrays containing zero to three HTTP/HTTPS URLs; the existing `sns` column remains intact for legacy single URLs or handles. Fresh installations include both columns in the deployment schema. Apply this patch once to an existing baseline database and record it in `schema_patch_history`.

Patch `20261017_002_add_idol_group_genre_leader.sql` adds nullable `genre` and `leader` text fields to `idols` and `idol_registration_requests`. They preserve optional group registration details; leader is free text and is not synchronized to an individual idol record or relationship. Individual idol rows and requests leave both fields `NULL`. Fresh installations already include the columns in the deployment schema.

Patch `20261017_003_add_idol_multilingual_localizations.sql` creates `idol_localizations`, `idol_name_aliases`, and `idol_registration_request_localizations`. It leaves all existing idol and request columns and data unchanged. Future request handling must keep `submitted` localization rows immutable and save administrator edits as `reviewed` rows. Do not backfill legacy names or descriptions whose language is unknown; assign a language only when verified. The database does not enforce `text_role` values, so application validation must restrict them to `submitted` and `reviewed`. Fresh installations already include these tables in the deployment schema.

Patch `20261017_004_add_idol_profile_localized_fields.sql` adds nullable `agency`, `position`, `genre`, and `leader` fields to both approved idol localizations and request localizations. Request-side fields allow immutable `submitted` rows to retain the language originally used and `reviewed` rows to hold administrator edits. It also adds nullable two-character ASCII `nationality_code` columns to `idols` and `idol_registration_requests`. Fresh installations already include these fields in the deployment schema.

Patch `20261017_005_drop_legacy_nationality_columns.sql` removes the obsolete free-text `nationality` columns from `idols` and `idol_registration_requests`. Existing values in those columns are discarded; the patch leaves all `nationality_code` values unchanged. Apply it once, after patch `20261017_004_add_idol_profile_localized_fields.sql`, to an existing database with both nationality columns, then record it in `schema_patch_history`. Fresh installations use the updated schema and must not run this patch separately.

Patch `20261017_006_add_country_specific_idol_debuts.sql` replaces the single `debut_date` columns with `idol_debuts` and `idol_registration_request_debuts`, each uniquely keyed by entity and ISO alpha-2 country. It also drops `nationality_code` from `idols` and `idol_registration_requests`. Existing single debut dates are not backfilled because they have no reliable country attribution; those values and nationality codes are removed. The free-text nationality columns were removed earlier by patch `20261017_005`. Apply this patch after `20261017_005`, then record it in `schema_patch_history`. Fresh installations already use the new tables and must not run the patch separately.

Patch `20261017_007_create_idol_profile_image_reports.sql` creates the rights-report queue for individual idol and group profile images. It allows one report per authenticated actor, entity, and image path, and records the latest administrator and moderation time. When a managed public image is removed, its file is moved to private evidence storage and served only through the admin-authorized evidence route. Apply this patch after `20261017_006_add_country_specific_idol_debuts.sql`, then record it in `schema_patch_history`. Fresh installations already include the table in the MySQL and MariaDB schema snapshots.

Patch `20261017_008_create_admin_dummy_activity_requests.sql` stores the administrator, randomly selected dummy, action token, payload fingerprint, and completed result for random dummy activity. It prevents retries from selecting a different dummy or repeating an activity. Apply it after `20261017_007_create_idol_profile_image_reports.sql`, then record it in `schema_patch_history`. Fresh installations already include the table in both schema snapshots.

After each production schema change, update the canonical fresh-install snapshot so new installations match the resulting baseline. Preserve the existing legacy files; use them for historical reference only. In particular, `schema/partner_banners.sql` is a legacy/reference definition, not an additional installation step. Its table definitions are already part of the authoritative deployment snapshot.

Example record after a future patch succeeds:

```sql
INSERT INTO schema_patch_history (patch_name, applied_by, notes)
VALUES ('20261014_001_add_member_status_index.sql', 'deployment-operator', 'Applied during release 2026-10-14');
```

Patch `20261025_001_create_member_quizzes.sql` creates the quiz, ordered question/choice, daily attempt, and immutable submitted-answer tables, then adds the `quiz_perfect` range reward setting if missing. Apply it once to an existing database that matches the deployment baseline, after a consistent backup. Inspect all five tables and the reward row, then record the exact patch filename in `schema_patch_history` only after success. Do not run this patch on a fresh database because `deploy/mariadb11_schema.sql` and `deploy/mariadb11_seed.sql` already include the quiz schema and initial 10–30 Heart reward configuration. The unique quiz/member/service-date key enforces one attempt per quiz per member per `app.timezone` date. The existing unique `(member_idx, operation_key)` Heart History key enforces one perfect-score reward per attempt (`quiz_perfect:{attempt_idx}`). No production database changes were executed as part of implementation.

Patch `20261025_002_add_quiz_creation_reward.sql` adds the `quiz_create` row to the existing `heart_reward_settings` table when it is missing (100 Hearts, 20 rewarded creations per UTC day, enabled). Apply it after `20261025_001_create_member_quizzes.sql` on existing installations, then record the exact patch filename in `schema_patch_history`. The patch does not alter existing reward rows; fresh-install schema and seed snapshots include the default row.

Patch `20261025_003_add_quiz_idol_and_cover.sql` adds nullable `quizzes.idol_idx` and `quizzes.cover_image_path` fields, an idol lookup index, and a restrictive foreign key for existing installations. Nullability preserves quizzes already present before the relationship was introduced. New quiz submissions require an active idol/group and validate that its type and gender match the submitted category. Apply after the quiz creation patches on an existing installation, then record the exact patch filename in `schema_patch_history`. Fresh installations include both columns and the foreign key in `deploy/mariadb11_schema.sql`. No existing quiz or uploaded image data is altered.

Patch `20261025_004_add_quiz_question_versions.sql` adds a current version to each quiz, a version to its question rows, and the version captured by each participation attempt. It replaces the question-order unique key with `(quiz_idx, quiz_version, question_order)`, retaining the existing question and choice rows so historical and in-progress attempts keep their original answer keys and result text. Existing records are assigned version `1` by the non-null defaults. Apply after the quiz creation patches on an existing installation and record its filename in `schema_patch_history`; fresh installations include these columns and the versioned unique key in `deploy/mariadb11_schema.sql`. The patch does not delete or rewrite quiz, attempt, answer, or Heart history records.

Patch `20261025_005_allow_quiz_creator_retries.sql` removes the once-per-day unique constraint from quiz attempts and adds a non-unique lookup index, allowing creators to keep test attempts while ordinary-member daily eligibility remains enforced by server-side checks. It preserves all existing attempts. Apply after `20261025_004_add_quiz_question_versions.sql`; fresh installations already use the non-unique index.

Patch `20261025_006_add_quiz_title.sql` adds the required `quizzes.title` field and backfills existing quizzes from the first question prompt in their current version (truncated only if needed to fit 255 characters; question rows are unchanged). Apply once after checking `schema_patch_history`, then record the exact patch filename after success. Fresh installations include the title in `deploy/mariadb11_schema.sql` and `schema/quizzes.sql`.

Patch `20261025_007_update_quiz_creator_reward_policy.sql` disables the obsolete quiz-creation reward setting and adds configurable creator rewards for first completion by another member: 3, 5, or 10 Hearts for quizzes with one, two, or three questions. It does not delete or change existing `quiz_create_reward` history. Apply once after checking `schema_patch_history`, then record the patch filename after success. Fresh installs seed the three creator-reward settings and omit the obsolete creation-reward setting.

Patch `20261025_008_add_quiz_creation_daily_limit.sql` creates persistent quiz-creation history used to enforce a limit of five quizzes per member per Asia/Seoul day. It backfills existing quizzes and recoverable legacy creation-reward records. The history deliberately has no quiz foreign key, so deleting a quiz does not restore its creation quota. Quiz creation writes the quiz and its history row in one transaction; fresh installs include this table in the schema snapshot.

Patch `20261025_009_weekly_quiz_participation_ranking.sql` marks quiz creator-owned attempts as test-only (including existing creator attempts), adds an index for completed-attempt week scans, creates idempotent weekly settlement and occupied-rank audit tables, and seeds the 1,000 / 500 / 100 Heart ranking rewards. Its initial settlement-reward table permits one row per member and rank; patch `20261025_011` then changes this to rank-based audit rows associated with the ranked quiz, allowing one creator to own multiple TOP 3 quizzes. Attempts remain intact. Apply once after checking the patch ledger; fresh installations include the final column, tables, and reward defaults in the schema and seed snapshots. `quizzes:settle-weekly-ranking` settles the previous Asia/Seoul Monday-to-Monday week and is scheduled every Monday at 00:05 Asia/Seoul. The unique week, rank, and operation keys plus a locked settlement header prevent repeated rewards.

Patch `20261025_010_centralize_quiz_heart_reward_settings.sql` removes only the obsolete `quiz_create` configuration row after the replacement creator-completion reward settings have been introduced by patch `20261025_007`. It does not delete Heart history, change member balances, or revoke any prior reward. Apply it in numeric order after patch `20261025_009` and before patch `20261025_011`; fresh installations omit the obsolete setting and must not run this patch separately.

Patch `20261025_011_rank_weekly_quiz_creator_rewards.sql` adds the nullable ranked `quiz_idx`, its index and `ON DELETE SET NULL` foreign key, and removes the per-settlement member uniqueness constraint. Existing settlement rows keep their member, rank, counts, amounts, and Heart history; their new `quiz_idx` remains `NULL`. Apply after `20261025_010_centralize_quiz_heart_reward_settings.sql`; fresh installations already include the final definition.

Patch `20261025_012_add_quiz_soft_deletion.sql` adds `quizzes.deleted_at` and an index for public quiz visibility. Deletion only sets this timestamp; questions, attempts, Likes, Heart histories, and settlement audit rows remain intact. Apply once after checking `schema_patch_history`; fresh installations include the column and index in both Quiz schema snapshots.

Patch `20261025_013_create_quiz_likes.sql` creates the quiz-specific member Like table with one row per `(quiz_idx, member_idx)` and an optional actor reference for Admin Dummy Mode audit. It does not add Heart rewards or ranking inputs. Apply once after checking `schema_patch_history`; fresh installations include the table in both Quiz schema snapshots.

## Backups

Before a production patch or risky database maintenance, save a consistent dump in the approved local directory `D:\backup\idolranking`, outside the repository. Use the existing pinned SSH connection and loopback-only tunnel when the production database is reachable only from the production host. The MySQL 8.4 client options used for MariaDB are `--single-transaction --quick --routines --triggers --events --hex-blob --column-statistics=0 --no-tablespaces`. Do not connect the local client directly to a public database host.

Keep the directory ACL restricted to the current Windows account and local Administrators. For this approved deployment, the SQL dump is stored without separate file-level encryption. Keep it in that restricted directory; never copy it into the repository, a public directory, or a log. Store a sidecar manifest with the timestamp, database identifier, file size, and SHA-256 checksum, but no credentials.

Verify the checksum and restore the dump into a fresh isolated temporary MySQL instance before relying on it. Compare the restored schema/table count and representative row counts, then stop the temporary server and remove only its uniquely named temporary data directory. For production recovery, first preserve the current state and use the existing `scripts/deploy/database-operation.ps1 -Mode Replace` procedure only with a separately approved maintenance/recovery action, exact dump checksum, expected table count, and verified backup reference. Replacement can lose writes made after the backup; it never changes `.env` or uploads. Never put dumps, production data, credentials, or `.env` files in Git.

## Visitor statistics privacy

Patch `20261019_001_stop_storing_raw_visitor_ips.sql` makes `member_access_logs.ip_address` nullable. Both the legacy canonical schema and `deploy/mariadb11_schema.sql` define it as nullable, matching the patch. New public-page access rows write `NULL` rather than raw IP addresses; existing values are retained until the existing 90-day access-log cleanup expires them. The visitor aggregates continue to use random first-party visitor IDs and do not depend on IP addresses.

Patch `20261019_002_add_fan_post_distribution.sql` adds `queued` and `cancelled` Fan Post states, queue entry time, actual publication time, and an index for oldest-first queue processing. Apply it once to an existing database and record it in `schema_patch_history`; fresh installs already contain these definitions in both canonical schema snapshots. The application stores distribution settings in the existing `site_settings` table and uses defaults of 10 minutes, 2 posts, and 09:00–23:00 Asia/Seoul when no settings have been saved. The queue is published by the `fan-posts:publish-queued` Artisan command; it must be run by Laravel Scheduler every minute. No per-post publication times are precomputed, so settings changes immediately govern future queue processing without reordering queued posts.

Add the Laravel scheduler to the production user's cron once:

```cron
* * * * * cd /home/u624668418/domains/orchid-oryx-674671.hostingersite.com/idolranking && /opt/alt/php84/usr/bin/php artisan schedule:run >> /dev/null 2>&1
```

The scheduler runs `fan-posts:publish-queued` each minute. Confirm the hosting account already has the standard Laravel scheduler cron before adding another copy.

## Compatibility notes

- The deployment snapshot uses InnoDB and `utf8mb4_unicode_ci`, supported by both MySQL 8.4 and MariaDB 11.8. MySQL 8.4's `utf8mb4_0900_ai_ci` is not available in MariaDB 11.8; the selected collation has different Unicode sorting weights.
- `sns_links` stores a small JSON-encoded URL array in a `TEXT` column, not a database `JSON` column. This avoids MySQL/MariaDB JSON type differences; application validation controls the array contents and the field is not indexed.
- MariaDB `JSON` is an alias based on `LONGTEXT`, unlike MySQL's native binary JSON. Avoid database-specific JSON queries for this field.
- The snapshot uses common InnoDB features including unsigned integer types, microsecond timestamps, foreign keys, and ordinary indexes. Validate future patches against both supported database engines.

## SQL files and Git

Only the approved SQL sources and this documentation are allowlisted in the root `.gitignore`. Add an explicit allowlist entry for every new schema, seed, or patch file. Keep dumps and credentials out of all allowlisted paths.

`20261202_002_manage_fan_garden_seeds.sql`은 꽃 상품 패치 `20261202_001` 다음에 적용한다. 기존 `system-seed`를 가중치 100의 기본 씨앗 상품으로 전환하고 기존 꽃의 `seed_item_idx`를 채운다. 씨앗별 꽃 배수 테이블은 두 상품 FK와 복합 기본키를 갖는다. 패치 전후 꽃 건수, 꽃 `item_idx`, 성장 단계, 애정도, 배치 좌표와 기본 씨앗 이미지 경로를 확인한다. 새 DB 기준 스키마와 시드는 최종 구조를 포함한다.

Apply `20261203_001_enable_per_item_welcome_grants.sql` to existing databases. It enables the previously selected Welcome Item if automatic grants were on. Inventory and acquisition history are preserved. Fresh schemas already include the per-item setting.

Apply `20261203_002_add_welcome_item_auto_placement.sql` after `20261203_001`. It preserves automatic placement for currently enabled Welcome Items. New items default to inventory-only delivery until placement is enabled.

`20261204_001_add_fan_garden_growth_stage_seven.sql`은 꽃 이미지 제약을 2~7단계로 확장하고 7단계 기본 기준 1,500°를 추가한다. 기존 기준과 꽃·이미지·배치 데이터는 유지한다. 적용 후 설정 캐시를 비운다. 신규 DB는 기준 스키마와 시드에 포함한다.

20261204_002_add_fan_garden_product_soft_deletion.sql�� �Ϲ� ��ǰ�� ������ ���� �ð��� nullable�� �߰��Ѵ�. ���� ��ǰ������ǰ����ġ���ŷ���ȯ�� �̷��� �������� �ʴ´�. ������ ���� ��ǰ�� ��Ȱ��ȭ�ϰ� ��ϡ��������ű� ���� ���޿��� �����ϸ�, ������ ���� ��ǰ�� ���� �����Ѵ�.


### Fan Post source language variants

Patch `20261204_003_expand_fan_post_source_language_codes.sql` widens the source language columns for Fan Posts and comments to support `zh-CN` and `zh-TW`. Existing values, including `zh`, are preserved. Translation cache columns already support both regional codes. Apply the patch before running the updated application against an existing database.

## Recurring attendance mission

Apply 20261205_001_add_attendance_mission.sql after the attendance soft-deletion patch and before the new code. It adds nullable daily_check_ins.mission_day, sets the daily amount to 30 while preserving its enabled state, and seeds the 100-Heart bonus. Existing check-ins retain their original date keys, NULL mission days, and original rewards. The bonus uses the existing Heart history operation-key and reversal constraints. Fresh installations already include the column and settings.

Patch 20261205_002_upgrade_attendance_mission_rewards.sql follows 20261205_001. It replaces the prior attendance amounts with the 20-day defaults, reuses the old bonus setting for the fixed Day 10 payout, and inserts the Days 11-19 and Day 20 settings. It changes settings only. The application keeps an ongoing cycle from its most recent recorded Day 1 and preserves original attendance and reward histories. Coordinate the settings patch and new code so the legacy attendance writer does not run while the settings change.

## Weekly Missions

Apply 20261205_004_simplify_weekly_missions.sql after the recorded 20261205_003_add_weekly_mission_settings.sql on existing databases. It removes the two retired settings and sets the enabled defaults to five voting days, 20 Fan Post likes, 100 Hearts per mission, and a 100-Heart completion bonus. The mission rows use daily_limit for the weekly target, and weekly_mission_bonus.is_enabled controls the feature. Fresh installation seeds already contain the final settings.

Patch "20261205_005_add_idol_sns_account_metadata.sql" adds nullable idol SNS account metadata keyed by normalized account identity. Existing SNS URLs stay in their original ordered array and are treated as common unless a country is supplied. Apply the additive patch before enabling the metadata editor and collectors.

- `20261210_002_add_fan_garden_welcome_auto_placements.sql`: records successful one-time automatic Welcome Item placement per garden and item. Apply after `20261210_001` with the existing patch runner before using the updated application code.

`20261210_003_add_fan_garden_placement_scale.sql` adds `fan_garden_placements.scale` with default 1.000. Existing placements keep their size. Apply before the resize code; placeable items accept 0.500?2.000 and flowers remain at 1.000.


## 보상형 웹 광고 참여 (2026-12-11)

`20261211_003_create_rewarded_ad_participations.sql`은 회원별 단일 참여 행을 추가한다. 기존 회원·Heart 이력은 변경하지 않는다. 기존 DB에는 패치 이력과 체크섬을 확인한 뒤 기존 잠금 절차로 한 번만 적용한다. 토큰 원문은 DB에 저장하지 않고 SHA-256 해시만 저장한다. 운영 지급 스위치는 기존 `site_settings`에 저장하며 행이 없으면 기본적으로 꺼져 있다. 관리자 `/admin/hearts/settings/watch_ads`에서 변경한다.
