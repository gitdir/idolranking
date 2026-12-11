CREATE TABLE fan_garden_items (
    idx BIGINT UNSIGNED NOT NULL AUTO_INCREMENT COMMENT '고유 ID',
    item_code VARCHAR(40) NOT NULL COMMENT '상품 코드',
    flower_species_code VARCHAR(32) NULL COMMENT '꽃 아이템의 종 코드',
    flower_color_code VARCHAR(32) NULL COMMENT '꽃 아이템의 색상 코드',
    appearance_weight INT UNSIGNED NOT NULL DEFAULT 100 COMMENT '씨앗 또는 꽃 상품 선택 가중치',
    product_name VARCHAR(200) NULL COMMENT '관리자가 지정한 꽃 상품명',
    category_code VARCHAR(24) NOT NULL COMMENT '저장 카테고리',
    item_type VARCHAR(24) NOT NULL COMMENT '상품 동작 유형',
    image_path VARCHAR(255) NOT NULL COMMENT 'WebP 공개 디스크 상대 경로',
    display_width SMALLINT UNSIGNED NOT NULL COMMENT '논리 너비',
    display_height SMALLINT UNSIGNED NOT NULL COMMENT '논리 높이',
    is_rotatable TINYINT UNSIGNED NOT NULL DEFAULT 0 COMMENT '90도 단위 시계 방향 회전 허용 여부',
    is_flippable TINYINT UNSIGNED NOT NULL DEFAULT 1 COMMENT '좌우 반전 허용 여부',
    is_removable TINYINT UNSIGNED NOT NULL DEFAULT 1 COMMENT '배치 제거 허용 여부',
    is_deletable TINYINT UNSIGNED NOT NULL DEFAULT 1 COMMENT '영구 삭제 허용 여부',
    heart_price BIGINT UNSIGNED NOT NULL DEFAULT 0 COMMENT '하트 가격',
    sales_limit INT UNSIGNED NOT NULL DEFAULT 0 COMMENT '일반 상품 누적 판매 수량 제한 (0은 무제한)',
    duration_days SMALLINT UNSIGNED NULL COMMENT '소유자에게 제공되는 사용 기간',
    is_on_sale TINYINT UNSIGNED NOT NULL DEFAULT 0 COMMENT '판매 여부',
    is_active TINYINT UNSIGNED NOT NULL DEFAULT 1 COMMENT '활성 여부',
    welcome_enabled TINYINT NOT NULL DEFAULT 0,
    welcome_auto_place TINYINT NOT NULL DEFAULT 0,
    is_admin_only TINYINT NOT NULL DEFAULT 0 COMMENT '실제 로그인 관리자 전용 상품 여부',
    sort_order INT UNSIGNED NOT NULL DEFAULT 0 COMMENT '표시 순서',
    created_at DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6) COMMENT '생성 시각',
    updated_at DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6) COMMENT '수정 시각',
    deleted_at DATETIME(6) NULL COMMENT '관리자 상품 삭제 시각',
    PRIMARY KEY (idx),
    UNIQUE KEY uq_fg_item_code (item_code),
    KEY ix_fg_catalog (category_code, is_active, is_on_sale, sort_order)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='정원 상품 목록';

CREATE TABLE fan_garden_item_translations (
    idx BIGINT UNSIGNED NOT NULL AUTO_INCREMENT COMMENT '고유 ID',
    item_idx BIGINT UNSIGNED NOT NULL COMMENT '상품 ID',
    language_code VARCHAR(10) NOT NULL COMMENT '언어 코드',
    name VARCHAR(200) NOT NULL COMMENT '상품명',
    description TEXT NULL COMMENT '설명',
    created_at DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6) COMMENT '생성 시각',
    updated_at DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6) COMMENT '수정 시각',
    PRIMARY KEY (idx),
    UNIQUE KEY uq_fg_item_lang (item_idx, language_code),
    CONSTRAINT fk_fg_item_translations_1 FOREIGN KEY (item_idx) REFERENCES fan_garden_items (idx)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='정원 상품 번역';

