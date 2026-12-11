-- =====================================================================
-- EstateHub - 02_seed.sql  (sample data)
-- Demo password for EVERY user: Password@123
-- Runs after 01_schema.sql (file names are executed in alphabetical order)
-- =====================================================================

SET NAMES utf8mb4;

-- ---------------------------------------------------------------------
-- users: 1 Admin, 3 Owners, 3 Agents, 4 Clients  (password: Password@123)
-- ---------------------------------------------------------------------
INSERT INTO users (user_id, name, email, password_hash, phone, role) VALUES
(1,  'Admin EstateHub',  'admin@estatehub.test',   '$2y$10$xQSUpfmQLOfo2gbx8yJIjuYxeLbmQEgHggYuzUNed4om05R39xpTO', '9000000001', 'Admin'),
(2,  'Ramesh Verma',     'owner1@estatehub.test',  '$2y$10$xQSUpfmQLOfo2gbx8yJIjuYxeLbmQEgHggYuzUNed4om05R39xpTO', '9000000002', 'Owner'),
(3,  'Sunita Joshi',     'owner2@estatehub.test',  '$2y$10$xQSUpfmQLOfo2gbx8yJIjuYxeLbmQEgHggYuzUNed4om05R39xpTO', '9000000003', 'Owner'),
(4,  'Anil Kapoor',      'owner3@estatehub.test',  '$2y$10$xQSUpfmQLOfo2gbx8yJIjuYxeLbmQEgHggYuzUNed4om05R39xpTO', '9000000004', 'Owner'),
(5,  'Avni Mandwe',      'agent1@estatehub.test',  '$2y$10$xQSUpfmQLOfo2gbx8yJIjuYxeLbmQEgHggYuzUNed4om05R39xpTO', '9000000005', 'Agent'),
(6,  'Rohit Sharma',     'agent2@estatehub.test',  '$2y$10$xQSUpfmQLOfo2gbx8yJIjuYxeLbmQEgHggYuzUNed4om05R39xpTO', '9000000006', 'Agent'),
(7,  'Neha Patel',       'agent3@estatehub.test',  '$2y$10$xQSUpfmQLOfo2gbx8yJIjuYxeLbmQEgHggYuzUNed4om05R39xpTO', '9000000007', 'Agent'),
(8,  'Bhavya Rathore',   'client1@estatehub.test', '$2y$10$xQSUpfmQLOfo2gbx8yJIjuYxeLbmQEgHggYuzUNed4om05R39xpTO', '9000000008', 'Client'),
(9,  'Karan Mehta',      'client2@estatehub.test', '$2y$10$xQSUpfmQLOfo2gbx8yJIjuYxeLbmQEgHggYuzUNed4om05R39xpTO', '9000000009', 'Client'),
(10, 'Pooja Singh',      'client3@estatehub.test', '$2y$10$xQSUpfmQLOfo2gbx8yJIjuYxeLbmQEgHggYuzUNed4om05R39xpTO', '9000000010', 'Client'),
(11, 'Vikram Rao',       'client4@estatehub.test', '$2y$10$xQSUpfmQLOfo2gbx8yJIjuYxeLbmQEgHggYuzUNed4om05R39xpTO', '9000000011', 'Client');

INSERT INTO owners (owner_id, user_id, address) VALUES
(1, 2, '12 Race Course Road, Indore'),
(2, 3, '45 Arera Hills, Bhopal'),
(3, 4, '8 Civil Lines, Jaipur');

INSERT INTO agents (agent_id, user_id, license_no, commission_rate, agency_name) VALUES
(1, 5, 'MP-RERA-A-1001', 2.00, 'EstateHub Realty'),
(2, 6, 'MP-RERA-A-1002', 2.00, 'EstateHub Realty'),
(3, 7, 'MH-RERA-A-2003', 2.50, 'EstateHub Realty');

INSERT INTO clients (client_id, user_id, preferred_budget) VALUES
(1, 8,  6000000.00),
(2, 9,    30000.00),
(3, 10, 8000000.00),
(4, 11, 12000000.00);

-- ---------------------------------------------------------------------
-- master data
-- ---------------------------------------------------------------------
INSERT INTO cities (city_id, city_name, state) VALUES
(1, 'Indore', 'Madhya Pradesh'),
(2, 'Bhopal', 'Madhya Pradesh'),
(3, 'Pune',   'Maharashtra'),
(4, 'Jaipur', 'Rajasthan');

