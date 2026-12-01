ALTER TABLE fan_gardens
    ADD COLUMN title VARCHAR(50) NULL COMMENT '회원 지정 가든 제목' AFTER member_idx;
