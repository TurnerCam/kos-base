-- Membership: members at the end of each month, and how many joined and left.
-- Member means status active or on hiatus (a suspended member counts as whatever they were before).
-- joined: people who became a member during the month (first time or returning).
-- left: people who stopped being a member during the month.
-- In the lab's real history, no departures were recorded before February 2017.
-- {history_from}: the first month of status history. {month_start}: the last complete month.
WITH RECURSIVE months AS (
    SELECT {history_from} AS m
    UNION ALL SELECT m + INTERVAL 1 MONTH FROM months WHERE m < {month_start}
),
st AS (
    SELECT s.id, s.user_id, s.status, DATE(CONVERT_TZ(s.created_at, '+00:00', 'America/Toronto')) AS d,
           CASE WHEN s.status IN ('active', 'hiatus') THEN 1 WHEN s.status = 'suspended' THEN NULL ELSE 0 END AS raw_flag
    FROM user_statuses s JOIN users u ON u.id = s.user_id
),
carried AS (
    SELECT t.*, COALESCE(MAX(raw_flag) OVER (PARTITION BY user_id, grp), 0) AS member
    FROM (SELECT st.*, COUNT(raw_flag) OVER (PARTITION BY user_id ORDER BY d, id) AS grp FROM st) t
),
spans AS (
    SELECT * FROM (
        SELECT user_id, status, member, d AS start_d, LEAD(d) OVER (PARTITION BY user_id ORDER BY d, id) AS end_d
        FROM carried) t
    WHERE end_d IS NULL OR end_d > start_d      -- drop statuses replaced on the same day
),
changes AS (
    SELECT user_id, start_d, member, COALESCE(LAG(member) OVER (PARTITION BY user_id ORDER BY start_d), 0) AS was_member
    FROM spans
)
SELECT DATE_FORMAT(mo.m, '%Y-%m') AS month,
       (SELECT COUNT(*) FROM spans sp WHERE sp.member = 1 AND sp.start_d <= LAST_DAY(mo.m) AND (sp.end_d IS NULL OR sp.end_d > LAST_DAY(mo.m))) AS members_at_month_end,
       (SELECT COUNT(*) FROM spans sp WHERE sp.status = 'hiatus' AND sp.start_d <= LAST_DAY(mo.m) AND (sp.end_d IS NULL OR sp.end_d > LAST_DAY(mo.m))) AS of_which_on_hiatus,
       (SELECT COUNT(*) FROM changes c WHERE c.member = 1 AND c.was_member = 0 AND c.start_d >= mo.m AND c.start_d <= LAST_DAY(mo.m)) AS joined,
       (SELECT COUNT(*) FROM changes c WHERE c.member = 0 AND c.was_member = 1 AND c.start_d >= mo.m AND c.start_d <= LAST_DAY(mo.m)) AS `left`
FROM months mo ORDER BY mo.m;
