-- Statuses: every member record by its status on {month_end}, worked out from the status history.
-- A suspended member is counted as active: suspensions are for the Board only.
-- 90-day rule: someone still listed as an applicant more than 90 days after their latest interview
-- is counted as applicant-abandoned. kOS records no approval date, so the 90 days are counted from
-- the interview.
WITH latest AS (
    SELECT user_id, status FROM (
        SELECT s.user_id, s.status,
               ROW_NUMBER() OVER (PARTITION BY s.user_id ORDER BY DATE(CONVERT_TZ(s.created_at, '+00:00', 'America/Toronto')) DESC, s.id DESC) AS rn
        FROM user_statuses s JOIN users u ON u.id = s.user_id
        WHERE DATE(CONVERT_TZ(s.created_at, '+00:00', 'America/Toronto')) <= {month_end}) t
    WHERE rn = 1
),
interviews AS (
    SELECT user_id, MAX(DATE(CONVERT_TZ(created_at, '+00:00', 'America/Toronto'))) AS last_interview
    FROM form_submissions
    WHERE special_form = 'new_user_app' AND DATE(CONVERT_TZ(created_at, '+00:00', 'America/Toronto')) <= {month_end}
    GROUP BY user_id
)
SELECT IF(l.status = 'applicant' AND DATEDIFF({month_end}, i.last_interview) > 90, 'applicant-abandoned',
          IF(l.status = 'suspended', 'active', l.status)) AS status,
       COUNT(*) AS people,
       SUM(l.status = 'applicant' AND DATEDIFF({month_end}, i.last_interview) > 90) AS of_which_moved_by_90_day_rule
FROM latest l LEFT JOIN interviews i ON i.user_id = l.user_id
GROUP BY 1 ORDER BY people DESC;
