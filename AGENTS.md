# IdolRanking — Codex 필수 지침

이 문서는 모든 작업에 적용한다. 관련 기능을 수정하기 **전에** 아래 문서 지도에서 해당 문서를 읽고 실제 소스·DB·운영 상태를 확인한다. 상세 정책과 이전 지침 원문은 `PROJECT_POLICIES_HISTORY.md`에 보존되어 있다. 충돌 시 이 문서의 현재 정책과 실제 구현을 우선하고, 역사적 설명을 현재 운영 사실로 단정하지 않는다.

## 문서 지도와 시작 절차

- 새 세션: `docs/PROJECT_RECOVERY.md`, `docs/PROJECT_OVERVIEW.md`, 관련 소스, `git status`/브랜치, `.env.example`, 잠금 파일과 설치 도구를 확인한다. `.env` 값은 출력하지 않는다. 문서의 과거 관찰 결과는 다시 검증한다.
- DB 구조·패치·백필: `sql/README.md`, `sql/schema/`, `sql/deploy/`, 해당 `sql/patches/`를 먼저 읽는다.
- 배포·서버·백업·OAuth·Cron: `scripts/deploy/README.md`와 관련 스크립트를 먼저 읽는다. 운영 상태와 인증 경로를 별도로 검증한다.
- 기존 개발 결정·자세한 구현 규칙·삭제된 낡은 지침의 이력: `PROJECT_POLICIES_HISTORY.md`에서 관련 절을 확인한다. 이 파일은 이력 보존용이며 현재 지침을 덮어쓰지 않는다.
- 기능 범위와 회복 절차: `docs/PROJECT_OVERVIEW.md`, `docs/PROJECT_RECOVERY.md`를 확인한다. `/docs/`는 Git에서 제외되므로 필수 배포 절차는 Git 추적 문서에도 유지한다.

## 작업 원칙과 아키텍처

- Laravel 13 / PHP 8.4 / MySQL 8.4(로컬), MariaDB 11.8(운영) / Apache / Blade / CSS / 기본 JavaScript와 `fetch`를 사용한다. 국소적인 변경을 우선하고 관련 없는 UI·기능·번역을 유지한다. 큰 구조·인증·DB·Apache 변경은 짧은 구현 계획을 먼저 제시한다.
- 애플리케이션 데이터는 DB Facade와 Query Builder를 사용한다. Eloquent 모델, Laravel migration 및 Schema Builder를 도입하지 않는다. SQL 구조는 파일로 관리한다. 인증은 `members` 및 파일 세션을 사용하고 Laravel Auth guard/UserProvider에 의존하지 않는다.
- 로컬 기본값은 `SESSION_DRIVER=file`, `CACHE_STORE=file`, `QUEUE_CONNECTION=sync`다. 명시적 요구 없이 DB 기반 드라이버로 전환하지 않는다. React, Vue, Inertia, Livewire, Alpine, jQuery 및 큰 프런트엔드 프레임워크를 새로 도입하지 않는다.
- 쿼리는 명시적으로 정렬하고 바인딩한다. N+1을 피하고 자주 조회하는 조건·정렬·중복 검사에 인덱스를 고려한다. 잔액, 투표, 보상, 생성처럼 여러 레코드가 함께 바뀌는 작업은 트랜잭션과 필요한 행 잠금·중복 방지를 사용한다.
- PC·모바일 레이아웃을 유지한다. PHP 변경은 문법·관련 라우트·DB 동작을 확인하고, 프런트엔드 자산 변경은 `npm run build`와 영향 화면의 실제 브라우저 확인을 수행한다. 확인하지 못한 동작을 성공으로 보고하지 않는다.

## DB와 데이터 안전

