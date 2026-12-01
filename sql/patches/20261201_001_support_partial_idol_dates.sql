ALTER TABLE idols
    MODIFY COLUMN birth_date VARCHAR(10) DEFAULT NULL COMMENT '개인 생년월일 (YYYY, YYYY-MM, YYYY-MM-DD), 그룹은 NULL';

ALTER TABLE idol_debuts
    MODIFY COLUMN debut_date VARCHAR(10) NOT NULL COMMENT '국가별 데뷔일 (YYYY, YYYY-MM, YYYY-MM-DD)';

ALTER TABLE idol_registration_requests
    MODIFY COLUMN birth_date VARCHAR(10) DEFAULT NULL COMMENT '개인 생년월일 (YYYY, YYYY-MM, YYYY-MM-DD), 그룹은 NULL';

ALTER TABLE idol_registration_request_debuts
    MODIFY COLUMN debut_date VARCHAR(10) NOT NULL COMMENT '국가별 데뷔일 (YYYY, YYYY-MM, YYYY-MM-DD)';
