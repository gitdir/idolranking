-- Existing rows and idx values remain unchanged. Apply once through the SQL patch runner.
ALTER TABLE idol_debuts
    DROP INDEX uq_idol_debuts_idol_country,
    ADD INDEX idx_idol_debuts_idol_country_date (idol_idx, country_code, debut_date);

ALTER TABLE idol_registration_request_debuts
    DROP INDEX uq_idol_request_debuts_request_country,
    ADD INDEX idx_idol_request_debuts_request_country_date (request_idx, country_code, debut_date);
