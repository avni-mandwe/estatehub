-- =====================================================================
-- EstateHub - 03_map_columns.sql
-- Adds optional map coordinates to properties and fills the 12 seeded
-- listings with approximate locality coordinates.
-- Apply to the running database. 01_schema.sql and 02_seed.sql stay untouched.
-- =====================================================================

ALTER TABLE properties
    ADD COLUMN latitude  DECIMAL(9,6) NULL AFTER locality_id,
    ADD COLUMN longitude DECIMAL(9,6) NULL AFTER latitude;

-- Indore
UPDATE properties SET latitude = 22.753300, longitude = 75.893700 WHERE property_id = 1;  -- Vijay Nagar
UPDATE properties SET latitude = 22.724400, longitude = 75.883600 WHERE property_id = 2;  -- Palasia
UPDATE properties SET latitude = 22.630000, longitude = 75.810000 WHERE property_id = 3;  -- Rau
UPDATE properties SET latitude = 22.690000, longitude = 75.860000 WHERE property_id = 11; -- Bhawarkuan

-- Bhopal
UPDATE properties SET latitude = 23.220000, longitude = 77.430000 WHERE property_id = 4;  -- Arera Colony
UPDATE properties SET latitude = 23.180000, longitude = 77.440000 WHERE property_id = 5;  -- Kolar Road
UPDATE properties SET latitude = 23.235000, longitude = 77.435000 WHERE property_id = 12; -- MP Nagar

-- Pune
UPDATE properties SET latitude = 18.507400, longitude = 73.807700 WHERE property_id = 6;  -- Kothrud
UPDATE properties SET latitude = 18.559000, longitude = 73.786800 WHERE property_id = 7;  -- Baner
UPDATE properties SET latitude = 18.591300, longitude = 73.738900 WHERE property_id = 9;  -- Hinjewadi

-- Jaipur
UPDATE properties SET latitude = 26.912400, longitude = 75.740000 WHERE property_id = 8;  -- Vaishali Nagar
UPDATE properties SET latitude = 26.853000, longitude = 75.806000 WHERE property_id = 10; -- Malviya Nagar
