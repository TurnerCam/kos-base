-- Seasons: are there seasons to joining, leaving and visiting?
-- Averages for each month of the year over the last {season_year_count} complete years, leaving out
-- 2020 and 2021 (the COVID closure).
-- visits_index compares each month's visits with that year's monthly average (100 = average), so
-- that growth from year to year does not hide the seasonal pattern.
-- Member means active or on hiatus; a suspended member counts as whatever they were before.
-- A visit is one member with a successful pass through any door on one day, Toronto time.
WITH RECURSIVE moy AS (
    SELECT 1 AS m UNION ALL SELECT m + 1 FROM moy WHERE m < 12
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
good_years AS (
    SELECT y FROM (SELECT YEAR(d) AS y FROM visit_days UNION SELECT YEAR(join_d) FROM stints) all_years WHERE y IN ({season_years})
),
j AS (SELECT MONTH(join_d) AS m, COUNT(*) AS n FROM stints WHERE YEAR(join_d) IN (SELECT y FROM good_years) GROUP BY MONTH(join_d)),
l AS (SELECT MONTH(leave_d) AS m, COUNT(*) AS n FROM stints WHERE YEAR(leave_d) IN (SELECT y FROM good_years) GROUP BY MONTH(leave_d)),
vm AS (SELECT YEAR(d) AS y, MONTH(d) AS m, COUNT(*) AS n FROM visit_days WHERE YEAR(d) IN (SELECT y FROM good_years) GROUP BY YEAR(d), MONTH(d)),
vi AS (SELECT m, SUM(n) AS visits, AVG(100 * n / year_avg) AS idx
       FROM (SELECT vm.*, AVG(n) OVER (PARTITION BY y) AS year_avg FROM vm) x GROUP BY m)
SELECT moy.m AS month_number, ELT(moy.m, 'January', 'February', 'March', 'April', 'May', 'June', 'July', 'August', 'September', 'October', 'November', 'December') AS month,
       COALESCE(j.n, 0) AS joined_total, ROUND(COALESCE(j.n, 0) / {season_year_count}, 1) AS joined_per_year,
       COALESCE(l.n, 0) AS left_total, ROUND(COALESCE(l.n, 0) / {season_year_count}, 1) AS left_per_year,
       ROUND(COALESCE(vi.visits, 0) / {season_year_count}) AS visits_per_year, ROUND(vi.idx) AS visits_index
FROM moy LEFT JOIN j ON j.m = moy.m LEFT JOIN l ON l.m = moy.m LEFT JOIN vi ON vi.m = moy.m
ORDER BY moy.m;
