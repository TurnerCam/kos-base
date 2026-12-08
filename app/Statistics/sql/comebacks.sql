-- Comebacks: of the people who left, how many came back, and after how long?
-- Covers every period of membership that had ended by {month_end}. Time away runs from the leaving
-- date to the start of that person's next period of membership.
-- Member means active or on hiatus; a suspended member counts as whatever they were before.
-- The lab moved to Bedford Road in February 2019.
WITH RECURSIVE buckets AS (
    SELECT 1 AS b, 'Returned within 6 months' AS label UNION ALL SELECT 2, 'Returned after 6 to 11 months'
    UNION ALL SELECT 3, 'Returned after 1 to 2 years' UNION ALL SELECT 4, 'Returned after 2 to 5 years'
    UNION ALL SELECT 5, 'Returned after 5 years or more' UNION ALL SELECT 6, 'Has not returned'
),
st AS (
    SELECT s.id, s.user_id, s.status, DATE(CONVERT_TZ(s.created_at, '+00:00', 'America/Toronto')) AS d,
           CASE WHEN s.status IN ('active', 'hiatus') THEN 1 WHEN s.status = 'suspended' THEN NULL ELSE 0 END AS raw_flag
    FROM user_statuses s JOIN users u ON u.id = s.user_id
),
carried AS (  -- a suspension takes the member flag of the status before it
    SELECT t.*, COALESCE(MAX(raw_flag) OVER (PARTITION BY user_id, grp), 0) AS member
    FROM (SELECT st.*, COUNT(raw_flag) OVER (PARTITION BY user_id ORDER BY d, id) AS grp FROM st) t
),
spans AS (    -- each status with the date it started and the date the next one started
    SELECT user_id, member, d AS start_d, LEAD(d) OVER (PARTITION BY user_id ORDER BY d, id) AS end_d
    FROM carried
),
real_spans AS (  -- up to {month_end}, without same-day spans that were replaced at once
    SELECT * FROM spans WHERE start_d <= {month_end} AND (end_d IS NULL OR end_d > start_d)
),
runs AS (       -- number each unbroken period of membership
    SELECT x.*, SUM(member = 1 AND COALESCE(prev_member, 0) = 0) OVER (PARTITION BY user_id ORDER BY start_d) AS run_no
    FROM (SELECT r.*, LAG(member) OVER (PARTITION BY user_id ORDER BY start_d) AS prev_member FROM real_spans r) x
),
stints AS (     -- one row per period of membership; leave_d is empty while it is still running
    SELECT user_id, run_no, MIN(start_d) AS join_d,
           CASE WHEN SUM(end_d IS NULL OR end_d > {month_end}) > 0 THEN NULL ELSE MAX(end_d) END AS leave_d
    FROM runs WHERE member = 1 GROUP BY user_id, run_no
),
departures AS (
    SELECT s.user_id, s.leave_d,
           (SELECT MIN(t.join_d) FROM stints t WHERE t.user_id = s.user_id AND t.run_no = s.run_no + 1) AS back_d
    FROM stints s WHERE s.leave_d IS NOT NULL
),
bucketed AS (
    SELECT d.*, CASE WHEN back_d IS NULL THEN 6
                     WHEN TIMESTAMPDIFF(MONTH, leave_d, back_d) < 6 THEN 1 WHEN TIMESTAMPDIFF(MONTH, leave_d, back_d) < 12 THEN 2
                     WHEN TIMESTAMPDIFF(MONTH, leave_d, back_d) < 24 THEN 3 WHEN TIMESTAMPDIFF(MONTH, leave_d, back_d) < 60 THEN 4
                     ELSE 5 END AS b
    FROM departures d
)
SELECT buckets.b AS row_order, buckets.label AS outcome,
       COUNT(k.user_id) AS departures,
       ROUND(100 * COUNT(k.user_id) / (SELECT COUNT(*) FROM bucketed), 1) AS pct_of_departures,
       COALESCE(SUM(k.leave_d < '2019-02-01'), 0) AS left_before_bedford_move,
       COALESCE(SUM(k.leave_d >= '2019-02-01'), 0) AS left_since_bedford_move
FROM buckets LEFT JOIN bucketed k ON k.b = buckets.b
GROUP BY buckets.b, buckets.label ORDER BY buckets.b;
