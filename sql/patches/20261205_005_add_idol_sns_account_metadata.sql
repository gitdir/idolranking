ALTER TABLE idols
    ADD COLUMN sns_account_metadata TEXT NULL COMMENT 'SNS 계정별 국가 코드와 설명 (NULL 국가는 공통)' AFTER sns_links;
