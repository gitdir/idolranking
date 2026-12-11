ALTER TABLE quizzes
    ADD COLUMN language_code VARCHAR(10) CHARACTER SET ascii COLLATE ascii_bin NULL
    COMMENT '퀴즈 최초 등록 시 사용한 원문 언어 코드; 기존 퀴즈는 NULL' AFTER title;
