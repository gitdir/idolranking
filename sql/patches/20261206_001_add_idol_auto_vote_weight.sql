ALTER TABLE idols
    ADD COLUMN auto_vote_weight TINYINT UNSIGNED NOT NULL DEFAULT 0
    COMMENT '아이돌·그룹 자동투표 대상 선택 가중치(0~5, 실제 추첨 가중치는 값+1)'
    AFTER status;
