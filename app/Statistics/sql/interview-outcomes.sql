-- Interview outcomes: what happened to the people interviewed in each quarter.
-- admitted: the applicant's status became "active" on or after the interview (and before any later
--   interview of the same person). Outcomes are as known on {month_end}.
-- still_applicant: not admitted, still an applicant on {month_end}, and interviewed no more than 90
--   days before that date.
-- did_not_join: everyone else: people not accepted, people who changed their minds, and applicants
--   left open past the 90 days they have to join. kOS records no approval date, so the 90 days are
--   counted from the interview.
-- {apps_quarter}: the first quarter with an interview. {last_quarter}: the last complete quarter;
-- {quarter_after}: the day after it.
WITH RECURSIVE quarters AS (
    SELECT {apps_quarter} AS q
    UNION ALL SELECT q + INTERVAL 3 MONTH FROM quarters WHERE q < {last_quarter}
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
    SELECT a.id, a.user_id, a.d,
           (SELECT MIN(s.d) FROM st s
             WHERE s.user_id = a.user_id AND s.status = 'active' AND s.d >= a.d AND s.d <= {month_end}
               AND (a.next_d IS NULL OR s.d < a.next_d)) AS admitted_d
    FROM apps a
    WHERE a.d >= {apps_quarter} AND a.d < {quarter_after}
),
ranked AS (
    SELECT o.*, DATE(CONCAT(YEAR(o.d), '-', LPAD(QUARTER(o.d) * 3 - 2, 2, '0'), '-01')) AS q,
           DATEDIFF(o.admitted_d, o.d) AS days
    FROM outcome o
),
med AS (      -- median days from interview to admission, per quarter
    SELECT q, AVG(days) AS median_days FROM (
        SELECT q, days, ROW_NUMBER() OVER (PARTITION BY q ORDER BY days) AS rn, COUNT(*) OVER (PARTITION BY q) AS n
        FROM ranked WHERE admitted_d IS NOT NULL) t
    WHERE rn IN (FLOOR((n + 1) / 2), FLOOR((n + 2) / 2)) GROUP BY q
)
SELECT CONCAT(YEAR(qs.q), ' Q', QUARTER(qs.q))                                   AS quarter,
       qs.q                                                                      AS quarter_start,
       COUNT(r.id)                                                               AS interviews,
       COUNT(r.admitted_d)                                                       AS admitted,
       COALESCE(SUM(r.admitted_d IS NULL AND l.status = 'applicant' AND DATEDIFF({month_end}, r.d) <= 90), 0)         AS still_applicant,
       COUNT(r.id) - COUNT(r.admitted_d) - COALESCE(SUM(r.admitted_d IS NULL AND l.status = 'applicant' AND DATEDIFF({month_end}, r.d) <= 90), 0) AS did_not_join,
       ROUND(100 * COUNT(r.admitted_d) / NULLIF(COUNT(r.id), 0), 1)              AS pct_admitted,
       ROUND(MAX(m.median_days), 1)                                              AS median_days_to_admission
FROM quarters qs
LEFT JOIN ranked r ON r.q = qs.q
LEFT JOIN latest l ON l.user_id = r.user_id
LEFT JOIN med m ON m.q = qs.q
GROUP BY qs.q ORDER BY qs.q;
