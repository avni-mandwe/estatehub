-- =====================================================================
-- EstateHub - 05_indexes.sql
-- Performance indexes for live search and the report queries.
-- locality_id is already indexed by the InnoDB foreign key
-- (fk_prop_locality), so no extra index is added for it.
-- =====================================================================

-- Search filters: status (from the view), listing type and price range
CREATE INDEX idx_prop_status_type_price ON properties (status, listing_type, price);

-- Search filter: minimum bedrooms within available listings
CREATE INDEX idx_prop_status_bedrooms ON properties (status, bedrooms);

-- Reports: deals filtered by status and date range
CREATE INDEX idx_deal_status_date ON deals (status, deal_date);
