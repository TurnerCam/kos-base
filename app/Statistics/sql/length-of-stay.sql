-- Length of stay: how long people who left had stayed, by the year they joined.
-- Covers every period of membership that had ended by {month_end}. Length is in months from joining
-- to leaving, hiatus time included. Someone who left twice counts twice.
-- Member means active or on hiatus; a suspended member counts as whatever they were before.
WITH RECURSIVE st AS (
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
ended AS (
    SELECT YEAR(join_d) AS y, TIMESTAMPDIFF(MONTH, join_d, leave_d) AS months
    FROM stints WHERE leave_d IS NOT NULL
),
ranked AS (
    SELECT e.*, ROW_NUMBER() OVER (PARTITION BY y ORDER BY months) AS rn, COUNT(*) OVER (PARTITION BY y) AS c
    FROM ended e
),
still AS (
    SELECT YEAR(join_d) AS y, COUNT(*) AS n FROM stints WHERE leave_d IS NULL GROUP BY YEAR(join_d)
)
SELECT r.y AS year_joined,
       COUNT(*) AS left_so_far,
       COALESCE(MAX(s.n), 0) AS still_members,
       MAX(CASE WHEN r.rn = CEIL(r.c * 0.25) THEN r.months END) AS quarter_left_within_months,
       ROUND(AVG(CASE WHEN r.rn IN (FLOOR((r.c + 1) / 2), CEIL((r.c + 1) / 2)) THEN r.months END), 1) AS median_months,
       MAX(CASE WHEN r.rn = CEIL(r.c * 0.75) THEN r.months END) AS three_quarters_left_within_months,
       SUM(r.months < 12) AS left_within_1_year,
       SUM(r.months >= 12 AND r.months < 36) AS left_in_years_2_and_3,
       SUM(r.months >= 36) AS left_after_3_years
FROM ranked r LEFT JOIN still s ON s.y = r.y
GROUP BY r.y ORDER BY r.y;
