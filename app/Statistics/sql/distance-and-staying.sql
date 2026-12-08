-- Distance and staying: does distance from the lab go with how often members visit, or how long
-- they stay? Distance is worked out as in Distance, in wider bands, from the postal_centres table
-- (GeoNames, CC BY 4.0).
-- Members now: today's members and their visits per month over the 12 months up to {month_end}.
-- Joined since the move: people whose first membership began from March 2019 (after the move to
-- Bedford Road) up to a year before {month_end}, and whether they were still members a year later.
-- Member means active or on hiatus; a suspended member counts as whatever they were before.
-- A visit is one member with a successful pass through any door on one day, Toronto time.
WITH RECURSIVE settings AS (
    SELECT {lab_latitude} AS lab_lat, {lab_longitude} AS lab_lng
),
bands AS (
    SELECT 1 AS b, '0 to 3 km' AS label UNION ALL SELECT 2, '3 to 6 km' UNION ALL SELECT 3, '6 to 9 km'
    UNION ALL SELECT 4, '9 to 15 km' UNION ALL SELECT 5, '15 to 24 km' UNION ALL SELECT 6, 'Farther than 24 km'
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
km AS (         -- everyone with a known postal code, with distance from the lab
    SELECT u.id AS user_id,
           SQRT(POW((COALESCE(pf.latitude, pa.latitude) - s.lab_lat) * 111.32, 2)
              + POW((COALESCE(pf.longitude, pa.longitude) - s.lab_lng) * 111.32 * COS(RADIANS(s.lab_lat)), 2)) AS km
    FROM users u CROSS JOIN settings s
    LEFT JOIN postal_centres pf ON pf.code = UPPER(REPLACE(u.postal, ' ', '')) AND CHAR_LENGTH(pf.code) = 6
    LEFT JOIN postal_centres pa ON pa.code = UPPER(LEFT(REPLACE(u.postal, ' ', ''), 3))
),
banded AS (
    SELECT user_id, CASE WHEN km < 3 THEN 1 WHEN km < 6 THEN 2 WHEN km < 9 THEN 3 WHEN km < 15 THEN 4
                         WHEN km < 24 THEN 5 ELSE 6 END AS b
    FROM km WHERE km IS NOT NULL
),
now_ranked AS (
    SELECT bd.b, r.per_month, ROW_NUMBER() OVER (PARTITION BY bd.b ORDER BY r.per_month) AS rn, COUNT(*) OVER (PARTITION BY bd.b) AS c
    FROM rates r JOIN banded bd ON bd.user_id = r.user_id
),
now_part AS (
    SELECT b, COUNT(*) AS members, ROUND(AVG(per_month), 1) AS average_visits_per_month,
           ROUND(AVG(CASE WHEN rn IN (FLOOR((c + 1) / 2), CEIL((c + 1) / 2)) THEN per_month END), 1) AS median_visits_per_month,
           SUM(per_month < 1) AS visit_less_than_once_a_month
    FROM now_ranked GROUP BY b
),
joined_part AS (
    SELECT bd.b, COUNT(*) AS joined,
           SUM(EXISTS (SELECT 1 FROM stints t WHERE t.user_id = s.user_id
                         AND t.join_d <= s.join_d + INTERVAL 12 MONTH
                         AND (t.leave_d IS NULL OR t.leave_d > s.join_d + INTERVAL 12 MONTH))) AS still_members_after_1_year
    FROM stints s JOIN banded bd ON bd.user_id = s.user_id
    WHERE s.run_no = 1 AND s.join_d >= '2019-03-01' AND s.join_d <= {year_before}
    GROUP BY bd.b
)
SELECT bands.b AS row_order, bands.label AS distance_from_lab,
       COALESCE(n.members, 0) AS members_now,
       n.average_visits_per_month, n.median_visits_per_month,
       COALESCE(n.visit_less_than_once_a_month, 0) AS visit_less_than_once_a_month,
       COALESCE(j.joined, 0) AS joined_since_move,
       COALESCE(j.still_members_after_1_year, 0) AS still_members_after_1_year,
       ROUND(100 * j.still_members_after_1_year / j.joined, 1) AS pct_still_members
FROM bands LEFT JOIN now_part n ON n.b = bands.b LEFT JOIN joined_part j ON j.b = bands.b
ORDER BY bands.b;
