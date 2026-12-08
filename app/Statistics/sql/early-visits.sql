-- Early visits: do visits in a member's first 90 days predict whether they are still a member a
-- year after joining? Covers people whose first-ever membership began from 2018 up to a year before
-- {month_end}, so that everyone has reached the one-year mark.
-- Member means active or on hiatus; a suspended member counts as whatever they were before.
-- A period of membership runs from joining to leaving; someone who rejoins starts a new period.
-- A visit is one member with a successful pass through any door on one day, Toronto time.
WITH RECURSIVE buckets AS (
    SELECT 1 AS b, 'No visits' AS label UNION ALL SELECT 2, '1 to 2' UNION ALL SELECT 3, '3 to 5'
    UNION ALL SELECT 4, '6 to 10' UNION ALL SELECT 5, '11 to 20' UNION ALL SELECT 6, '21 or more'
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
cohort AS (
    SELECT s.user_id, s.join_d,
           (SELECT COUNT(*) FROM visit_days v WHERE v.user_id = s.user_id
              AND v.d >= s.join_d AND v.d < s.join_d + INTERVAL 90 DAY) AS early_visits,
           EXISTS (SELECT 1 FROM stints t WHERE t.user_id = s.user_id
                     AND t.join_d <= s.join_d + INTERVAL 12 MONTH
                     AND (t.leave_d IS NULL OR t.leave_d > s.join_d + INTERVAL 12 MONTH)) AS member_at_1_year
    FROM stints s
    WHERE s.run_no = 1 AND s.join_d >= '2018-01-01' AND s.join_d <= {year_before}
),
bucketed AS (
    SELECT c.*, CASE WHEN early_visits = 0 THEN 1 WHEN early_visits <= 2 THEN 2 WHEN early_visits <= 5 THEN 3
                     WHEN early_visits <= 10 THEN 4 WHEN early_visits <= 20 THEN 5 ELSE 6 END AS b
    FROM cohort c
)
SELECT buckets.b AS row_order, buckets.label AS visits_in_first_90_days,
       COUNT(k.user_id) AS new_members,
       COALESCE(SUM(k.member_at_1_year), 0) AS still_members_after_1_year,
       ROUND(100 * SUM(k.member_at_1_year) / COUNT(k.user_id), 1) AS pct_still_members
FROM buckets LEFT JOIN bucketed k ON k.b = buckets.b
GROUP BY buckets.b, buckets.label ORDER BY buckets.b;
