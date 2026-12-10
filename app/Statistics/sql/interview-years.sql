-- Interview years: the people interviewed in each calendar year and what happened to them, for the
-- yearly table under Interview outcomes. Same outcomes as interview-outcomes.sql, known on
-- {month_end}: joined (became active after the interview), did_not_join (everyone else, except
-- applicants interviewed in the last 90 days who may still join; those are not counted here).
-- Every year from the first interview ({apps_from}) to the year of the last complete month
-- ({month_end}), so the current year is included once it has one complete month.
-- The *_to_month columns count only interviews in January to {month_number}, so a part year can be
-- compared with the same months of the year before.
WITH RECURSIVE years AS (
    SELECT YEAR({apps_from}) AS y
    UNION ALL SELECT y + 1 FROM years WHERE y < YEAR({month_end})
),
st AS (
    SELECT s.id, s.user_id, s.status, DATE(CONVERT_TZ(s.created_at, '+00:00', 'America/Toronto')) AS d
    FROM user_statuses s JOIN users u ON u.id = s.user_id
),
latest AS (   -- each member's status on {month_end}
    SELECT user_id, status FROM (
        SELECT user_id, status, ROW_NUMBER() OVER (PARTITION BY user_id ORDER BY d DESC, id DESC) AS rn
        FROM st WHERE d <= {month_end}) t WHERE rn = 1
),
apps AS (
    SELECT id, user_id, d, LEAD(d) OVER (PARTITION BY user_id ORDER BY d, id) AS next_d
    FROM (SELECT id, user_id, DATE(CONVERT_TZ(created_at, '+00:00', 'America/Toronto')) AS d
          FROM form_submissions WHERE special_form = 'new_user_app') f
),
outcome AS (
    SELECT a.id, a.d,
           (SELECT MIN(s.d) FROM st s
             WHERE s.user_id = a.user_id AND s.status = 'active' AND s.d >= a.d AND s.d <= {month_end}
               AND (a.next_d IS NULL OR s.d < a.next_d)) IS NOT NULL AS joined,
           COALESCE(l.status = 'applicant' AND DATEDIFF({month_end}, a.d) <= 90, 0) AS waiting
    FROM apps a LEFT JOIN latest l ON l.user_id = a.user_id
    WHERE a.d >= {apps_from} AND a.d <= {month_end}
)
SELECT years.y                                                                  AS year,
       COUNT(o.id)                                                              AS interviews,
       COALESCE(SUM(o.joined), 0)                                               AS joined,
       COALESCE(SUM(NOT o.joined AND NOT o.waiting), 0)                         AS did_not_join,
       COALESCE(SUM(MONTH(o.d) <= {month_number}), 0)                           AS interviews_to_month,
       COALESCE(SUM(o.joined AND MONTH(o.d) <= {month_number}), 0)              AS joined_to_month,
       COALESCE(SUM(NOT o.joined AND NOT o.waiting AND MONTH(o.d) <= {month_number}), 0) AS did_not_join_to_month
FROM years LEFT JOIN outcome o ON YEAR(o.d) = years.y
GROUP BY years.y ORDER BY years.y;
