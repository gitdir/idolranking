CREATE TABLE rewarded_ad_participations (
    idx BIGINT UNSIGNED NOT NULL AUTO_INCREMENT COMMENT '광고 참여 ID',
    member_idx BIGINT UNSIGNED NOT NULL COMMENT '보상 대상 활동 회원 ID',
    actor_member_idx BIGINT UNSIGNED NOT NULL COMMENT '참여를 시작한 실제 작업자 회원 ID',
    token_hash CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL COMMENT '원본 토큰을 저장하지 않는 SHA-256 해시',
    expires_at DATETIME(6) NOT NULL COMMENT 'UTC 기준 참여 만료 시각',
    used_at DATETIME(6) NULL COMMENT 'UTC 기준 지급 또는 취소로 사용 완료한 시각',
    created_at DATETIME(6) NOT NULL COMMENT 'UTC 기준 최초 생성 시각',
    updated_at DATETIME(6) NOT NULL COMMENT 'UTC 기준 마지막 변경 시각',
    PRIMARY KEY (idx),
    UNIQUE KEY uq_rewarded_ad_participations_member_idx (member_idx),
    UNIQUE KEY uq_rewarded_ad_participations_token_hash (token_hash),
    KEY idx_rewarded_ad_participations_actor_member_idx (actor_member_idx),
    CONSTRAINT fk_rewarded_ad_participations_member_idx FOREIGN KEY (member_idx) REFERENCES members (idx),
    CONSTRAINT fk_rewarded_ad_participations_actor_member_idx FOREIGN KEY (actor_member_idx) REFERENCES members (idx)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='회원별 단일 보상형 웹 광고 참여';
