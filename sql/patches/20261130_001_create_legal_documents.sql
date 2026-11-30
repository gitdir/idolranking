CREATE TABLE legal_documents (
    document_type VARCHAR(16) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    locale VARCHAR(5) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    content_html LONGTEXT NOT NULL,
    updated_by_member_idx BIGINT UNSIGNED NULL,
    updated_at DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    PRIMARY KEY (document_type, locale),
    KEY idx_legal_documents_updated_by (updated_by_member_idx),
    CONSTRAINT fk_legal_documents_updated_by_member_idx FOREIGN KEY (updated_by_member_idx) REFERENCES members (idx)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
