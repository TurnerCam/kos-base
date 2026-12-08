-- Retention: of the people interviewed in each quarter and then admitted, how many were still
-- members 6, 12, 24 and 36 months after their admission date, and on {month_end}.
-- Member means status active or on hiatus. A suspended member counts as whatever they were before
-- the suspension. A person who left and came back counts as a member at any date they were back.
-- A cell is empty when not everyone in that quarter has reached that many months yet.
WITH RECURSIVE quarters AS (
    SELECT {apps_quarter} AS q
    UNION ALL SELECT q + INTERVAL 3 MONTH FROM quarters WHERE q < {last_quarter}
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
    SELECT user_id, status, member, d AS start_d, LEAD(d) OVER (PARTITION BY user_id ORDER BY d, id) AS end_d
    FROM carried
),
apps AS (
    SELECT id, user_id, d, LEAD(d) OVER (PARTITION BY user_id ORDER BY d, id) AS next_d
    FROM (SELECT id, user_id, DATE(CONVERT_TZ(created_at, '+00:00', 'America/Toronto')) AS d
          FROM form_submissions WHERE special_form = 'new_user_app') f
),
admitted AS (
    SELECT * FROM (
        SELECT a.id, a.user_id, DATE(CONCAT(YEAR(a.d), '-', LPAD(QUARTER(a.d) * 3 - 2, 2, '0'), '-01')) AS q,
               (SELECT MIN(s.d) FROM st s
                 WHERE s.user_id = a.user_id AND s.status = 'active' AND s.d >= a.d AND s.d <= {month_end}
                   AND (a.next_d IS NULL OR s.d < a.next_d)) AS admitted_d
        FROM apps a WHERE a.d >= {apps_quarter} AND a.d < {quarter_after}) t
    WHERE admitted_d IS NOT NULL
),
checks AS (
    SELECT a.id, a.q, c.label, c.at_d, c.at_d <= {month_end} AS reached,
           EXISTS (SELECT 1 FROM spans sp WHERE sp.user_id = a.user_id AND sp.member = 1
                     AND sp.start_d <= c.at_d AND (sp.end_d IS NULL OR sp.end_d > c.at_d)) AS is_member
    FROM admitted a
    JOIN LATERAL (
        SELECT 'm6'  AS label, a.admitted_d + INTERVAL 6  MONTH AS at_d UNION ALL
        SELECT 'm12', a.admitted_d + INTERVAL 12 MONTH UNION ALL
        SELECT 'm24', a.admitted_d + INTERVAL 24 MONTH UNION ALL
        SELECT 'm36', a.admitted_d + INTERVAL 36 MONTH UNION ALL
        SELECT 'now', {month_end}
    ) c
)
SELECT CONCAT(YEAR(qs.q), ' Q', QUARTER(qs.q)) AS quarter,
       qs.q                                    AS quarter_start,
       COUNT(DISTINCT c.id)                    AS admitted,
       IF(SUM(c.label = 'm6'  AND NOT c.reached) = 0, SUM(c.label = 'm6'  AND c.is_member), NULL) AS members_after_6_months,
       IF(SUM(c.label = 'm12' AND NOT c.reached) = 0, SUM(c.label = 'm12' AND c.is_member), NULL) AS members_after_12_months,
       IF(SUM(c.label = 'm24' AND NOT c.reached) = 0, SUM(c.label = 'm24' AND c.is_member), NULL) AS members_after_24_months,
       IF(SUM(c.label = 'm36' AND NOT c.reached) = 0, SUM(c.label = 'm36' AND c.is_member), NULL) AS members_after_36_months,
       COALESCE(SUM(c.label = 'now' AND c.is_member), 0)                                          AS members_now
FROM quarters qs
LEFT JOIN checks c ON c.q = qs.q
GROUP BY qs.q ORDER BY qs.q;
