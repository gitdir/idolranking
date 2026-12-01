# 팬 가든 DB 구조

신규 스키마 원본은 [fan_garden.sql](../sql/schema/fan_garden.sql), 기존 DB용은 [순방향 패치](../sql/patches/20261201_002_create_fan_garden.sql)다. MySQL 8.4와 MariaDB 11.8을 대상으로 하며, 두 전체 스키마에도 같은 정의를 포함한다. 모든 PK는 BIGINT UNSIGNED AUTO_INCREMENT인 idx다. SQL의 한국어 주석에 각 열의 뜻을 기록했다.

```mermaid
erDiagram
    members ||--o| fan_gardens : 소유
    members ||--o{ fan_garden_inventory : 소유
    fan_garden_items ||--o{ fan_garden_item_translations : 번역
    fan_garden_items ||--o{ fan_garden_inventory : 상품
    fan_garden_inventory o|--o{ fan_gardens : 배경
    fan_gardens ||--o{ fan_garden_flowers : 꽃
    idols ||--o{ fan_garden_flowers : 연결
    fan_garden_inventory o|--o| fan_garden_flowers : 화분
    fan_gardens ||--o{ fan_garden_placements : 배치
    fan_garden_inventory o|--o| fan_garden_placements : 소유품
    fan_garden_flowers o|--o| fan_garden_placements : 꽃
    fan_garden_inventory o|--o{ fan_garden_item_transactions : 처리
    heart_histories o|--o{ fan_garden_item_transactions : 차감
    members ||--o{ fan_garden_gifts : 발송
    members ||--o{ fan_garden_gifts : 수령
    fan_garden_items ||--o{ fan_garden_gifts : 상품
    fan_garden_inventory o|--o| fan_garden_gifts : 수령품
```

## 테이블 및 핵심 인덱스

| 테이블 | 데이터와 관계 | UNIQUE 및 조회 인덱스 |
|---|---|---|
| `fan_gardens` | 회원과 적용 배경 FK, INT UNSIGNED 리비전, 생성·수정 시각 | 회원 UNIQUE |
| `fan_garden_items` | 상품·카테고리·동작 코드, VARCHAR(255) 상대 경로, SMALLINT UNSIGNED 논리 너비·높이와 기간, BIGINT UNSIGNED 하트 가격, 판매·활성 상태, 순서, 시각 | 상품 코드 UNIQUE, 카테고리·활성·판매·순서 |
| `fan_garden_item_translations` | 상품 FK, 언어 코드, 이름·설명, 시각 | 상품·언어 UNIQUE |
| `fan_garden_inventory` | 회원·상품 FK, 획득 종류, 기간 스냅샷과 획득·활성·만료·삭제 시각 | 회원과 사용 가능 상태, 아직 처리하지 않은 만료 시각 |
| `fan_garden_flowers` | 정원·아이돌·선택 화분 FK, 이름·종·색·희귀도·단계, 심기·삭제 시각, BIGINT UNSIGNED 삭제 기준 투표량 | 정원·활성 대상과 화분 UNIQUE, 정원·대상·삭제 이력 |
| `fan_garden_placements` | 정원, 소유품 또는 꽃 FK, DECIMAL(10,3) 하단 중앙 좌표, 좌우 반전, 레이어, 시각 | 소유품 UNIQUE, 꽃 UNIQUE, 정원·레이어·ID |
| `fan_garden_item_transactions` | 소유자·실제 작업자·상품·소유품·기존 하트 이력 FK, 처리 유형·사유, 하트 금액과 시각 | 멱등성 키 UNIQUE, 회원·ID |
| `fan_garden_gifts` | 발송인·수신인·상품·기존 하트 이력·수령 소유품 FK, 가격·기간 스냅샷, 상태와 시각 | 수령품과 멱등성 키 UNIQUE, 수신인·상태·발송 시각 |

외래 키 삭제 전파를 사용하지 않는다. 소유자는 소유품의 회원 FK, 꽃 소유자는 정원의 회원 FK에서 확인한다. 배치에는 일반 소유품 FK 또는 꽃 FK 하나만 지정하도록 저장 시 검증한다. 장착 화분은 일반 배치에도 중복 추가할 수 없다. 기존 소유품의 상품이 비활성화되거나 판매가 끝나도 소유권과 사용 기간을 유지한다.

## 편집과 만료

[회전 패치](../sql/patches/20261201_003_add_fan_garden_item_rotation.sql)는 상품에 `is_rotatable TINYINT UNSIGNED`, 배치에 `rotation_angle SMALLINT UNSIGNED`를 추가한다. 두 열 모두 NOT NULL이며 기본값은 0이다. 서버는 0°, 90°, 180°, 270°만 허용하고, 비회전 상품과 꽃·장착 화분에는 0°만 허용한다. 기존 DB는 팬 가든 생성 패치 이후에 회전 패치를 적용한다.

자세한 UI·좌표와 권한은 [편집 정책](fan-garden-editor.md)을 따른다. 저장은 회원과 정원 순서로 행을 잠그고 리비전, 소유자, 삭제 여부, 만료 시각, 상품 종류와 논리 경계를 검증한다. 누락된 일반 배치는 제거하고, 유지한 배치 레코드는 갱신한다. 영구 삭제는 소유품에 삭제 시각과 감사 이력을 남긴다. 관리자 행동은 실제 계정의 `actor_member_idx`를 기록한다. 하트 차감·환불은 발생하지 않는다.

