-- Hiatuses: hiatuses by the year they started, from 2018.
-- A hiatus runs from the day a member's status became "hiatus" to the day of their next status that
-- is not hiatus or suspended. A hiatus followed directly by another hiatus record (an extension) is
-- one hiatus.
-- returned: the hiatus ended with the member active again, on or before {month_end}.
-- left_without_returning: the hiatus ended with the member leaving.
-- still_on_hiatus: no end on or before {month_end}. kOS records the planned return date in advance,
--   so a return dated later is a plan and is not counted as a return.
-- average_days, median_days, average_months: length of the returned hiatuses only, counted in the
--   year the hiatus started. A hiatus entered and replaced on the same day (a correction) is ignored.
WITH st AS (
    SELECT s.id, s.user_id, s.status, DATE(CONVERT_TZ(s.created_at, '+00:00', 'America/Toronto')) AS d
    FROM user_statuses s JOIN users u ON u.id = s.user_id
),
seq AS (
    SELECT st.*, LAG(status) OVER (PARTITION BY user_id ORDER BY d, id) AS prev_status,
           ROW_NUMBER() OVER (PARTITION BY user_id ORDER BY d, id) AS n
    FROM st
),
hiatus AS (       -- the first record of each hiatus, with the first later record that ends it
    SELECT h.user_id, h.d AS start_d,
           (SELECT e.n FROM seq e
             WHERE e.user_id = h.user_id AND e.n > h.n AND e.status NOT IN ('hiatus', 'suspended')
             ORDER BY e.n LIMIT 1) AS end_n
    FROM seq h
    WHERE h.status = 'hiatus' AND (h.prev_status IS NULL OR h.prev_status <> 'hiatus')
      AND h.d >= '2018-01-01' AND h.d <= {month_end}
),
outcome AS (
    SELECT h.user_id, h.start_d, YEAR(h.start_d) AS y, e.d AS end_d, DATEDIFF(e.d, h.start_d) AS days,
           CASE WHEN e.d IS NULL OR e.d > {month_end} THEN 'still'
                WHEN e.status = 'active' THEN 'returned'
                ELSE 'left' END AS result
    FROM hiatus h LEFT JOIN seq e ON e.user_id = h.user_id AND e.n = h.end_n
    WHERE e.d IS NULL OR e.d > h.start_d
),
med AS (
    SELECT y, AVG(days) AS median_days FROM (
        SELECT y, days, ROW_NUMBER() OVER (PARTITION BY y ORDER BY days) AS rn, COUNT(*) OVER (PARTITION BY y) AS c
        FROM outcome WHERE result = 'returned') t
    WHERE rn IN (FLOOR((c + 1) / 2), FLOOR((c + 2) / 2)) GROUP BY y
)
SELECT o.y                                                        AS year,
       COUNT(*)                                                   AS hiatuses,
       COUNT(DISTINCT o.user_id)                                  AS distinct_members,
       SUM(o.result = 'returned')                                 AS returned,
       SUM(o.result = 'left')                                     AS left_without_returning,
       SUM(o.result = 'still')                                    AS still_on_hiatus,
       ROUND(AVG(IF(o.result = 'returned', o.days, NULL)), 1)     AS average_days,
       ROUND(MAX(m.median_days), 1)                               AS median_days,
       ROUND(AVG(IF(o.result = 'returned', o.days, NULL)) / 30.44, 1) AS average_months
FROM outcome o LEFT JOIN med m ON m.y = o.y
GROUP BY o.y ORDER BY o.y;
