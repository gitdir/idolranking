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