기간은 획득 시 스냅샷을 저장한다. NULL은 영구이며, 기간제 배치 또는 배경은 최초 유효 저장에서만 활성·만료 시각을 기록한다. 제거·교체·재배치로 타이머는 초기화되지 않는다. 소모품·비배치 아이템의 활성 기준은 해당 기능 설계 때 별도로 확정한다.

읽기와 저장에서 만료를 즉시 적용한다. 기존 분당 스케줄러의 동일 PHP 프로세스에서 최대 100개씩 처리하며 회원별 잠금으로 저장과 경쟁하지 않는다. 만료 시 일반 배치를 제거하고, 적용 배경은 기본 잔디로, 장착 화분은 기본 화분으로 돌아간다. 꽃의 배치 ID·좌표·고유 속성과 각 소유품·선물·하트 이력은 보존한다. 만료 이력의 고유 키와 잠금으로 중복 처리를 막는다.

## 향후 운영 기능

- 상품은 관리자 등록에서 이미지·다국어 이름과 설명·표시 크기·가격·기간·판매·활성·순서를 관리한다. 등록 UI와 구매 기능은 개발하지 않았다. 자산 규칙은 [자산 관리 정책](fan-garden-assets.md)을 따른다.
- 본인 구매는 하트 차감과 소유품 생성을 한 트랜잭션으로 처리한다. 선물은 상점에서 새 상품을 구매할 때 수신자를 먼저 선택하고 Gift Box에 보내며, 수령 때 수신자의 소유품을 한 번만 생성한다. 발송인 소유품을 만들거나 기존 소유품을 선물·양도·거래·재판매하지 않는다. 기존 하트 이력과 멱등성 키를 재사용한다. 선물 기록은 Gift Box에서 관리하며 공개 활동에 중복 표시하지 않는다.
- 일반 회원은 누적 출석 100일 후 정원을 편집할 수 있다. 꽃은 대상별 누적 투표 하트 10,000개부터 심을 수 있고 활성화 전 투표도 포함한다. 최대 세 꽃을 두며 같은 대상에는 활성 꽃 하나만 허용한다. 삭제 시점까지의 대상별 누적 투표를 기록하고, 재심기에는 삭제 뒤 추가 10,000개가 필요하다.
- 향후 심기는 다섯 종·다섯 색상의 무작위 획득 정책을 사용한다. 희귀 꽃은 직접 판매하지 않으며 확정 전 확률을 부여하지 않는다. 이름·변경은 금지어 서버 검증과 두 줄 표시를 적용한다. 실제 연결 대상 투표가 애정도에 반영되며 구매는 애정도에 영향을 주지 않는다. 물·영양제는 향후 보조 기능이다. 통화는 기존 하트만 사용한다.
- 새 심기, 성장 계산, 이름 변경, 구매, 선물 수령, 다른 회원 정원 방문, 랜덤 방문, 방명록 저장, 최근 방문·활동 저장은 후속 범위다. 일반 공개 회원별 URL을 추가하지 않는다.

## 통합 애정도

회원·아이돌 또는 그룹별 애정도의 원본은 실제 투표의 하트 정수다. 기존 상위 투표 목록의 대상별 합계를 재사용하고, 마지막으로 삭제한 꽃의 `replant_vote_baseline`을 빼서 현재 주기에 해당하는 정수 하트를 구한다. 첫 심기 전 기준은 0이다. 화면에서는 100하트를 1%로 변환한다. 100%는 심기 최소 자격이며 숫자의 상한은 없다. 진행 막대만 100%까지 채운다.

심기로 애정도를 차감하거나 초기화하지 않는다. 미래 성장 단계도 동일한 하트 정수와 별도로 정의할 단계 기준을 사용한다. 최종 단계 이후에도 애정도는 누적되며 시각적 크기는 저장된 논리 치수를 유지한다. 이전 미리보기의 `fan_garden_flowers.affection` 값은 기존 데이터 보존을 위해 유지하고 현재 계산이나 성장의 원본으로 사용하지 않는다. 별도 EXP, 추가 누적 열, 패치는 필요하지 않다.

저장으로 꽃 삭제가 성공하면 해당 대상의 누적 투표 합계를 삭제 기록에 남겨 애정도를 0%로 되돌린다. 삭제 기준점은 삭제 시각과 꽃 ID로 결정하고, 이후 투표만 새 주기에 반영한다. 같은 대상에 10,000하트를 다시 투표하면 심기 기준을 충족한다. 다른 대상과 출석 자격은 그대로다.

직접 투표와 더미 자동 투표, 꽃 삭제 모두 같은 회원 행을 먼저 잠근다. 삭제 전에 커밋된 투표는 기준점에, 삭제 뒤 커밋된 투표는 새 주기에 포함된다. 꽃 삭제와 기준점 저장은 정원 저장 트랜잭션을 공유하므로 취소나 실패에는 적용되지 않는다. 정원 기준점은 투표 원본·누적 합계·월별/국가별 랭킹·Top Voters·하트 잔액과 이력에 영향을 주지 않는다.

## 배포와 복구

기존 DB는 스키마와 이력을 확인하고 검증한 백업을 만든 뒤 새 패치 한 건만 적용한다. SHA-256과 적용 이력을 확인하고 부분 실패 시 실제 스키마부터 조사한다. 신규 DB는 전체 기준 스키마를 사용한다. 운영 코드 롤아웃 전에 패치를 검증하고, 앱의 공개 업로드와 환경 설정을 보존한다. `storage/app/public/fan-garden/` 미디어는 SQL과 같은 복구 시점의 보관 자료에 연결하고, 복원 후 상대 경로와 응답을 확인한다.