INSERT INTO localities (locality_id, locality_name, pincode, city_id) VALUES
(1,  'Vijay Nagar',    '452010', 1),
(2,  'Palasia',        '452001', 1),
(3,  'Rau',            '453331', 1),
(4,  'Bhawarkuan',     '452001', 1),
(5,  'Arera Colony',   '462016', 2),
(6,  'MP Nagar',       '462011', 2),
(7,  'Kolar Road',     '462042', 2),
(8,  'Kothrud',        '411038', 3),
(9,  'Baner',          '411045', 3),
(10, 'Hinjewadi',      '411057', 3),
(11, 'Vaishali Nagar', '302021', 4),
(12, 'Malviya Nagar',  '302017', 4);

INSERT INTO property_types (type_id, type_name) VALUES
(1, 'Flat'), (2, 'Villa'), (3, 'Plot'), (4, 'Shop'), (5, 'Office'), (6, 'Row House');

INSERT INTO amenities (amenity_id, amenity_name) VALUES
(1, 'Parking'), (2, 'Lift'), (3, 'Swimming Pool'), (4, 'Gym'),
(5, 'Garden'),  (6, 'Security'), (7, 'Power Backup'), (8, 'Club House');

-- ---------------------------------------------------------------------
-- properties (12): mix of Pending / Available / Booked; deals follow below
-- Property 1 is inserted at 8,800,000 and its price changes later so the
-- audit_log (and the price-history chart) has data.
-- ---------------------------------------------------------------------
INSERT INTO properties
(property_id, owner_id, agent_id, type_id, locality_id, title, description, area_sqft, bedrooms, price, listing_type, status) VALUES
(1,  1, 1,    1, 1,  '3 BHK Flat in Vijay Nagar',      'Spacious corner flat close to the main road and malls.',        1450, 3,  8800000.00, 'Sale', 'Available'),
(2,  1, 1,    1, 2,  '2 BHK Flat for Rent in Palasia', 'Semi-furnished flat in a quiet society.',                        980, 2,    22000.00, 'Rent', 'Available'),
(3,  1, 2,    2, 3,  '4 BHK Villa in Rau',             'Independent villa with private garden and parking for two cars.',2800, 4, 15000000.00, 'Sale', 'Available'),
(4,  2, 2,    1, 5,  '3 BHK Flat in Arera Colony',     'Well-connected flat near parks and schools.',                    1200, 3,  5000000.00, 'Sale', 'Available'),
(5,  2, 2,    6, 7,  '3 BHK Row House in Kolar Road',  'Gated community row house with club house access.',              1600, 3,  6200000.00, 'Sale', 'Available'),
(6,  2, 3,    1, 8,  '2 BHK Flat for Rent in Kothrud', 'Bright flat near the university road.',                          1100, 2,    28000.00, 'Rent', 'Available'),
(7,  2, NULL, 1, 9,  '3 BHK Flat in Baner',            'New project near the Baner-Pashan link road.',                   1350, 3, 11000000.00, 'Sale', 'Pending'),
(8,  3, 3,    4, 11, 'Ground Floor Shop in Vaishali Nagar', 'High footfall main-road shop.',                              450, 0,  7500000.00, 'Sale', 'Available'),
(9,  3, 3,    5, 10, 'Office Space in Hinjewadi',      'Open-plan office in an IT park, 24x7 access.',                   1800, 0,    85000.00, 'Rent', 'Available'),
(10, 3, 2,    3, 12, 'Residential Plot in Malviya Nagar', 'East-facing plot in a developed colony.',                     2400, 0,  9600000.00, 'Sale', 'Available'),
(11, 1, NULL, 1, 4,  '1 BHK Flat for Rent in Bhawarkuan', 'Compact flat near coaching institutes.',                       750, 1,    12000.00, 'Rent', 'Pending'),
(12, 3, 2,    2, 6,  '5 BHK Villa in MP Nagar',        'Luxury villa, token amount already received.',                   3200, 5, 24000000.00, 'Sale', 'Booked');

