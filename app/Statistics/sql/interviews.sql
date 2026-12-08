-- Interviews: membership interviews per month.
-- An interview is one submitted membership application. Times are stored in UTC and converted to
-- Toronto time, so an evening interview counts on the day it happened.
-- {apps_from}: the first month with an interview. {month_start}: the last complete month.
WITH RECURSIVE months AS (
    SELECT {apps_from} AS m
    UNION ALL SELECT m + INTERVAL 1 MONTH FROM months WHERE m < {month_start}
),
apps AS (
    SELECT user_id, DATE(CONVERT_TZ(created_at, '+00:00', 'America/Toronto')) AS d
    FROM form_submissions WHERE special_form = 'new_user_app'
)
SELECT DATE_FORMAT(m, '%Y-%m')   AS month,
       COUNT(a.d)                AS interviews,
       COUNT(DISTINCT a.user_id) AS distinct_applicants
FROM months
LEFT JOIN apps a ON a.d >= m AND a.d < m + INTERVAL 1 MONTH
GROUP BY m ORDER BY m;
