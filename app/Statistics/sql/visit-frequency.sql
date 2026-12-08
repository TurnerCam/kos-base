-- Visit frequency: how often do members visit, and how concentrated is use of the lab?
-- Covers today's members and their visits over the 12 months up to {month_end} ({year_from} on).
-- A member who joined during that year is measured over the time since they joined.
-- The last row gives the share of all visits made by the most frequent tenth of members.
-- Member means active or on hiatus; a suspended member counts as whatever they were before.
-- A visit is one member with a successful pass through any door on one day, Toronto time.
WITH RECURSIVE buckets AS (
    SELECT 1 AS b, 'No visits' AS label UNION ALL SELECT 2, 'Less than once a month'
    UNION ALL SELECT 3, '1 to 3 times a month' UNION ALL SELECT 4, 'About weekly (4 to 7 a month)'
    UNION ALL SELECT 5, 'Twice a week or more (8+ a month)'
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
current_members AS (
    SELECT user_id, (SELECT c.status FROM carried c WHERE c.user_id = r.user_id AND c.d <= {month_end}
                       AND c.status <> 'suspended' ORDER BY c.d DESC, c.id DESC LIMIT 1) AS status
    FROM real_spans r
    WHERE member = 1 AND (end_d IS NULL OR end_d > {month_end})
),
visit_days AS (  -- one row per member per day with a successful door pass
    SELECT DISTINCT user_id, DATE(CONVERT_TZ(created_at, '+00:00', 'America/Toronto')) AS d
    FROM authentications
    WHERE gatekeeper_id IN ({doors}) AND result = 'allow'
      AND created_at < CONVERT_TZ({next_month}, 'America/Toronto', '+00:00')
),
rates AS (      -- each current member's visits per month over the last 12 months of membership
    SELECT m.user_id, m.status,
           COUNT(v.d) AS visits,
           COUNT(v.d) / ((DATEDIFF({month_end}, GREATEST(s.join_d, {year_from})) + 1) / 30.44) AS per_month
    FROM current_members m
    JOIN stints s ON s.user_id = m.user_id AND s.leave_d IS NULL
    LEFT JOIN visit_days v ON v.user_id = m.user_id AND v.d >= GREATEST(s.join_d, {year_from}) AND v.d <= {month_end}
    GROUP BY m.user_id, m.status, s.join_d
),
bucketed AS (
    SELECT r.*, CASE WHEN visits = 0 THEN 1 WHEN per_month < 1 THEN 2 WHEN per_month < 4 THEN 3
                     WHEN per_month < 8 THEN 4 ELSE 5 END AS b,
           ROW_NUMBER() OVER (ORDER BY visits DESC, user_id) AS rn, COUNT(*) OVER () AS c
    FROM rates r
)
SELECT buckets.b AS row_order, buckets.label AS how_often,
       COUNT(k.user_id) AS members,
       COALESCE(SUM(k.status = 'active'), 0) AS active,
       COALESCE(SUM(k.status = 'hiatus'), 0) AS on_hiatus,
       COALESCE(SUM(k.visits), 0) AS visits_in_the_year,
       ROUND(100 * COALESCE(SUM(k.visits), 0) / (SELECT SUM(visits) FROM bucketed), 1) AS pct_of_all_visits
FROM buckets LEFT JOIN bucketed k ON k.b = buckets.b
GROUP BY buckets.b, buckets.label
UNION ALL
SELECT 6, 'Most frequent tenth of members', COUNT(*), SUM(status = 'active'), SUM(status = 'hiatus'), SUM(visits),
       ROUND(100 * SUM(visits) / (SELECT SUM(visits) FROM bucketed), 1)
FROM bucketed WHERE rn <= CEIL(c / 10)
ORDER BY row_order;
