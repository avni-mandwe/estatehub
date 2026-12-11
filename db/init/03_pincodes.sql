-- =====================================================================
-- EstateHub - 03_pincodes.sql
-- Normalizes pincode -> city_id out of localities into pincodes (3NF),
-- matching EstateHub_ER_FD_DB_Diagrams_Corrected.pdf.
-- =====================================================================

SET NAMES utf8mb4;

CREATE TABLE IF NOT EXISTS pincodes (
    pincode  CHAR(6)      NOT NULL,
    city_id  INT UNSIGNED NOT NULL,
    PRIMARY KEY (pincode),
    KEY idx_pincodes_city (city_id),
    CONSTRAINT fk_pincodes_city FOREIGN KEY (city_id)
        REFERENCES cities (city_id) ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT chk_pincodes_format CHECK (pincode REGEXP '^[0-9]{6}$')
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

INSERT IGNORE INTO pincodes (pincode, city_id)
SELECT DISTINCT pincode, city_id
FROM localities;

ALTER TABLE localities
    DROP FOREIGN KEY fk_localities_city,
    DROP INDEX idx_localities_city,
    DROP COLUMN city_id,
    DROP CHECK chk_pincode,
    ADD KEY idx_localities_pincode (pincode),
    ADD CONSTRAINT fk_localities_pincode FOREIGN KEY (pincode)
        REFERENCES pincodes (pincode) ON DELETE RESTRICT ON UPDATE CASCADE;

CREATE OR REPLACE VIEW v_available_properties AS
SELECT p.property_id, p.title, p.area_sqft, p.bedrooms, p.price, p.listing_type,
       p.created_at, p.agent_id,
       t.type_id, t.type_name,
       l.locality_id, l.locality_name, l.pincode,
       c.city_id, c.city_name, c.state
FROM properties p
JOIN property_types t ON t.type_id = p.type_id
JOIN localities l     ON l.locality_id = p.locality_id
JOIN pincodes pc      ON pc.pincode = l.pincode
JOIN cities c         ON c.city_id = pc.city_id
WHERE p.status = 'Available';
