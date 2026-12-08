-- Fade-out: how long before leaving did a member last visit?
-- Covers periods of membership that ended from 2018 up to {month_end}. The gap is in whole months
-- between the last visit during that membership and the leaving date.
-- Member means active or on hiatus; a suspended member counts as whatever they were before.
-- A visit is one member with a successful pass through any door on one day, Toronto time.
WITH RECURSIVE buckets AS (
    SELECT 1 AS b, 'Under 1 month' AS label UNION ALL SELECT 2, '1 to 2 months' UNION ALL SELECT 3, '3 to 5 months'
    UNION ALL SELECT 4, '6 to 11 months' UNION ALL SELECT 5, '12 to 23 months' UNION ALL SELECT 6, '24 months or more'
    UNION ALL SELECT 7, 'No visit during the membership'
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
visit_days AS (  -- one row per member per day with a successful door pass
    SELECT DISTINCT user_id, DATE(CONVERT_TZ(created_at, '+00:00', 'America/Toronto')) AS d
    FROM authentications
    WHERE gatekeeper_id IN ({doors}) AND result = 'allow'
      AND created_at < CONVERT_TZ({next_month}, 'America/Toronto', '+00:00')
),
leavers AS (
    SELECT s.user_id, s.leave_d, TIMESTAMPDIFF(MONTH, s.join_d, s.leave_d) AS stayed_months,
           (SELECT MAX(v.d) FROM visit_days v WHERE v.user_id = s.user_id AND v.d >= s.join_d AND v.d <= s.leave_d) AS last_d
    FROM stints s WHERE s.leave_d >= '2018-01-01'
),
bucketed AS (
    SELECT l.*, TIMESTAMPDIFF(MONTH, last_d, leave_d) AS gap,
           CASE WHEN last_d IS NULL THEN 7
                WHEN TIMESTAMPDIFF(MONTH, last_d, leave_d) < 1 THEN 1 WHEN TIMESTAMPDIFF(MONTH, last_d, leave_d) < 3 THEN 2
                WHEN TIMESTAMPDIFF(MONTH, last_d, leave_d) < 6 THEN 3 WHEN TIMESTAMPDIFF(MONTH, last_d, leave_d) < 12 THEN 4
                WHEN TIMESTAMPDIFF(MONTH, last_d, leave_d) < 24 THEN 5 ELSE 6 END AS b
    FROM leavers l
)
SELECT buckets.b AS row_order, buckets.label AS last_visit_before_leaving,
       COUNT(k.user_id) AS departures,
       ROUND(100 * COUNT(k.user_id) / (SELECT COUNT(*) FROM bucketed), 1) AS pct_of_departures,
       COALESCE(SUM(YEAR(k.leave_d) BETWEEN 2018 AND 2021), 0) AS left_2018_to_2021,
       COALESCE(SUM(YEAR(k.leave_d) BETWEEN 2022 AND 2024), 0) AS left_2022_to_2024,
       COALESCE(SUM(YEAR(k.leave_d) >= 2025), 0) AS left_2025_to_2026
FROM buckets LEFT JOIN bucketed k ON k.b = buckets.b
GROUP BY buckets.b, buckets.label ORDER BY buckets.b;
