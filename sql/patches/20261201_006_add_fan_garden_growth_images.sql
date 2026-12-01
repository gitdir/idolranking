CREATE TABLE IF NOT EXISTS fan_garden_growth_images (
    growth_stage SMALLINT UNSIGNED NOT NULL COMMENT '이미지를 적용할 꽃 성장 단계',
    species_code VARCHAR(32) NOT NULL COMMENT '꽃 종 코드, 1단계 공통 이미지는 빈 값',
    color_code VARCHAR(32) NOT NULL COMMENT '꽃 색상 코드, 1단계 공통 이미지는 빈 값',
    image_path VARCHAR(255) NOT NULL COMMENT '성장 이미지의 공개 상대 경로',
    PRIMARY KEY (growth_stage, species_code, color_code),
    CONSTRAINT ck_fg_growth_image_variant CHECK (
        (growth_stage = 1 AND species_code = '' AND color_code = '')
        OR (growth_stage BETWEEN 2 AND 6 AND species_code <> '' AND color_code <> '')
    )
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO fan_garden_growth_images (growth_stage, species_code, color_code, image_path)
VALUES (1, '', '', 'images/fan-garden/step1.png')
ON DUPLICATE KEY UPDATE growth_stage = fan_garden_growth_images.growth_stage;