- 모든 단일 AUTO_INCREMENT 기본키는 `idx`; 외래키는 `_idx`로 끝나고 대상의 `idx`를 참조한다. 독립 기본키가 필요 없는 관계 테이블은 외래키 복합 기본키를 사용한다. 외부 제공자 식별자에는 이 규칙을 적용하지 않는다.
- 새 구조는 관련 기본 스키마를 갱신하고 기존 DB용 순서 있는 SQL 패치를 작성한다. 기존 DB에는 전체 스키마를 덮어쓰거나 과거 패치를 재생하지 않는다. `schema_patch_history`, 체크섬, 패치 잠금과 MariaDB 호환성을 확인한다. 운영 SQL 전에는 검증 가능한 백업을 만든다. 불완전한 DDL은 조사 후 재시도한다.
- 데이터·업로드·히스토리를 보존한다. `DROP`, `TRUNCATE`, 조건 없는 `DELETE`, `migrate:fresh`, `db:wipe`, `git reset --hard`, `git clean -fd`는 명시적 승인 없이 실행하지 않는다. 데이터베이스 가져오기는 로컬의 빈 대상인지 확인하고 진행한다.
- Heart 잔액 변경은 원인별 이력을 남기고 원자적으로 처리한다. 잔액과 투표량을 혼동하지 않는다. 랭킹은 실제 아이돌 투표로 계산하며 팬포스트 추천은 투표와 별개다. 음수 Heart 잔액은 출석 보상 회수에서 가능하므로 부호 없는 캐스팅·0 클램핑을 하지 않는다. 잔액 부족 또는 음수일 때 투표를 허용하지 않는다. 원본 보상·회수 이력, `operation_key` 중복 방지 및 원래 금액 회수를 보존한다.

## 인증·보안

- 현재 회원은 세션의 `member_idx`로 조회한다. 매 요청 `member_level > 0`, `status=active`, `deleted_at IS NULL`을 확인하고 요청 내에서 재사용한다. 관리자 레벨은 10이며 `is_dummy=1`은 관리자 권한이 아니다. 무효 회원 세션은 무효화하고 CSRF 토큰을 재발급한다.
- 성공 로그인은 세션 ID 재생성, `last_login_at` 업데이트와 성공 이력을 같은 트랜잭션에 기록한다. 실패 로그인도 실패 이유 코드를 기록한다. 비밀번호는 `Hash::make`/`Hash::check`를 사용한다. 로그아웃은 CSRF가 있는 POST로 처리하고 세션·CSRF 토큰을 갱신한다. Blade는 Laravel `@auth`/`Auth::user()`가 아니라 현재 회원을 사용한다. Google OAuth 연결·정지·탈퇴 규칙은 기존 구현과 배포 문서를 따른다.
- 권한·입력·CSRF는 서버에서 검증하고 Query Builder/바인딩 및 출력 이스케이프를 사용한다. 비밀번호, 토큰, 비밀키, DB 자격 증명, `.env`, 덤프를 출력·로그·Git에 넣지 않는다. 운영 응답에 스택 추적, SQL 내부 정보 또는 서버 절대 경로를 노출하지 않는다. API/AJAX 오류는 적절한 상태 코드와 JSON으로 반환한다.
- `App\Rules\AllowedNickname`을 일반·더미 회원 닉네임에 적용한다. Unicode NFKC·공백 정리·대소문자 정규화 후 등록된 아이돌/그룹 이름·영문명·번역·별칭과 정확히 일치하는 닉네임을 예약한다. 부분 일치는 허용하고 수동 규칙을 보존한다. 기존 회원은 변경하지 않은 닉네임을 유지할 수 있다.

## 공개 URL·언어·시간·방문 통계

- 아이돌·그룹 상세의 팬포스트 목록은 공통 Masonry 컴포넌트와 번호 페이지네이션을 사용하며 페이지당 24개, 데스크톱 최대 6열이다. 기존 작은 화면 열 구성을 유지하고, 전체 목록과 팬포스트 상세 하단도 공통 24개 기준과 데스크톱 최대 6열을 사용한다. 회원 목록은 기존 28개를 유지하며, 카드의 전체 위치를 팬포스트 상세의 24개 기준 페이지로 환산한다.

