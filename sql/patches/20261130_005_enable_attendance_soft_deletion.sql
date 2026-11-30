-- Allow exact Heart reversals to take balances below zero.
-- Verify existing values fit in signed BIGINT before applying to a live database.
ALTER TABLE members
    MODIFY COLUMN heart_balance BIGINT NOT NULL DEFAULT 0 COMMENT '현재 하트 잔액; 하트 이력 합계와 일치해야 함';

ALTER TABLE heart_histories
    MODIFY COLUMN balance_after BIGINT NOT NULL COMMENT '해당 처리 직후 잔액';

-- Add the column last so deploys can keep deletion disabled until the balance changes are in place.
ALTER TABLE daily_check_ins
    ADD COLUMN deleted_at DATETIME(6) NULL COMMENT '관리자 삭제 시각' AFTER updated_at;
