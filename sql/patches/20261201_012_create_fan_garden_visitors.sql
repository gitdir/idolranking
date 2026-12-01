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
