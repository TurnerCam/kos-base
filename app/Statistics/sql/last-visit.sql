-- Last visit: for today's members, how many months ago their last visit was.
-- months_ago counts back from the last complete month (0 = visited that month). One row per month
-- for the last 12 months, then one row (months_ago 12) for everyone whose last visit is older.
-- Member means active or on hiatus; a suspended member counts as whatever they were before.
-- A visit is one member with a successful pass through any door on one day, Toronto time.
WITH RECURSIVE months AS (
    SELECT 0 AS m UNION ALL SELECT m + 1 FROM months WHERE m < 12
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
last_visit AS (
    SELECT user_id, MAX(d) AS d FROM visit_days GROUP BY user_id
),
per_member AS (
    SELECT m.user_id, m.status,
           LEAST(TIMESTAMPDIFF(MONTH, DATE_FORMAT(v.d, '%Y-%m-01'), {month_start}), 12) AS months_ago
    FROM current_members m LEFT JOIN last_visit v ON v.user_id = m.user_id
)
SELECT months.m AS months_ago,
       IF(months.m = 12, 'Over a year ago', DATE_FORMAT({month_start} - INTERVAL months.m MONTH, '%M %Y')) AS month_of_last_visit,
       COUNT(p.user_id) AS members,
       COALESCE(SUM(p.status = 'active'), 0) AS active,
       COALESCE(SUM(p.status = 'hiatus'), 0) AS on_hiatus,
       SUM(COALESCE(SUM(p.status = 'active'), 0)) OVER (ORDER BY months.m) AS active_running_total
FROM months LEFT JOIN per_member p ON p.months_ago = months.m
GROUP BY months.m
UNION ALL
SELECT NULL, 'No visit recorded', COUNT(*), COALESCE(SUM(status = 'active'), 0), COALESCE(SUM(status = 'hiatus'), 0), NULL
FROM per_member WHERE months_ago IS NULL
ORDER BY months_ago IS NULL, months_ago;
