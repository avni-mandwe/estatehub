-- EstateHub deal price sanity check (read-only).
-- Run: docker compose exec -T db mysql -uroot -prootpass estatehub < tools/deal_price_check.sql
--
-- Sale deals should be close to the property price.
-- Rent deals are booked as 11 months of rent, so the expected amount is 11 x monthly price.

SELECT
    d.deal_id,
    p.property_id,
    p.title,
    p.listing_type,
    p.price                                            AS property_price,
    d.deal_amount,
    CASE WHEN p.listing_type = 'Rent' THEN p.price * 11 ELSE p.price END AS expected_amount,
    ROUND(d.deal_amount - (CASE WHEN p.listing_type = 'Rent' THEN p.price * 11 ELSE p.price END), 2) AS difference,
    ROUND(100 * d.deal_amount
          / NULLIF(CASE WHEN p.listing_type = 'Rent' THEN p.price * 11 ELSE p.price END, 0), 1) AS pct_of_expected,
    a.commission_rate,
    cm.amount                                          AS commission
  FROM deals d
  JOIN properties p   ON p.property_id = d.property_id
  JOIN agents a       ON a.agent_id = d.agent_id
  JOIN commissions cm ON cm.deal_id = d.deal_id
 ORDER BY ABS(100 - ROUND(100 * d.deal_amount
          / NULLIF(CASE WHEN p.listing_type = 'Rent' THEN p.price * 11 ELSE p.price END, 0), 1)) DESC,
          d.deal_id ASC;
