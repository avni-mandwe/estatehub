-- =====================================================================
-- EstateHub - 01_schema.sql
-- 18 tables (3NF), constraints, 1 view, 7 triggers, 1 stored procedure
-- No CREATE DATABASE / USE / DEFINER lines, so the same file also imports
-- through phpMyAdmin (e.g. on InfinityFree). Select the database first.
-- =====================================================================

SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

-- ---------------------------------------------------------------------
-- 1. users (login for every role)
-- ---------------------------------------------------------------------
CREATE TABLE users (
    user_id        INT UNSIGNED NOT NULL AUTO_INCREMENT,
    name           VARCHAR(100) NOT NULL,
    email          VARCHAR(150) NOT NULL,
    password_hash  VARCHAR(255) NOT NULL,
    phone          VARCHAR(15)  NULL,
    role           ENUM('Admin','Agent','Owner','Client') NOT NULL,
    created_at     TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (user_id),
    UNIQUE KEY uq_users_email (email)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ---------------------------------------------------------------------
-- 2-4. role profiles (one-to-one with users)
-- ---------------------------------------------------------------------
CREATE TABLE owners (
    owner_id  INT UNSIGNED NOT NULL AUTO_INCREMENT,
    user_id   INT UNSIGNED NOT NULL,
    address   VARCHAR(255) NULL,
    PRIMARY KEY (owner_id),
    UNIQUE KEY uq_owners_user (user_id),
    CONSTRAINT fk_owners_user FOREIGN KEY (user_id)
        REFERENCES users (user_id) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE agents (
    agent_id         INT UNSIGNED NOT NULL AUTO_INCREMENT,
    user_id          INT UNSIGNED NOT NULL,
    license_no       VARCHAR(40)  NOT NULL,
    commission_rate  DECIMAL(5,2) NOT NULL DEFAULT 2.00,
    agency_name      VARCHAR(100) NULL,
    PRIMARY KEY (agent_id),
    UNIQUE KEY uq_agents_user (user_id),
    UNIQUE KEY uq_agents_license (license_no),
    CONSTRAINT fk_agents_user FOREIGN KEY (user_id)
        REFERENCES users (user_id) ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT chk_agents_rate CHECK (commission_rate >= 0 AND commission_rate <= 100)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE clients (
    client_id         INT UNSIGNED NOT NULL AUTO_INCREMENT,
    user_id           INT UNSIGNED NOT NULL,
    preferred_budget  DECIMAL(14,2) NULL,
    PRIMARY KEY (client_id),
    UNIQUE KEY uq_clients_user (user_id),
    CONSTRAINT fk_clients_user FOREIGN KEY (user_id)
        REFERENCES users (user_id) ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT chk_clients_budget CHECK (preferred_budget IS NULL OR preferred_budget >= 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ---------------------------------------------------------------------
-- 5-6. location hierarchy (city -> locality; pincode depends on locality)
--      locality_id -> city_id, pincode   (3NF example for the viva)
-- ---------------------------------------------------------------------
CREATE TABLE cities (
    city_id    INT UNSIGNED NOT NULL AUTO_INCREMENT,
    city_name  VARCHAR(80) NOT NULL,
    state      VARCHAR(80) NOT NULL,
    PRIMARY KEY (city_id),
    UNIQUE KEY uq_city_state (city_name, state)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE localities (
    locality_id    INT UNSIGNED NOT NULL AUTO_INCREMENT,
    locality_name  VARCHAR(100) NOT NULL,
    pincode        CHAR(6)      NOT NULL,
    city_id        INT UNSIGNED NOT NULL,
    PRIMARY KEY (locality_id),
    UNIQUE KEY uq_locality_pincode (locality_name, pincode),
    KEY idx_localities_city (city_id),
    CONSTRAINT fk_localities_city FOREIGN KEY (city_id)
        REFERENCES cities (city_id) ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT chk_pincode CHECK (pincode REGEXP '^[0-9]{6}$')
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ---------------------------------------------------------------------
-- 7. property_types
-- ---------------------------------------------------------------------
CREATE TABLE property_types (
    type_id    INT UNSIGNED NOT NULL AUTO_INCREMENT,
    type_name  VARCHAR(50) NOT NULL,
    PRIMARY KEY (type_id),
    UNIQUE KEY uq_type_name (type_name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ---------------------------------------------------------------------
-- 8. properties (main listing table)
--    No performance indexes on price/status here on purpose: they are
--    added later in 05_indexes.sql so EXPLAIN before/after can be shown.
--    (InnoDB still creates the automatic FK indexes, e.g. on locality_id.)
-- ---------------------------------------------------------------------
CREATE TABLE properties (
    property_id   INT UNSIGNED NOT NULL AUTO_INCREMENT,
    owner_id      INT UNSIGNED NOT NULL,
    agent_id      INT UNSIGNED NULL,
    type_id       INT UNSIGNED NOT NULL,
    locality_id   INT UNSIGNED NOT NULL,
    title         VARCHAR(150) NOT NULL,
    description   TEXT NULL,
    area_sqft     DECIMAL(10,2) NOT NULL,
    bedrooms      TINYINT UNSIGNED NOT NULL DEFAULT 0,
    price         DECIMAL(14,2) NOT NULL,
    listing_type  ENUM('Sale','Rent') NOT NULL,
    status        ENUM('Pending','Available','Booked','Sold','Rented') NOT NULL DEFAULT 'Pending',
    created_at    TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (property_id),
    CONSTRAINT fk_prop_owner FOREIGN KEY (owner_id)
        REFERENCES owners (owner_id) ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT fk_prop_agent FOREIGN KEY (agent_id)
        REFERENCES agents (agent_id) ON DELETE SET NULL ON UPDATE CASCADE,
    CONSTRAINT fk_prop_type FOREIGN KEY (type_id)
        REFERENCES property_types (type_id) ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT fk_prop_locality FOREIGN KEY (locality_id)
        REFERENCES localities (locality_id) ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT chk_prop_price CHECK (price > 0),
    CONSTRAINT chk_prop_area  CHECK (area_sqft > 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ---------------------------------------------------------------------
-- 9. property_images
-- ---------------------------------------------------------------------
CREATE TABLE property_images (
    image_id     INT UNSIGNED NOT NULL AUTO_INCREMENT,
    property_id  INT UNSIGNED NOT NULL,
    file_name    VARCHAR(150) NOT NULL,
    file_path    VARCHAR(255) NOT NULL,
    is_cover     TINYINT(1) NOT NULL DEFAULT 0,
    uploaded_on  TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (image_id),
    KEY idx_images_property (property_id),
    CONSTRAINT fk_images_property FOREIGN KEY (property_id)
        REFERENCES properties (property_id) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ---------------------------------------------------------------------
-- 10-11. amenities and the M:N link
-- ---------------------------------------------------------------------
CREATE TABLE amenities (
    amenity_id    INT UNSIGNED NOT NULL AUTO_INCREMENT,
    amenity_name  VARCHAR(60) NOT NULL,
    PRIMARY KEY (amenity_id),
    UNIQUE KEY uq_amenity_name (amenity_name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE property_amenities (
    property_id  INT UNSIGNED NOT NULL,
    amenity_id   INT UNSIGNED NOT NULL,
    PRIMARY KEY (property_id, amenity_id),
    KEY idx_pa_amenity (amenity_id),
    CONSTRAINT fk_pa_property FOREIGN KEY (property_id)
        REFERENCES properties (property_id) ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT fk_pa_amenity FOREIGN KEY (amenity_id)
        REFERENCES amenities (amenity_id) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ---------------------------------------------------------------------
-- 12. favorites (M:N client <-> property)
-- ---------------------------------------------------------------------
CREATE TABLE favorites (
    client_id    INT UNSIGNED NOT NULL,
    property_id  INT UNSIGNED NOT NULL,
    saved_on     TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (client_id, property_id),
    KEY idx_fav_property (property_id),
    CONSTRAINT fk_fav_client FOREIGN KEY (client_id)
        REFERENCES clients (client_id) ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT fk_fav_property FOREIGN KEY (property_id)
        REFERENCES properties (property_id) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ---------------------------------------------------------------------
-- 13. inquiries
-- ---------------------------------------------------------------------
CREATE TABLE inquiries (
    inquiry_id   INT UNSIGNED NOT NULL AUTO_INCREMENT,
    property_id  INT UNSIGNED NOT NULL,
    client_id    INT UNSIGNED NOT NULL,
    message      VARCHAR(1000) NOT NULL,
    status       ENUM('Open','Replied','Closed') NOT NULL DEFAULT 'Open',
    created_at   TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (inquiry_id),
    KEY idx_inq_property (property_id),
    KEY idx_inq_client (client_id),
    CONSTRAINT fk_inq_property FOREIGN KEY (property_id)
        REFERENCES properties (property_id) ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT fk_inq_client FOREIGN KEY (client_id)
        REFERENCES clients (client_id) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ---------------------------------------------------------------------
-- 14. site_visits  (double-booking prevention)
--     NOTE: a Cancelled visit still occupies its slot because of the
--     UNIQUE keys. This is a documented limitation.
-- ---------------------------------------------------------------------
CREATE TABLE site_visits (
    visit_id        INT UNSIGNED NOT NULL AUTO_INCREMENT,
    property_id     INT UNSIGNED NOT NULL,
    client_id       INT UNSIGNED NOT NULL,
    agent_id        INT UNSIGNED NOT NULL,
    visit_datetime  DATETIME NOT NULL,
    status          ENUM('Scheduled','Completed','Cancelled') NOT NULL DEFAULT 'Scheduled',
    PRIMARY KEY (visit_id),
    UNIQUE KEY uq_visit_agent_time  (agent_id, visit_datetime),
    UNIQUE KEY uq_visit_client_time (client_id, visit_datetime),
    KEY idx_visit_property (property_id),
    CONSTRAINT fk_visit_property FOREIGN KEY (property_id)
        REFERENCES properties (property_id) ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT fk_visit_client FOREIGN KEY (client_id)
        REFERENCES clients (client_id) ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT fk_visit_agent FOREIGN KEY (agent_id)
        REFERENCES agents (agent_id) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ---------------------------------------------------------------------
-- 15. deals
-- ---------------------------------------------------------------------
CREATE TABLE deals (
    deal_id      INT UNSIGNED NOT NULL AUTO_INCREMENT,
    property_id  INT UNSIGNED NOT NULL,
    client_id    INT UNSIGNED NOT NULL,
    agent_id     INT UNSIGNED NOT NULL,
    deal_type    ENUM('Sale','Rent') NOT NULL,
    deal_amount  DECIMAL(14,2) NOT NULL,
    deal_date    DATE NOT NULL,
    status       ENUM('Active','Completed','Cancelled') NOT NULL DEFAULT 'Active',
    PRIMARY KEY (deal_id),
    KEY idx_deal_property (property_id),
    KEY idx_deal_client (client_id),
    KEY idx_deal_agent (agent_id),
    CONSTRAINT fk_deal_property FOREIGN KEY (property_id)
        REFERENCES properties (property_id) ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT fk_deal_client FOREIGN KEY (client_id)
        REFERENCES clients (client_id) ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT fk_deal_agent FOREIGN KEY (agent_id)
        REFERENCES agents (agent_id) ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT chk_deal_amount CHECK (deal_amount > 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ---------------------------------------------------------------------
-- 16. payments
-- ---------------------------------------------------------------------
CREATE TABLE payments (
    payment_id    INT UNSIGNED NOT NULL AUTO_INCREMENT,
    deal_id       INT UNSIGNED NOT NULL,
    amount        DECIMAL(14,2) NOT NULL,
    payment_date  DATE NOT NULL,
    mode          ENUM('Cash','UPI','Bank Transfer','Cheque','Card') NOT NULL,
    payment_type  ENUM('Booking','Instalment','Final','Rent') NOT NULL,
    PRIMARY KEY (payment_id),
    KEY idx_pay_deal (deal_id),
    CONSTRAINT fk_pay_deal FOREIGN KEY (deal_id)
        REFERENCES deals (deal_id) ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT chk_pay_amount CHECK (amount > 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ---------------------------------------------------------------------
-- 17. commissions (amount is a SNAPSHOT of rate x deal amount at deal time)
-- ---------------------------------------------------------------------
CREATE TABLE commissions (
    commission_id  INT UNSIGNED NOT NULL AUTO_INCREMENT,
    deal_id        INT UNSIGNED NOT NULL,
    agent_id       INT UNSIGNED NOT NULL,
    amount         DECIMAL(14,2) NOT NULL,
    paid_status    ENUM('Pending','Paid') NOT NULL DEFAULT 'Pending',
    created_at     TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (commission_id),
    UNIQUE KEY uq_commission_deal (deal_id),
    KEY idx_comm_agent (agent_id),
    CONSTRAINT fk_comm_deal FOREIGN KEY (deal_id)
        REFERENCES deals (deal_id) ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT fk_comm_agent FOREIGN KEY (agent_id)
        REFERENCES agents (agent_id) ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT chk_comm_amount CHECK (amount >= 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ---------------------------------------------------------------------
-- 18. audit_log (filled by triggers only, never by PHP)
-- ---------------------------------------------------------------------
CREATE TABLE audit_log (
    log_id      INT UNSIGNED NOT NULL AUTO_INCREMENT,
    table_name  VARCHAR(60) NOT NULL,
    record_id   INT UNSIGNED NOT NULL,
    action      VARCHAR(40) NOT NULL,
    old_value   VARCHAR(255) NULL,
    new_value   VARCHAR(255) NULL,
    changed_at  TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (log_id),
    KEY idx_audit_table_record (table_name, record_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

SET FOREIGN_KEY_CHECKS = 1;

-- ---------------------------------------------------------------------
-- VIEW: available properties with type, locality and city
-- (owner contact details are deliberately NOT exposed)
-- ---------------------------------------------------------------------
CREATE VIEW v_available_properties AS
SELECT p.property_id, p.title, p.area_sqft, p.bedrooms, p.price, p.listing_type,
       p.created_at, p.agent_id,
       t.type_id, t.type_name,
       l.locality_id, l.locality_name, l.pincode,
       c.city_id, c.city_name, c.state
FROM properties p
JOIN property_types t ON t.type_id = p.type_id
JOIN localities l     ON l.locality_id = p.locality_id
JOIN cities c         ON c.city_id = l.city_id
WHERE p.status = 'Available';

-- ---------------------------------------------------------------------
-- TRIGGERS (7)
-- ---------------------------------------------------------------------
DELIMITER $$

-- 1-3: role profile must match users.role ---------------------------------
CREATE TRIGGER trg_role_owner BEFORE INSERT ON owners
FOR EACH ROW
BEGIN
    IF (SELECT role FROM users WHERE user_id = NEW.user_id) <> 'Owner' THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'This user does not have the Owner role';
    END IF;
END$$

CREATE TRIGGER trg_role_agent BEFORE INSERT ON agents
FOR EACH ROW
BEGIN
    IF (SELECT role FROM users WHERE user_id = NEW.user_id) <> 'Agent' THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'This user does not have the Agent role';
    END IF;
END$$

CREATE TRIGGER trg_role_client BEFORE INSERT ON clients
FOR EACH ROW
BEGIN
    IF (SELECT role FROM users WHERE user_id = NEW.user_id) <> 'Client' THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'This user does not have the Client role';
    END IF;
END$$

-- 4: block a deal on a property that is not Available -----------------------
CREATE TRIGGER trg_deal_block BEFORE INSERT ON deals
FOR EACH ROW
BEGIN
    DECLARE v_status VARCHAR(20);
    DECLARE v_type   VARCHAR(10);
    SELECT status, listing_type INTO v_status, v_type
      FROM properties WHERE property_id = NEW.property_id;
    IF v_status IS NULL OR v_status <> 'Available' THEN
        SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'Deal blocked: the property is not Available';
    END IF;
    IF v_type <> NEW.deal_type THEN
        SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'Deal type does not match the property listing type';
    END IF;
END$$

-- 5: after a deal: update property status + create commission snapshot -------
CREATE TRIGGER trg_deal_after AFTER INSERT ON deals
FOR EACH ROW
BEGIN
    DECLARE v_rate DECIMAL(5,2);
    UPDATE properties
       SET status = IF(NEW.deal_type = 'Sale', 'Sold', 'Rented')
     WHERE property_id = NEW.property_id;
    SELECT commission_rate INTO v_rate FROM agents WHERE agent_id = NEW.agent_id;
    INSERT INTO commissions (deal_id, agent_id, amount, paid_status)
    VALUES (NEW.deal_id, NEW.agent_id, ROUND(NEW.deal_amount * v_rate / 100, 2), 'Pending');
END$$

-- 6: log every price change ---------------------------------------------------
CREATE TRIGGER trg_price_audit AFTER UPDATE ON properties
FOR EACH ROW
BEGIN
    IF OLD.price <> NEW.price THEN
        INSERT INTO audit_log (table_name, record_id, action, old_value, new_value)
        VALUES ('properties', NEW.property_id, 'PRICE_CHANGE',
                CAST(OLD.price AS CHAR), CAST(NEW.price AS CHAR));
    END IF;
END$$

-- 7: payments can never exceed the deal amount ---------------------------------
CREATE TRIGGER trg_payment_limit BEFORE INSERT ON payments
FOR EACH ROW
BEGIN
    DECLARE v_paid  DECIMAL(14,2);
    DECLARE v_total DECIMAL(14,2);
    SELECT IFNULL(SUM(amount), 0) INTO v_paid FROM payments WHERE deal_id = NEW.deal_id;
    SELECT deal_amount INTO v_total FROM deals WHERE deal_id = NEW.deal_id;
    IF v_paid + NEW.amount > v_total THEN
        SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'Payment rejected: total paid would exceed the deal amount';
    END IF;
END$$

-- ---------------------------------------------------------------------
-- STORED PROCEDURE: close a deal (deal + first payment in ONE transaction)
-- Property status and commission are handled by trg_deal_after.
-- Any error (blocked deal, overpayment, bad FK...) rolls everything back.
-- ---------------------------------------------------------------------
CREATE PROCEDURE sp_close_deal(
    IN p_property_id  INT UNSIGNED,
    IN p_client_id    INT UNSIGNED,
    IN p_agent_id     INT UNSIGNED,
    IN p_deal_type    VARCHAR(10),
    IN p_deal_amount  DECIMAL(14,2),
    IN p_pay_amount   DECIMAL(14,2),
    IN p_pay_mode     VARCHAR(20),
    IN p_pay_type     VARCHAR(20)
)
BEGIN
    DECLARE v_deal_id INT UNSIGNED;

    DECLARE EXIT HANDLER FOR SQLEXCEPTION
    BEGIN
        ROLLBACK;
        RESIGNAL;
    END;

    START TRANSACTION;

    INSERT INTO deals (property_id, client_id, agent_id, deal_type, deal_amount, deal_date, status)
    VALUES (p_property_id, p_client_id, p_agent_id, p_deal_type, p_deal_amount, CURDATE(), 'Active');

    SET v_deal_id = LAST_INSERT_ID();

    INSERT INTO payments (deal_id, amount, payment_date, mode, payment_type)
    VALUES (v_deal_id, p_pay_amount, CURDATE(), p_pay_mode, p_pay_type);

    COMMIT;

    SELECT v_deal_id AS deal_id;
END$$

DELIMITER ;
