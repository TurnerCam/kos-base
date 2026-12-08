-- Laser use: sessions on the Laser Cutter in each complete Monday-to-Sunday week.
-- A session is a successful ("allow") check at the Laser Cutter. Repeat taps by the same key fob
-- less than a minute after its previous tap are part of the same session.
-- kOS does not record how long a laser session lasts (the start and end times it stores are the
-- same), so this counts sessions only.
-- {laser}: the Laser Cutter's gatekeeper. {laser_from}: the Monday of its first week of use.
WITH RECURSIVE weeks AS (
    SELECT {laser_from} AS w
    UNION ALL SELECT w + INTERVAL 7 DAY FROM weeks WHERE w < {week_start}
),
taps AS (
    SELECT key_id, created_at,
           LAG(created_at) OVER (PARTITION BY key_id ORDER BY created_at, id) AS prev_tap
    FROM authentications
    WHERE gatekeeper_id = {laser} AND result = 'allow'
),
by_week AS (
    SELECT key_id,
           (prev_tap IS NULL OR TIMESTAMPDIFF(SECOND, prev_tap, created_at) >= 60) AS new_session,
           DATE_SUB(DATE(CONVERT_TZ(created_at, '+00:00', 'America/Toronto')),
                    INTERVAL WEEKDAY(DATE(CONVERT_TZ(created_at, '+00:00', 'America/Toronto'))) DAY) AS w
    FROM taps
)
SELECT weeks.w                               AS week_start,
       weeks.w + INTERVAL 6 DAY              AS week_end,
       COALESCE(SUM(b.new_session), 0)       AS sessions,
       COUNT(b.key_id)                       AS successful_taps,
       COUNT(DISTINCT b.key_id)              AS distinct_fobs
FROM weeks
LEFT JOIN by_week b ON b.w = weeks.w
GROUP BY weeks.w ORDER BY weeks.w;