- 팬포스트 상세의 하단 목록은 `list`(`all`, `idol`, `group`, `member`), `list_key`(공개 슬러그 또는 회원 코드), `category`(전체 목록 필터), `sort`, `posts_page`로 탐색 문맥을 전달한다. 문맥 없는 상세는 전체 공개 목록을 사용하며, 하단 목록 페이지 크기는 `PublicFanPostList::LISTING_PER_PAGE`를 사용한다. 홈 Masonry는 데스크톱 최대 6열이며 초기 18개와 최대 3회의 12개 묶음(총 54개)을 사용한다. 처음 조회한 정렬 순서를 고정하며, 클릭한 카드 위치와 더보기의 첫 미열람 글 위치를 각각 전체 목록 페이지로 환산한다. 이 쿼리 매개변수는 정규 URL, OG, 공유 URL, JSON-LD 및 사이트맵에 추가하지 않는다.

- 아이돌 `/idol/{slug}`, 그룹 `/group/{slug}`, 팬포스트 `/fan-post/{fan_post_code}`를 사용한다. 슬러그는 생성 시 정식 영문명으로 만들고 불변이다. 동명이인 아이돌은 영문 그룹명을 덧붙인 뒤에도 중복이면 짧은 난수 접미사를 붙인다. 팬포스트 코드는 대소문자를 구별하는 불변 12자리 Base62 난수이며 숫자만 있는 코드는 레거시 경로용으로 예약한다. 회원 URL의 `member_code`는 유지한다. 내부 `idx` 관계·관리자/AJAX 식별자는 유지하고 `PublicIdentifier`/`PublicUrl`을 사용한다. 공개 상태의 기존 숫자 상세 URL만 301 전환한다. 기존 DB는 nullable 열 패치 → 백필 → NOT NULL 패치 순서다.
- Instagram/YouTube 게시물을 더미 계정으로 새로 자동 가져올 때는 PHP 및 Google Translation 언어 감지의 유효한 결과를 유지하고, 원문이 비었거나 지원 언어를 찾지 못하면 `ko`를 저장한다. 기존 자동 가져오기 중 누락·미지원 코드를 보완하는 `fan-posts:backfill-import-languages --social-only`는 기존대로 `en`을 사용하며 원문과 정상 코드를 보존한다. 수동 팬포스트는 이 규칙으로 변경하지 않는다. 공식 아이돌/그룹 이름을 자동 번역하지 않는다.
- 서비스의 일·주·월 경계는 `Asia/Seoul`이며 원시 DB 타임스탬프와 앱 기본 시간대는 UTC다. KST 반열린 기간을 UTC로 변환해 조회하고 날짜 키·표시 시각은 KST를 사용한다. `BusinessTime` 및 `VisitorStatistics`를 재사용한다. 과거 UTC 날짜 키를 임의로 재해석하거나 중복 보상을 지급하지 않는다.
- UV/PV는 성공한 공개 HTML 탐색만 집계한다. 리디렉션·제외 봇 기록에는 집계 visitor ID가 없다. 새 쿠키 급증 등 기존 자동화 제외 규칙과 파일 캐시, 검증된 ingress 주소만 신뢰하는 프록시 정책을 유지한다. 접속 로그 IP를 보존하고 GeoIP 조회·국가 표시/필터는 사용하지 않는다. 과거 국가 값과 회원 국가·투표 국가 데이터는 보존한다. 과거 집계는 `visitors:rebuild --dry-run`으로 검토한 후에만 변경하며 `--allow-incomplete`에는 명시적 승인이 필요하다.

## 보상형 웹 광고

