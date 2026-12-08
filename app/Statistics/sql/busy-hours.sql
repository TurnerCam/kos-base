-- Busy hours: which days of the week and hours of the day the lab is busiest, over the last
-- {heat_weeks} complete weeks, Toronto time ({heat_from} up to {heat_to}).
-- The doors record people coming in, not leaving, so this shows when people arrive or pass
-- through a door, not how many are inside.
-- fobs_at_door: a key fob counts once for each hour of each day in which it opened a door.
-- arrivals: only the first door pass of each key fob on each day.
-- The avg_ columns divide by the number of weeks, giving a typical week.
WITH RECURSIVE hours AS (
    SELECT 0 AS h UNION ALL SELECT h + 1 FROM hours WHERE h < 23
),
days AS (
    SELECT 0 AS dow UNION ALL SELECT dow + 1 FROM days WHERE dow < 6
),
taps AS (
    SELECT key_id, CONVERT_TZ(created_at, '+00:00', 'America/Toronto') AS t
    FROM authentications
    WHERE gatekeeper_id IN ({doors}) AND result = 'allow' AND key_id IS NOT NULL
),
fob_hours AS (   -- one row per key fob, day and hour
    SELECT key_id, d, h, h = MIN(h) OVER (PARTITION BY key_id, d) AS is_arrival
    FROM (SELECT DISTINCT key_id, DATE(t) AS d, HOUR(t) AS h
          FROM taps WHERE t >= {heat_from} AND t < {heat_to}) x
)
SELECT days.dow + 1 AS day_number,
       ELT(days.dow + 1, 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday') AS day_of_week,
       hours.h AS hour_starting,
       COUNT(f.key_id) AS fobs_at_door,
       COALESCE(SUM(f.is_arrival), 0) AS arrivals,
       ROUND(COUNT(f.key_id) / {heat_weeks}, 1) AS avg_fobs_at_door_per_week,
       ROUND(COALESCE(SUM(f.is_arrival), 0) / {heat_weeks}, 1) AS avg_arrivals_per_week
FROM days CROSS JOIN hours
LEFT JOIN fob_hours f ON WEEKDAY(f.d) = days.dow AND f.h = hours.h
GROUP BY days.dow, hours.h ORDER BY days.dow, hours.h;