-- images: place matching photos in app/src/assets/img/seed/ (p01.jpg ... p12.jpg)
INSERT INTO property_images (property_id, file_name, file_path, is_cover) VALUES
(1,  'p01.jpg', 'assets/img/seed/p01.jpg', 1),
(2,  'p02.jpg', 'assets/img/seed/p02.jpg', 1),
(3,  'p03.jpg', 'assets/img/seed/p03.jpg', 1),
(4,  'p04.jpg', 'assets/img/seed/p04.jpg', 1),
(5,  'p05.jpg', 'assets/img/seed/p05.jpg', 1),
(6,  'p06.jpg', 'assets/img/seed/p06.jpg', 1),
(7,  'p07.jpg', 'assets/img/seed/p07.jpg', 1),
(8,  'p08.jpg', 'assets/img/seed/p08.jpg', 1),
(9,  'p09.jpg', 'assets/img/seed/p09.jpg', 1),
(10, 'p10.jpg', 'assets/img/seed/p10.jpg', 1),
(11, 'p11.jpg', 'assets/img/seed/p11.jpg', 1),
(12, 'p12.jpg', 'assets/img/seed/p12.jpg', 1);

INSERT INTO property_amenities (property_id, amenity_id) VALUES
(1,1),(1,2),(1,6),(1,7),
(2,1),(2,2),(2,6),
(3,1),(3,5),(3,6),(3,7),
(4,1),(4,2),(4,6),
(5,1),(5,5),(5,6),(5,8),
(6,1),(6,2),(6,4),(6,6),
(7,1),(7,2),(7,3),(7,4),(7,6),
(8,6),(8,7),
(9,1),(9,2),(9,6),(9,7),
(10,6),
(11,2),(11,6),
(12,1),(12,3),(12,4),(12,5),(12,8);

-- ---------------------------------------------------------------------
-- favorites, inquiries, site visits
-- ---------------------------------------------------------------------
INSERT INTO favorites (client_id, property_id) VALUES
(1, 1), (1, 4), (2, 2), (3, 8), (4, 3);

INSERT INTO inquiries (property_id, client_id, message, status) VALUES
(1, 1, 'Is the price negotiable? I would like to visit this weekend.', 'Open'),
(4, 1, 'Please share the exact carpet area and maintenance charges.',  'Replied'),
(2, 2, 'Is the flat available from next month?',                       'Open'),
(8, 3, 'Can the shop be used for a pharmacy?',                         'Open'),
(3, 4, 'Is there any scope for a loan tie-up with a bank?',            'Closed');

INSERT INTO site_visits (property_id, client_id, agent_id, visit_datetime, status) VALUES
(1, 1, 1, TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL 2 DAY), '11:00:00'), 'Scheduled'),
(1, 4, 1, TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL 2 DAY), '16:00:00'), 'Scheduled'),
(5, 2, 2, TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL 3 DAY), '15:00:00'), 'Scheduled'),
(8, 3, 3, TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL 4 DAY), '10:00:00'), 'Scheduled');

-- ---------------------------------------------------------------------
-- price changes -> trg_price_audit writes audit_log (history chart data)
-- ---------------------------------------------------------------------
UPDATE properties SET price = 8700000.00 WHERE property_id = 1;
UPDATE properties SET price = 8500000.00 WHERE property_id = 1;
UPDATE properties SET price = 15500000.00 WHERE property_id = 3;
UPDATE properties SET price = 15000000.00 WHERE property_id = 3;

-- ---------------------------------------------------------------------
-- deals through the stored procedure (deal + first payment + commission)
-- Deal 1: Property 4, sale of 50,00,000 by agent 2 (2%)  -> commission 1,00,000
-- Deal 2: Property 6, rent of 28,000 by agent 3 (2.5% of 11 months) -> commission 7,700
-- ---------------------------------------------------------------------
CALL sp_close_deal(4, 1, 2, 'Sale', 5000000.00, 1000000.00, 'Bank Transfer', 'Booking');
CALL sp_close_deal(6, 2, 3, 'Rent', 308000.00, 308000.00, 'UPI', 'Rent');

-- a later instalment on deal 1 (trg_payment_limit allows it: 10,00,000 + 15,00,000 <= 50,00,000)
INSERT INTO payments (deal_id, amount, payment_date, mode, payment_type)
VALUES (1, 1500000.00, CURDATE(), 'Cheque', 'Instalment');
