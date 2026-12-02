ALTER TABLE fan_garden_items
    ADD COLUMN sales_limit INT UNSIGNED NOT NULL DEFAULT 0 COMMENT '일반 상품 누적 판매 수량 제한 (0은 무제한)' AFTER heart_price;

ALTER TABLE fan_garden_item_transactions
    ADD KEY ix_fg_tx_item_purchase (item_idx, transaction_type, acquisition_reason);