CREATE TABLE fan_garden_inventory (
    idx BIGINT UNSIGNED NOT NULL AUTO_INCREMENT COMMENT '고유 ID',
    member_idx BIGINT UNSIGNED NOT NULL COMMENT '불변 소유자 회원 ID',
    item_idx BIGINT UNSIGNED NOT NULL COMMENT '상품 ID',
    acquisition_type VARCHAR(24) NOT NULL COMMENT '획득 유형',
    duration_days SMALLINT UNSIGNED NULL COMMENT '획득 시점 기간 스냅샷',
    acquired_at DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6) COMMENT '획득 시각',
    activated_at DATETIME(6) NULL COMMENT '최초 사용 성공 시각',
    expires_at DATETIME(6) NULL COMMENT '만료 예정 시각',
    expired_at DATETIME(6) NULL COMMENT '만료 처리 시각',
    deleted_at DATETIME(6) NULL COMMENT '영구 삭제 처리 시각',
    PRIMARY KEY (idx),
    KEY ix_fg_inventory_owner (member_idx, deleted_at, expired_at, expires_at),
    KEY ix_fg_inventory_expiry (expired_at, deleted_at, expires_at, idx),
    CONSTRAINT fk_fg_inventory_2 FOREIGN KEY (member_idx) REFERENCES members (idx),
    CONSTRAINT fk_fg_inventory_3 FOREIGN KEY (item_idx) REFERENCES fan_garden_items (idx)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='회원이 소유하는 개별 아이템';

CREATE TABLE fan_gardens (
    idx BIGINT UNSIGNED NOT NULL AUTO_INCREMENT COMMENT '고유 ID',
    member_idx BIGINT UNSIGNED NOT NULL COMMENT '정원 소유자 회원 ID',
    title VARCHAR(50) NULL COMMENT '회원 지정 가든 제목',
    description TEXT NULL COMMENT '회원 지정 가든 소개',
    background_inventory_idx BIGINT UNSIGNED NULL COMMENT '적용된 배경 소유품 ID',
    revision INT UNSIGNED NOT NULL DEFAULT 0 COMMENT '편집 충돌 방지 리비전',
    created_at DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6) COMMENT '생성 시각',
    updated_at DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6) COMMENT '수정 시각',
    PRIMARY KEY (idx),
    UNIQUE KEY uq_fg_garden_owner (member_idx),
    CONSTRAINT fk_fg_gardens_1 FOREIGN KEY (member_idx) REFERENCES members (idx),
    CONSTRAINT fk_fg_gardens_2 FOREIGN KEY (background_inventory_idx) REFERENCES fan_garden_inventory (idx)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='회원당 하나의 정원';

