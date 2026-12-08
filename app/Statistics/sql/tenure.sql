-- Tenure: today's members by how long ago they first became a member.
-- Member means status active or on hiatus; a suspended member counts as whatever they were before.
-- Length runs from the first day a person was ever a member to {month_end}, in completed years.
-- A person who left and came back is counted from the first time they joined; without_a_break
-- counts those who have been a member the whole time since. Time on hiatus counts.
WITH RECURSIVE yrs AS (
    SELECT 0 AS y UNION ALL SELECT y + 1 FROM yrs WHERE y < {max_years}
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
    SELECT user_id FROM real_spans
    WHERE member = 1 AND (end_d IS NULL OR end_d > {month_end})
),
per_member AS (
    SELECT c.user_id,
           (SELECT MIN(s.start_d) FROM real_spans s WHERE s.user_id = c.user_id AND s.member = 1) AS first_d,
           (SELECT MAX(s.start_d) FROM real_spans s WHERE s.user_id = c.user_id AND s.member = 0
              AND s.start_d > (SELECT MIN(m.start_d) FROM real_spans m WHERE m.user_id = c.user_id AND m.member = 1)) AS last_gap_d
    FROM current_members c
),
lengths AS (
    SELECT TIMESTAMPDIFF(YEAR, first_d, {month_end}) AS yrs, YEAR(first_d) AS first_year, first_d,
           last_gap_d IS NULL AS unbroken
    FROM per_member
)
SELECT yrs.y AS completed_years,
       CASE WHEN yrs.y = 0 THEN 'under 1 year' WHEN yrs.y = 1 THEN '1 year' ELSE CONCAT(yrs.y, ' years') END AS length_of_membership,
       COUNT(l.yrs) AS members,
       COALESCE(SUM(l.unbroken), 0) AS without_a_break,
       COALESCE(SUM(NOT l.unbroken), 0) AS left_and_returned,
       COALESCE(SUM(l.first_year = 2009), 0) AS first_joined_in_2009,
       SUM(COUNT(l.yrs)) OVER (ORDER BY yrs.y DESC) AS members_this_long_or_longer
FROM yrs LEFT JOIN lengths l ON l.yrs = yrs.y
GROUP BY yrs.y ORDER BY yrs.y;
