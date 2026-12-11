# EstateHub — Index Performance (before / after `05_indexes.sql`)

Measured on the running Docker database after `tools/generate_demo.php`
(72 properties, 10 deals, 21 payments). Each timing is the average of 20 runs
of the same prepared query, taken on the local machine.

Indexes added by `db/init/05_indexes.sql`:

- `idx_prop_status_type_price` on `properties (status, listing_type, price)`
- `idx_prop_status_bedrooms` on `properties (status, bedrooms)`
- `idx_deal_status_date` on `deals (status, deal_date)`

`locality_id` already has an index from the foreign key `fk_prop_locality`,
so no extra index was needed for it.

## Results

| Query | Before: rows examined | Before: time | After: rows examined | After: time | Access plan after |
| :--- | ---: | ---: | ---: | ---: | :--- |
| Search — base table filter (`status`, `listing_type`, `price` range, `bedrooms`) | 72 | 0.11 ms | 19 | 0.14 ms | `range(idx_prop_status_bedrooms)` |
| Search — full live query on `v_available_properties` | 16 | 0.26 ms | 16 | 0.21 ms | derived view scan + `ref(fk_prop_locality)` |
| Report E — pending payments per deal | 10 | 0.27 ms | 10 | 0.24 ms | `ALL` on deals (small table) + `ref(idx_pay_deal)` |

## Reading the numbers

- The base property filter now uses an index range instead of a full table
  scan (72 rows → 19 rows). This is where the index does its work.
- The full search query reads a materialised view (`<derived2>`), because the
  view contains a correlated subquery for the cover image. MySQL therefore
  scans the small derived result even with the indexes. The index still narrows
  what goes into that derived table.
- Report E follows the same pattern: `deals` is tiny (10 rows), so the planner
  keeps a full scan and the date index is not chosen yet. It becomes useful
  as the table grows.
- All timings are well under the 2-second target from the synopsis.
