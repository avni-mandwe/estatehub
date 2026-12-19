-- =====================================================================
-- EstateHub - 06_mentor_features.sql
-- Mentor features: in-app notifications, commission flow, listing and
-- booking on behalf, payout tracking and the notification triggers.
-- Runs after 01, 02, 03 and 05 (and 04). Apply to a running database
-- with: tools/apply_migration.sh db/init/06_mentor_features.sql
-- =====================================================================

SET NAMES utf8mb4;

-- ---------------------------------------------------------------------
-- 1. notifications (in-app only)
-- ---------------------------------------------------------------------
CREATE TABLE notifications (
    notification_id  INT UNSIGNED NOT NULL AUTO_INCREMENT,
    user_id          INT UNSIGNED NOT NULL,
    type             VARCHAR(30)  NOT NULL,
    title            VARCHAR(120) NOT NULL,
    message          VARCHAR(255) NOT NULL,
    link             VARCHAR(255) NULL,
    is_read          TINYINT(1) NOT NULL DEFAULT 0,
    created_at       DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (notification_id),
    KEY idx_notif_user_read_created (user_id, is_read, created_at),
    CONSTRAINT fk_notif_user FOREIGN KEY (user_id)
        REFERENCES users (user_id) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ---------------------------------------------------------------------
-- 2. commission flow and owner payouts
-- ---------------------------------------------------------------------
ALTER TABLE properties
    ADD COLUMN agreed_commission_rate DECIMAL(4,2) NULL AFTER price,
    ADD CONSTRAINT chk_prop_commission CHECK (
        agreed_commission_rate IS NULL
        OR (agreed_commission_rate >= 0 AND agreed_commission_rate <= 100)
    );

ALTER TABLE commissions
    ADD COLUMN rate_applied DECIMAL(4,2) NULL AFTER amount,
    ADD COLUMN paid_on DATE NULL AFTER paid_status,
    ADD COLUMN payment_ref VARCHAR(60) NULL AFTER paid_on;

CREATE TABLE owner_payouts (
    payout_id         INT UNSIGNED NOT NULL AUTO_INCREMENT,
    deal_id           INT UNSIGNED NOT NULL,
    owner_id          INT UNSIGNED NOT NULL,
    gross_amount      DECIMAL(12,2) NOT NULL,
    commission_amount DECIMAL(12,2) NOT NULL,
    net_amount        DECIMAL(12,2) NOT NULL,
    status            ENUM('Pending','Paid') NOT NULL DEFAULT 'Pending',
    paid_on           DATE NULL,
    PRIMARY KEY (payout_id),
    UNIQUE KEY uq_payout_deal (deal_id),
    KEY idx_payout_owner (owner_id),
    CONSTRAINT fk_payout_deal FOREIGN KEY (deal_id)
        REFERENCES deals (deal_id) ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT fk_payout_owner FOREIGN KEY (owner_id)
        REFERENCES owners (owner_id) ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ---------------------------------------------------------------------
-- 3. listing on behalf
-- ---------------------------------------------------------------------
ALTER TABLE properties
    ADD COLUMN listed_by_user_id INT UNSIGNED NULL AFTER agent_id,
    ADD COLUMN owner_confirmed TINYINT(1) NOT NULL DEFAULT 1 AFTER listed_by_user_id,
    ADD CONSTRAINT fk_prop_listed_by FOREIGN KEY (listed_by_user_id)
        REFERENCES users (user_id) ON DELETE SET NULL ON UPDATE CASCADE;

-- ---------------------------------------------------------------------
-- 4. booking on behalf
-- ---------------------------------------------------------------------
ALTER TABLE site_visits
    ADD COLUMN booked_by_user_id INT UNSIGNED NULL AFTER agent_id,
    ADD COLUMN booked_by_role VARCHAR(10) NULL AFTER booked_by_user_id,
    ADD CONSTRAINT fk_visit_booked_by FOREIGN KEY (booked_by_user_id)
        REFERENCES users (user_id) ON DELETE SET NULL ON UPDATE CASCADE;

-- ---------------------------------------------------------------------
-- 5. deal trigger: one commission source, agreed rate, payout row
--    The old trg_deal_after is dropped so the commission row is not
--    inserted twice. trg_deal_commission keeps the property status
--    update, stores rate_applied, and inserts the owner payout.
-- ---------------------------------------------------------------------
DROP TRIGGER IF EXISTS trg_deal_after;
DROP TRIGGER IF EXISTS trg_deal_commission;
DROP TRIGGER IF EXISTS trg_deal_notify;

DELIMITER $$

CREATE TRIGGER trg_deal_commission AFTER INSERT ON deals
FOR EACH ROW
BEGIN
    DECLARE v_agent_rate DECIMAL(5,2);
    DECLARE v_agreed_rate DECIMAL(4,2);
    DECLARE v_rate DECIMAL(5,2);
    DECLARE v_commission DECIMAL(14,2);
    DECLARE v_owner_id INT UNSIGNED;

    UPDATE properties
       SET status = IF(NEW.deal_type = 'Sale', 'Sold', 'Rented')
     WHERE property_id = NEW.property_id;

    SELECT commission_rate INTO v_agent_rate
      FROM agents WHERE agent_id = NEW.agent_id;

    SELECT agreed_commission_rate, owner_id INTO v_agreed_rate, v_owner_id
      FROM properties WHERE property_id = NEW.property_id;

    SET v_rate = COALESCE(v_agreed_rate, v_agent_rate);
    SET v_commission = ROUND(NEW.deal_amount * v_rate / 100, 2);

    INSERT INTO commissions (deal_id, agent_id, amount, rate_applied, paid_status)
    VALUES (NEW.deal_id, NEW.agent_id, v_commission, v_rate, 'Pending');

    INSERT INTO owner_payouts
        (deal_id, owner_id, gross_amount, commission_amount, net_amount, status)
    VALUES
        (NEW.deal_id, v_owner_id, NEW.deal_amount, v_commission,
         NEW.deal_amount - v_commission, 'Pending');
END$$

-- ---------------------------------------------------------------------
-- 6. new notification triggers
-- ---------------------------------------------------------------------

-- Property status and price changes. Runs after trg_price_audit because
-- both are AFTER UPDATE on properties.
DROP TRIGGER IF EXISTS trg_property_status_notify$$
CREATE TRIGGER trg_property_status_notify AFTER UPDATE ON properties
FOR EACH ROW
FOLLOWS trg_price_audit
BEGIN
    DECLARE v_owner_user INT UNSIGNED;
    DECLARE v_agent_user INT UNSIGNED;

    SELECT o.user_id, a.user_id INTO v_owner_user, v_agent_user
      FROM properties p
      LEFT JOIN owners o ON o.owner_id = p.owner_id
      LEFT JOIN agents a ON a.agent_id = p.agent_id
     WHERE p.property_id = NEW.property_id;

    IF OLD.status <> NEW.status THEN
        INSERT INTO audit_log (table_name, record_id, action, old_value, new_value)
        VALUES ('properties', NEW.property_id, 'STATUS_CHANGE', OLD.status, NEW.status);

        IF v_owner_user IS NOT NULL THEN
            INSERT INTO notifications (user_id, type, title, message, link)
            VALUES (
                v_owner_user, 'status', 'Listing status changed',
                IF(OLD.status = 'Pending' AND NEW.status = 'Available',
                   'Your listing was approved',
                   CONCAT('Your listing status changed from ', OLD.status, ' to ', NEW.status)),
                CONCAT('property.php?id=', NEW.property_id)
            );
        END IF;

        IF v_agent_user IS NOT NULL THEN
            INSERT INTO notifications (user_id, type, title, message, link)
            VALUES (
                v_agent_user, 'status', 'Listing status changed',
                IF(OLD.status = 'Pending' AND NEW.status = 'Available',
                   CONCAT('Your listing was approved: ', NEW.title),
                   CONCAT('Listing "', NEW.title, '" changed from ', OLD.status, ' to ', NEW.status)),
                CONCAT('property.php?id=', NEW.property_id)
            );
        END IF;

        IF NEW.status IN ('Sold', 'Rented') THEN
            INSERT INTO notifications (user_id, type, title, message, link)
            SELECT DISTINCT cl.user_id, 'status', 'Favorite no longer available',
                   'A property in your favorites is no longer available',
                   CONCAT('property.php?id=', NEW.property_id)
              FROM favorites f
              JOIN clients cl ON cl.client_id = f.client_id
             WHERE f.property_id = NEW.property_id;
        END IF;
    END IF;

    IF NEW.price < OLD.price THEN
        INSERT INTO notifications (user_id, type, title, message, link)
        SELECT DISTINCT cl.user_id, 'price', 'Price dropped',
               CONCAT('Price dropped from ', FORMAT(OLD.price, 0), ' to ', FORMAT(NEW.price, 0)),
               CONCAT('property.php?id=', NEW.property_id)
          FROM favorites f
          JOIN clients cl ON cl.client_id = f.client_id
         WHERE f.property_id = NEW.property_id;
    END IF;
END$$

-- Deal created: notify client, owner and agent.
CREATE TRIGGER trg_deal_notify AFTER INSERT ON deals
FOR EACH ROW
FOLLOWS trg_deal_commission
BEGIN
    DECLARE v_client_user INT UNSIGNED;
    DECLARE v_owner_user INT UNSIGNED;
    DECLARE v_agent_user INT UNSIGNED;
    DECLARE v_title VARCHAR(150);

    SELECT cl.user_id, o.user_id, a.user_id, p.title
      INTO v_client_user, v_owner_user, v_agent_user, v_title
      FROM deals d
      JOIN clients cl ON cl.client_id = d.client_id
      JOIN properties p ON p.property_id = d.property_id
      JOIN owners o ON o.owner_id = p.owner_id
      JOIN agents a ON a.agent_id = d.agent_id
     WHERE d.deal_id = NEW.deal_id;

    IF v_client_user IS NOT NULL THEN
        INSERT INTO notifications (user_id, type, title, message, link)
        VALUES (v_client_user, 'deal', 'Deal created',
                CONCAT('Deal #', NEW.deal_id, ' for ', v_title, ' was created'),
                CONCAT('deal.php?id=', NEW.deal_id));
    END IF;

    IF v_owner_user IS NOT NULL THEN
        INSERT INTO notifications (user_id, type, title, message, link)
        VALUES (v_owner_user, 'deal', 'New deal on your property',
                CONCAT('A ', NEW.deal_type, ' deal was created for ', v_title),
                CONCAT('deal.php?id=', NEW.deal_id));
    END IF;

    IF v_agent_user IS NOT NULL THEN
        INSERT INTO notifications (user_id, type, title, message, link)
        VALUES (v_agent_user, 'deal', 'New deal assigned to you',
                CONCAT('Deal #', NEW.deal_id, ' for ', v_title, ' is now yours'),
                CONCAT('deal.php?id=', NEW.deal_id));
    END IF;
END$$

-- Payment received: notify client and owner.
DROP TRIGGER IF EXISTS trg_payment_notify$$
CREATE TRIGGER trg_payment_notify AFTER INSERT ON payments
FOR EACH ROW
BEGIN
    DECLARE v_client_user INT UNSIGNED;
    DECLARE v_owner_user INT UNSIGNED;

    SELECT cl.user_id, o.user_id INTO v_client_user, v_owner_user
      FROM deals d
      JOIN clients cl ON cl.client_id = d.client_id
      JOIN properties p ON p.property_id = d.property_id
      JOIN owners o ON o.owner_id = p.owner_id
     WHERE d.deal_id = NEW.deal_id;

    IF v_client_user IS NOT NULL THEN
        INSERT INTO notifications (user_id, type, title, message, link)
        VALUES (v_client_user, 'payment', 'Payment recorded',
                CONCAT('Payment of ₹', FORMAT(NEW.amount, 0), ' was recorded for deal #', NEW.deal_id),
                CONCAT('deal.php?id=', NEW.deal_id));
    END IF;

    IF v_owner_user IS NOT NULL THEN
        INSERT INTO notifications (user_id, type, title, message, link)
        VALUES (v_owner_user, 'payment', 'Payment received',
                CONCAT('A payment of ₹', FORMAT(NEW.amount, 0), ' was received for deal #', NEW.deal_id),
                CONCAT('deal.php?id=', NEW.deal_id));
    END IF;
END$$

-- Commission marked Paid: stamp the date, then tell the agent.
DROP TRIGGER IF EXISTS trg_commission_paid_on$$
CREATE TRIGGER trg_commission_paid_on BEFORE UPDATE ON commissions
FOR EACH ROW
BEGIN
    IF NEW.paid_status = 'Paid' AND OLD.paid_status <> 'Paid' THEN
        SET NEW.paid_on = CURDATE();
    END IF;
END$$

DROP TRIGGER IF EXISTS trg_commission_notify$$
CREATE TRIGGER trg_commission_notify AFTER UPDATE ON commissions
FOR EACH ROW
BEGIN
    DECLARE v_agent_user INT UNSIGNED;

    IF NEW.paid_status = 'Paid' AND OLD.paid_status <> 'Paid' THEN
        SELECT user_id INTO v_agent_user FROM agents WHERE agent_id = NEW.agent_id;
        IF v_agent_user IS NOT NULL THEN
            INSERT INTO notifications (user_id, type, title, message, link)
            VALUES (v_agent_user, 'commission', 'Commission paid',
                    CONCAT('Commission of ₹', FORMAT(NEW.amount, 0), ' paid'),
                    CONCAT('agent/commissions.php'));
        END IF;
    END IF;
END$$

-- Visit booked: notify client, agent and property owner.
DROP TRIGGER IF EXISTS trg_visit_notify$$
CREATE TRIGGER trg_visit_notify AFTER INSERT ON site_visits
FOR EACH ROW
BEGIN
    DECLARE v_client_user INT UNSIGNED;
    DECLARE v_agent_user INT UNSIGNED;
    DECLARE v_owner_user INT UNSIGNED;
    DECLARE v_when VARCHAR(40);

    SET v_when = DATE_FORMAT(NEW.visit_datetime, '%d %b %Y, %h:%i %p');

    SELECT cl.user_id, a.user_id, o.user_id
      INTO v_client_user, v_agent_user, v_owner_user
      FROM properties p
      JOIN clients cl ON cl.client_id = NEW.client_id
      JOIN agents a ON a.agent_id = NEW.agent_id
      JOIN owners o ON o.owner_id = p.owner_id
     WHERE p.property_id = NEW.property_id;

    IF v_client_user IS NOT NULL THEN
        INSERT INTO notifications (user_id, type, title, message, link)
        VALUES (v_client_user, 'visit', 'Visit scheduled',
                CONCAT('Your site visit is scheduled for ', v_when),
                'client/visits.php');
    END IF;

    IF v_agent_user IS NOT NULL THEN
        INSERT INTO notifications (user_id, type, title, message, link)
        VALUES (v_agent_user, 'visit', 'New site visit',
                CONCAT('A client booked a site visit for ', v_when),
                'agent/visits.php');
    END IF;

    IF v_owner_user IS NOT NULL THEN
        INSERT INTO notifications (user_id, type, title, message, link)
        VALUES (v_owner_user, 'visit', 'Site visit on your property',
                CONCAT('A client booked a site visit for ', v_when),
                'owner/properties.php');
    END IF;
END$$

-- Visit completed or cancelled: tell the client.
DROP TRIGGER IF EXISTS trg_visit_status_notify$$
CREATE TRIGGER trg_visit_status_notify AFTER UPDATE ON site_visits
FOR EACH ROW
BEGIN
    DECLARE v_client_user INT UNSIGNED;

    IF OLD.status <> NEW.status AND NEW.status IN ('Completed', 'Cancelled') THEN
        SELECT user_id INTO v_client_user FROM clients WHERE client_id = NEW.client_id;
        IF v_client_user IS NOT NULL THEN
            INSERT INTO notifications (user_id, type, title, message, link)
            VALUES (v_client_user, 'visit',
                    CONCAT('Visit ', NEW.status),
                    CONCAT('Your site visit was marked ', NEW.status),
                    'client/visits.php');
        END IF;
    END IF;
END$$

-- Inquiry replied: tell the client.
DROP TRIGGER IF EXISTS trg_inquiry_notify$$
CREATE TRIGGER trg_inquiry_notify AFTER UPDATE ON inquiries
FOR EACH ROW
BEGIN
    DECLARE v_client_user INT UNSIGNED;

    IF NEW.status = 'Replied' AND OLD.status <> 'Replied' THEN
        SELECT user_id INTO v_client_user FROM clients WHERE client_id = NEW.client_id;
        IF v_client_user IS NOT NULL THEN
            INSERT INTO notifications (user_id, type, title, message, link)
            VALUES (v_client_user, 'inquiry', 'Your inquiry was answered',
                    'Your property inquiry received a reply',
                    'client/inquiries.php');
        END IF;
    END IF;
END$$

DELIMITER ;

-- ---------------------------------------------------------------------
-- 7. Backfill existing rows
-- ---------------------------------------------------------------------
UPDATE commissions c
  JOIN deals d ON d.deal_id = c.deal_id
   SET c.rate_applied = ROUND(c.amount / d.deal_amount * 100, 2)
 WHERE c.rate_applied IS NULL;

INSERT IGNORE INTO owner_payouts
    (deal_id, owner_id, gross_amount, commission_amount, net_amount, status)
SELECT d.deal_id, p.owner_id, d.deal_amount, IFNULL(c.amount, 0),
       d.deal_amount - IFNULL(c.amount, 0), 'Pending'
  FROM deals d
  JOIN properties p ON p.property_id = d.property_id
  LEFT JOIN commissions c ON c.deal_id = d.deal_id;