CREATE TABLE fan_garden_growth_images (
    idx BIGINT UNSIGNED NOT NULL AUTO_INCREMENT COMMENT '고유 ID',
    growth_stage SMALLINT UNSIGNED NOT NULL COMMENT '이미지를 적용할 꽃 성장 단계',
    species_code VARCHAR(32) NOT NULL DEFAULT 'product' COMMENT '꽃 종 코드, 1단계 공통 이미지는 빈 값',
    color_code VARCHAR(32) NOT NULL DEFAULT 'product' COMMENT '꽃 색상 코드, 1단계 공통 이미지는 빈 값',
    image_path VARCHAR(255) NOT NULL COMMENT 'WebP 성장 이미지의 공개 상대 경로',
    item_idx BIGINT UNSIGNED NULL COMMENT '꽃 상품 또는 공통 씨앗 ID',
    display_width SMALLINT UNSIGNED NULL COMMENT '단계별 논리 너비',
    display_height SMALLINT UNSIGNED NULL COMMENT '단계별 논리 높이',
    PRIMARY KEY (idx),
    UNIQUE KEY uq_fg_growth_item_stage (item_idx, growth_stage),
    CONSTRAINT fk_fg_growth_item FOREIGN KEY (item_idx) REFERENCES fan_garden_items (idx),
    CONSTRAINT ck_fg_growth_image_stage_variant CHECK (
        (growth_stage = 1 AND species_code = '' AND color_code = '')
        OR (growth_stage BETWEEN 2 AND 7 AND species_code <> '' AND color_code <> '')
    )
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE fan_garden_flowers (
    idx BIGINT UNSIGNED NOT NULL AUTO_INCREMENT COMMENT '고유 ID',
    garden_idx BIGINT UNSIGNED NOT NULL COMMENT '소유 정원 ID',
    idol_idx BIGINT UNSIGNED NOT NULL COMMENT '연결된 아이돌 또는 그룹 ID',
    item_idx BIGINT UNSIGNED NOT NULL COMMENT '꽃 아이템 마스터 ID',
    seed_item_idx BIGINT UNSIGNED NULL COMMENT '심을 때 선택한 씨앗 상품 ID',
    name VARCHAR(100) NOT NULL COMMENT '회원 지정 꽃 이름',
    species_code VARCHAR(32) NOT NULL COMMENT '꽃 종 코드',
    color_code VARCHAR(32) NOT NULL COMMENT '꽃 색상 코드',
    rarity_code VARCHAR(24) NOT NULL COMMENT '희귀도 코드',
    affection INT UNSIGNED NOT NULL DEFAULT 0 COMMENT '꽃 애정도',
    growth_stage SMALLINT UNSIGNED NOT NULL DEFAULT 0 COMMENT '성장 단계',
    planted_at DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6) COMMENT '심은 시각',
    deleted_at DATETIME(6) NULL COMMENT '꽃 삭제 시각',
    replant_vote_baseline BIGINT UNSIGNED NULL COMMENT '꽃 삭제 시 해당 대상 누적 투표량',
    active_idol_idx BIGINT UNSIGNED GENERATED ALWAYS AS (CASE WHEN deleted_at IS NULL THEN idol_idx END) STORED COMMENT '활성 꽃의 대상 중복 방지 키',
    PRIMARY KEY (idx),
    UNIQUE KEY uq_fg_active_flower (garden_idx, active_idol_idx),
    KEY ix_fg_flower_history (garden_idx, idol_idx, deleted_at),
    CONSTRAINT fk_fg_flowers_3 FOREIGN KEY (garden_idx) REFERENCES fan_gardens (idx),
    CONSTRAINT fk_fg_flowers_4 FOREIGN KEY (idol_idx) REFERENCES idols (idx),
    CONSTRAINT fk_fg_flowers_item FOREIGN KEY (item_idx) REFERENCES fan_garden_items (idx),
    CONSTRAINT fk_fg_flowers_seed_item FOREIGN KEY (seed_item_idx) REFERENCES fan_garden_items (idx)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='정원에 심은 꽃과 재심기 이력';

CREATE TABLE fan_garden_seed_flower_weights (
    seed_item_idx BIGINT UNSIGNED NOT NULL COMMENT '씨앗 상품 ID',
    flower_item_idx BIGINT UNSIGNED NOT NULL COMMENT '꽃 상품 ID',
    multiplier DECIMAL(8,3) NOT NULL COMMENT '씨앗별 꽃 가중치 배수',
    PRIMARY KEY (seed_item_idx, flower_item_idx),
    KEY ix_fg_seed_flower_weight_flower (flower_item_idx),
    CONSTRAINT fk_fg_seed_flower_weight_seed FOREIGN KEY (seed_item_idx) REFERENCES fan_garden_items (idx),
    CONSTRAINT fk_fg_seed_flower_weight_flower FOREIGN KEY (flower_item_idx) REFERENCES fan_garden_items (idx),
    CONSTRAINT ck_fg_seed_flower_multiplier CHECK (multiplier >= 0 AND multiplier <> 1)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='기본값 1을 제외한 씨앗별 꽃 가중치 배수';

CREATE TABLE fan_garden_placements (
    idx BIGINT UNSIGNED NOT NULL AUTO_INCREMENT COMMENT '고유 ID',
    garden_idx BIGINT UNSIGNED NOT NULL COMMENT '정원 ID',
    inventory_idx BIGINT UNSIGNED NULL COMMENT '일반 아이템 소유품 ID',
    flower_idx BIGINT UNSIGNED NULL COMMENT '꽃 객체 ID',
    position_x DECIMAL(10,3) NOT NULL COMMENT '하단 중앙 논리 좌표 X',
    position_y DECIMAL(10,3) NOT NULL COMMENT '하단 중앙 논리 좌표 Y',
    flip_x TINYINT UNSIGNED NOT NULL DEFAULT 0 COMMENT '좌우 반전 여부',
    rotation_angle SMALLINT UNSIGNED NOT NULL DEFAULT 0 COMMENT '시계 방향 회전 각도 (0, 90, 180, 270)',
    scale DECIMAL(4,3) NOT NULL DEFAULT 1.000 COMMENT 'placement size ratio',
    z_index SMALLINT UNSIGNED NOT NULL COMMENT '레이어 순서',
    created_at DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6) COMMENT '생성 시각',
    updated_at DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6) COMMENT '수정 시각',
    PRIMARY KEY (idx),
    UNIQUE KEY uq_fg_place_inventory (inventory_idx),
    UNIQUE KEY uq_fg_place_flower (flower_idx),
    KEY ix_fg_place_order (garden_idx, z_index, idx),
    CONSTRAINT fk_fg_placements_3 FOREIGN KEY (garden_idx) REFERENCES fan_gardens (idx),
    CONSTRAINT fk_fg_placements_4 FOREIGN KEY (inventory_idx) REFERENCES fan_garden_inventory (idx),
    CONSTRAINT fk_fg_placements_5 FOREIGN KEY (flower_idx) REFERENCES fan_garden_flowers (idx)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='정원 아이템과 꽃의 유일한 배치';

CREATE TABLE fan_garden_welcome_auto_placements (
    garden_idx BIGINT UNSIGNED NOT NULL,
    item_idx BIGINT UNSIGNED NOT NULL,
    inventory_idx BIGINT UNSIGNED NOT NULL,
    placed_at DATETIME(6) NOT NULL,
    PRIMARY KEY (garden_idx, item_idx),
    UNIQUE KEY uq_fg_welcome_auto_inventory (inventory_idx),
    CONSTRAINT fk_fg_welcome_auto_garden FOREIGN KEY (garden_idx) REFERENCES fan_gardens (idx),
    CONSTRAINT fk_fg_welcome_auto_item FOREIGN KEY (item_idx) REFERENCES fan_garden_items (idx),
    CONSTRAINT fk_fg_welcome_auto_inventory FOREIGN KEY (inventory_idx) REFERENCES fan_garden_inventory (idx)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE fan_garden_item_transactions (
    idx BIGINT UNSIGNED NOT NULL AUTO_INCREMENT COMMENT '고유 ID',
    member_idx BIGINT UNSIGNED NOT NULL COMMENT '소유 회원 ID',
    actor_member_idx BIGINT UNSIGNED NULL COMMENT '실제 작업자 회원 ID',
    item_idx BIGINT UNSIGNED NOT NULL COMMENT '상품 ID',
    inventory_idx BIGINT UNSIGNED NULL COMMENT '소유품 ID',
    transaction_type VARCHAR(24) NOT NULL COMMENT '획득 삭제 만료 등 종류',
    acquisition_reason VARCHAR(40) NULL COMMENT '획득 또는 처리 사유',
    heart_amount BIGINT UNSIGNED NOT NULL DEFAULT 0 COMMENT '연결된 하트 차감량',
    heart_history_idx BIGINT UNSIGNED NULL COMMENT '기존 하트 이력 ID',
    operation_key VARCHAR(191) CHARACTER SET ascii COLLATE ascii_bin NOT NULL COMMENT '멱등성 키',
    created_at DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6) COMMENT '처리 시각',
    PRIMARY KEY (idx),
    UNIQUE KEY uq_fg_tx_operation (operation_key),
    KEY ix_fg_tx_owner (member_idx, idx),
    KEY ix_fg_tx_item_purchase (item_idx, transaction_type, acquisition_reason),
    CONSTRAINT fk_fg_item_transactions_2 FOREIGN KEY (member_idx) REFERENCES members (idx),
    CONSTRAINT fk_fg_item_transactions_3 FOREIGN KEY (actor_member_idx) REFERENCES members (idx),
    CONSTRAINT fk_fg_item_transactions_4 FOREIGN KEY (item_idx) REFERENCES fan_garden_items (idx),
    CONSTRAINT fk_fg_item_transactions_5 FOREIGN KEY (inventory_idx) REFERENCES fan_garden_inventory (idx),
    CONSTRAINT fk_fg_item_transactions_6 FOREIGN KEY (heart_history_idx) REFERENCES heart_histories (idx)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='정원 아이템 감사 이력';

CREATE TABLE fan_garden_item_refunds (
    idx BIGINT UNSIGNED NOT NULL AUTO_INCREMENT COMMENT '고유 ID',
    purchase_transaction_idx BIGINT UNSIGNED NOT NULL COMMENT '원본 구매 거래 ID',
    inventory_idx BIGINT UNSIGNED NOT NULL COMMENT '환불 대상 개별 소유품 ID',
    member_idx BIGINT UNSIGNED NOT NULL COMMENT '환불받은 회원 ID',
    administrator_idx BIGINT UNSIGNED NOT NULL COMMENT '실제 처리 관리자 ID',
    heart_amount BIGINT UNSIGNED NOT NULL COMMENT '원본 결제 Heart 전액',
    heart_history_idx BIGINT UNSIGNED NULL COMMENT '환불 Heart 이력 ID',
    reason VARCHAR(1000) NOT NULL COMMENT '관리자 입력 환불 사유',
    created_at DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6) COMMENT '환불 처리 시각',
    PRIMARY KEY (idx),
    UNIQUE KEY uq_fg_refund_purchase (purchase_transaction_idx),
    UNIQUE KEY uq_fg_refund_inventory (inventory_idx),
    UNIQUE KEY uq_fg_refund_heart_history (heart_history_idx),
    KEY ix_fg_refund_member (member_idx, created_at),
    CONSTRAINT fk_fg_refund_purchase FOREIGN KEY (purchase_transaction_idx) REFERENCES fan_garden_item_transactions (idx),
    CONSTRAINT fk_fg_refund_inventory FOREIGN KEY (inventory_idx) REFERENCES fan_garden_inventory (idx),
    CONSTRAINT fk_fg_refund_member FOREIGN KEY (member_idx) REFERENCES members (idx),
    CONSTRAINT fk_fg_refund_admin FOREIGN KEY (administrator_idx) REFERENCES members (idx),
    CONSTRAINT fk_fg_refund_heart FOREIGN KEY (heart_history_idx) REFERENCES heart_histories (idx)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='원본 구매별 단 한 번의 팬 가든 환불 이력';


CREATE TABLE fan_garden_gifts (
    idx BIGINT UNSIGNED NOT NULL AUTO_INCREMENT COMMENT '고유 ID',
    sender_member_idx BIGINT UNSIGNED NOT NULL COMMENT '보낸 회원 ID',
    recipient_member_idx BIGINT UNSIGNED NOT NULL COMMENT '받는 회원 ID',
    item_idx BIGINT UNSIGNED NOT NULL COMMENT '구매 상품 ID',
    heart_price BIGINT UNSIGNED NOT NULL COMMENT '구매 가격 스냅샷',
    duration_days SMALLINT UNSIGNED NULL COMMENT '구매 기간 스냅샷',
    status VARCHAR(24) NOT NULL DEFAULT 'pending' COMMENT '선물 상태',
    heart_history_idx BIGINT UNSIGNED NULL COMMENT '하트 차감 이력 ID',
    inventory_idx BIGINT UNSIGNED NULL COMMENT '수령자에게 생성한 소유품 ID',
    operation_key VARCHAR(191) CHARACTER SET ascii COLLATE ascii_bin NOT NULL COMMENT '선물 중복 방지 키',
    sent_at DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6) COMMENT '발송 시각',
    claimed_at DATETIME(6) NULL COMMENT '수령 시각',
    PRIMARY KEY (idx),
    UNIQUE KEY uq_fg_gift_inventory (inventory_idx),
    UNIQUE KEY uq_fg_gift_operation (operation_key),
    KEY ix_fg_gift_recipient (recipient_member_idx, status, sent_at),
    CONSTRAINT fk_fg_gifts_3 FOREIGN KEY (sender_member_idx) REFERENCES members (idx),
    CONSTRAINT fk_fg_gifts_4 FOREIGN KEY (recipient_member_idx) REFERENCES members (idx),
    CONSTRAINT fk_fg_gifts_5 FOREIGN KEY (item_idx) REFERENCES fan_garden_items (idx),
    CONSTRAINT fk_fg_gifts_6 FOREIGN KEY (heart_history_idx) REFERENCES heart_histories (idx),
    CONSTRAINT fk_fg_gifts_7 FOREIGN KEY (inventory_idx) REFERENCES fan_garden_inventory (idx)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='상점 선물과 수령 이력';

CREATE TABLE fan_garden_guestbook_entries (
    idx BIGINT UNSIGNED NOT NULL AUTO_INCREMENT COMMENT '방명록 글 ID',
    owner_member_idx BIGINT UNSIGNED NOT NULL COMMENT '정원 소유 회원 ID',
    author_member_idx BIGINT UNSIGNED NOT NULL COMMENT '작성 회원 ID',
    body VARCHAR(1000) NOT NULL COMMENT '방명록 본문',
    created_at DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6) COMMENT '작성 시각',
    deleted_at DATETIME(6) NULL COMMENT '삭제 시각',
    PRIMARY KEY (idx),
    KEY ix_fg_guestbook_owner (owner_member_idx, deleted_at, created_at, idx),
    KEY ix_fg_guestbook_author (author_member_idx),
    CONSTRAINT fk_fg_guestbook_owner FOREIGN KEY (owner_member_idx) REFERENCES members (idx),
    CONSTRAINT fk_fg_guestbook_author FOREIGN KEY (author_member_idx) REFERENCES members (idx)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='팬 가든 방명록';

CREATE TABLE fan_garden_guestbook_reports (
    entry_idx BIGINT UNSIGNED NOT NULL COMMENT '신고한 방명록 글 ID',
    reporter_member_idx BIGINT UNSIGNED NOT NULL COMMENT '신고 회원 ID',
    reason VARCHAR(32) NOT NULL COMMENT '신고 사유 코드',
    details VARCHAR(2000) NULL COMMENT '신고 상세 내용',
    created_at DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6) COMMENT '신고 시각',
    PRIMARY KEY (entry_idx, reporter_member_idx),
    KEY ix_fg_guestbook_report_member (reporter_member_idx),
    CONSTRAINT fk_fg_guestbook_report_entry FOREIGN KEY (entry_idx) REFERENCES fan_garden_guestbook_entries (idx),
    CONSTRAINT fk_fg_guestbook_report_member FOREIGN KEY (reporter_member_idx) REFERENCES members (idx)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='팬 가든 방명록 신고';

CREATE TABLE fan_garden_visitors (
    idx BIGINT UNSIGNED NOT NULL AUTO_INCREMENT COMMENT '방문 기록 ID',
    garden_idx BIGINT UNSIGNED NOT NULL COMMENT '방문한 정원 ID',
    visitor_member_idx BIGINT UNSIGNED NOT NULL COMMENT '방문 회원 ID',
    last_visited_at DATETIME(6) NOT NULL COMMENT '마지막 방문 시각',
    PRIMARY KEY (idx),
    UNIQUE KEY uq_fg_visitor_pair (garden_idx, visitor_member_idx),
    KEY ix_fg_visitor_recent (garden_idx, last_visited_at, idx),
    KEY ix_fg_visitor_member (visitor_member_idx),
    CONSTRAINT fk_fg_visitor_garden FOREIGN KEY (garden_idx) REFERENCES fan_gardens (idx),
    CONSTRAINT fk_fg_visitor_member FOREIGN KEY (visitor_member_idx) REFERENCES members (idx)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='팬 가든 최근 방문자';