- Google Ad Manager 보상형 웹 광고 개발은 적격 광고 수요가 확인될 때까지 보류한다. 운영의 `GAM_REWARDED_PRODUCTION_TEST=false`와 `watch_ads` 지급 차단을 유지한다. 기존 관리자 테스트, 로컬 샘플, 광고 단위 및 Heart 설정을 보존한다.
- 실제 지급 전 공식 **웹** SSV로 콜백 발신자, 고유 거래, 서버 발급 참여 ID와 로그인 회원의 연결을 검증한다. GPT 브라우저 이벤트와 모바일 SDK의 SSV 규격을 지급 근거로 사용하지 않는다. 완료한 검증, 운영 미충전 결과 및 재개 절차는 [배포 문서](scripts/deploy/README.md#보상형-웹-광고-보류-및-재개)에 기록한다.

## 스케줄러·스크래핑

- Hostinger Cron은 현재 Laravel checkout에서 매분 `php artisan schedule:run` **한 개**만 등록한다. `routes/console.php`의 분당 6개 명령은 한 프로세스에서 순차 `Artisan::call()`로 실행하며 공통 비중첩 잠금과 각 명령의 ON/OFF·간격·개별 잠금·멱등성을 유지한다. 하나의 실패가 다른 명령을 막지 않는다. 일·주간 일정은 유지한다. 운영 DB 계정은 `max_connections_per_hour=500`; 별도 분당 PHP 프로세스, 중복 Cron 또는 영속 PDO를 추가하지 않는다. Cron 등록 확인은 Hostinger UI에서 수행한다.
- 커뮤니티 Browser 수집은 Node.js 20+, Playwright, 해당 PHP/Scheduler 계정의 Chromium 설치와 `20261128_004_add_scrape_collection_method.sql` 패치가 필요하다. Windows 기본 브라우저는 설치된 Chrome이다. 운영 Node.js는 설치된 것으로 가정하지 않는다. HTTP 수집은 별도 Node가 필요 없다. 자세한 복구 절차는 `docs/PROJECT_RECOVERY.md`에 있다. 외부 접근 통제·CAPTCHA를 우회하지 않는다.

## 배포 권한과 운영 안전장치

- 일반 개발 요청은 commit/push/배포 또는 운영 DB 변경을 허가하지 않는다. **명시적 전체 배포 요청**은 검토된 commit/push·필요한 운영 SQL·서버 배포를 승인한다. `scripts/deploy/README.md`의 실제 명령과 인증 방식을 먼저 확인한다.
- Git, 운영 DB, 서버 SSH는 서로 다른 인증이다. 작동 중인 Git SSH/HTTPS 구성을 유지한다. 운영 DB는 기존 자격 증명과 허용된 직접 연결 또는 검증된 SSH 터널만 사용한다. DB 방화벽/호스트 제한을 완화하지 않는다. SSH는 비밀번호 로그인이 실제 지원될 때만 사용하고 기존 전용 키와 고정 `known_hosts` 경로를 깨뜨리지 않는다. 호스트 키 검증을 끄지 않는다.
- 전체 배포 전 Git 변경·추적/미추적 파일·운영 SHA·패치를 검토하고 비밀값·임시물·미완성 작업·`/docs/`를 제외한다. 운영 DB 수정 전 `D:\backup\idolranking`에 접근 제한된 일관 백업을 만들어 완료와 기본 무결성을 확인한다. 덤프는 Git·공개 경로에 두지 않고 복원 시험을 실제로 수행하지 않았다면 했다고 말하지 않는다.
- 검토된 **미적용** 패치만 기존 러너의 체크섬·이력·잠금으로 순서대로 적용하며 기존 회원, Heart, 투표, 이력, 업로드를 보존한다. 프런트 자산이 바뀌면 로컬에서 빌드하고 Vite `public/build`와 manifest를 맞춰 배포한다. Git은 한국어 commit 메시지로 `origin/main`에 일반 push하고 강제 push하지 않는다. 정확히 push한 SHA만 기존 배포 스크립트로 배포한다. 운영 `.env`, `public_html/index.php`, `.htaccess`, 업로드 및 운영 전용 파일은 보존한다. SHA·앱·영향 화면·자산만 필수 확인한다.
- 인증 실패, 백업 불완전, 파괴적 SQL, 패치 체크섬 불일치, 데이터 손실 위험 또는 배포 실패 시 멈추고 원인을 보고한다. 새 SSH 키/인증 체계/암호화 인프라를 불필요하게 만들지 않는다. 사용자별 로컬 경로는 환경변수에서 유도한다. 배포 결과는 백업 경로, 패치, 빌드, SHA, 배포 상태와 남은 장애를 한국어로 보고한다.

## 완료 보고

작업에 맞게 생성/변경 파일, SQL·설정 변화, 확인 결과와 한계를 간결히 설명한다. 명령 실행이나 운영 배포 여부를 추측하지 않는다.
