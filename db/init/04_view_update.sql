-- =====================================================================
-- EstateHub - 04_view_update.sql
-- Recreates v_available_properties with every existing column plus:
--   cover_image_path (cover image, else first image)
--   latitude, longitude
--   agent_name
-- Owner contact details are still not exposed.
-- =====================================================================

CREATE OR REPLACE VIEW v_available_properties AS
SELECT p.property_id,
       p.title,
       p.area_sqft,
       p.bedrooms,
       p.price,
       p.listing_type,
       p.created_at,
       p.agent_id,
       t.type_id,
       t.type_name,
       l.locality_id,
       l.locality_name,
       l.pincode,
       c.city_id,
       c.city_name,
       c.state,
       COALESCE(
           (SELECT pi.file_path
              FROM property_images pi
             WHERE pi.property_id = p.property_id
             ORDER BY pi.is_cover DESC, pi.image_id ASC
             LIMIT 1),
           'assets/img/sample-sale.svg'
       ) AS cover_image_path,
       p.latitude,
       p.longitude,
       u.name AS agent_name
FROM properties p
JOIN property_types t ON t.type_id = p.type_id
JOIN localities l     ON l.locality_id = p.locality_id
JOIN pincodes pc      ON pc.pincode = l.pincode
JOIN cities c         ON c.city_id = pc.city_id
LEFT JOIN agents a    ON a.agent_id = p.agent_id
LEFT JOIN users u     ON u.user_id = a.user_id
WHERE p.status = 'Available';
