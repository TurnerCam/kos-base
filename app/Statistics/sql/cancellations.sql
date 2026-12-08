-- Cancellations: members who cancelled, by year from 2018, split by whether they tried a hiatus first.
-- A cancellation is a member (active or on hiatus) becoming "inactive" or "inactive-abandoned".
-- Terminations and in-memoriam are not cancellations and are left out.
-- A suspension is looked past: a member suspended and then cancelled is classified by the status
-- they had before the suspension.
-- cancelled_from_hiatus: on hiatus when they cancelled.
-- cancelled_within_year_of_hiatus: active when they cancelled, but on hiatus in the 12 months before.
-- just_cancelled: no hiatus in the 12 months before cancelling.
WITH st AS (
    SELECT s.id, s.user_id, s.status, DATE(CONVERT_TZ(s.created_at, '+00:00', 'America/Toronto')) AS d,
           CASE WHEN s.status IN ('active', 'hiatus') THEN 1 WHEN s.status = 'suspended' THEN NULL ELSE 0 END AS raw_flag
    FROM user_statuses s JOIN users u ON u.id = s.user_id
),
carried AS (      -- a suspension takes the member flag of the status before it
    SELECT t.*, COALESCE(MAX(raw_flag) OVER (PARTITION BY user_id, grp), 0) AS member
    FROM (SELECT st.*, COUNT(raw_flag) OVER (PARTITION BY user_id ORDER BY d, id) AS grp FROM st) t
),
spans AS (        -- each status with its start and end date; statuses replaced the same day are dropped
    SELECT t.*, ROW_NUMBER() OVER (PARTITION BY user_id ORDER BY start_d, id) AS n FROM (
        SELECT id, user_id, status, member, d AS start_d, LEAD(d) OVER (PARTITION BY user_id ORDER BY d, id) AS end_d
        FROM carried) t
    WHERE end_d IS NULL OR end_d > start_d
),
cancelled AS (    -- a member span followed by an inactive or inactive-abandoned span
    SELECT c.user_id, c.start_d AS left_d, c.n,
           (SELECT b.status FROM spans b WHERE b.user_id = c.user_id AND b.n < c.n AND b.status <> 'suspended'
             ORDER BY b.n DESC LIMIT 1) AS status_before
    FROM spans c JOIN spans p ON p.user_id = c.user_id AND p.n = c.n - 1
    WHERE c.member = 0 AND p.member = 1 AND c.status IN ('inactive', 'inactive-abandoned')
      AND c.start_d >= '2018-01-01' AND c.start_d <= {month_end}
),
classified AS (
    SELECT c.*,
           EXISTS (SELECT 1 FROM spans h WHERE h.user_id = c.user_id AND h.n < c.n AND h.status = 'hiatus'
                     AND h.end_d > c.left_d - INTERVAL 1 YEAR) AS hiatus_in_last_year,
           EXISTS (SELECT 1 FROM spans h WHERE h.user_id = c.user_id AND h.n < c.n AND h.status = 'hiatus') AS any_hiatus
    FROM cancelled c
)
SELECT YEAR(left_d)                                                         AS year,
       COUNT(*)                                                             AS cancellations,
       SUM(status_before = 'hiatus')                                        AS cancelled_from_hiatus,
       SUM(status_before <> 'hiatus' AND hiatus_in_last_year)               AS cancelled_within_year_of_hiatus,
       SUM(status_before = 'hiatus' OR hiatus_in_last_year)                 AS tried_hiatus_first,
       SUM(NOT (status_before = 'hiatus' OR hiatus_in_last_year))           AS just_cancelled,
       SUM(NOT (status_before = 'hiatus' OR hiatus_in_last_year) AND any_hiatus) AS of_which_had_older_hiatus,
       ROUND(100 * SUM(status_before = 'hiatus' OR hiatus_in_last_year) / COUNT(*), 1)       AS pct_tried_hiatus_first,
       ROUND(100 * SUM(NOT (status_before = 'hiatus' OR hiatus_in_last_year)) / COUNT(*), 1) AS pct_just_cancelled
FROM classified
GROUP BY YEAR(left_d) ORDER BY 1;
