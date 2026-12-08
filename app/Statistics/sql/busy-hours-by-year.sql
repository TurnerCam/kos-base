-- Busy hours by year: has the busy period shifted? Busy hours for each of the last three years
-- separately. Each year is 52 complete weeks, Monday to Sunday, Toronto time, starting on
-- {year1_from}, {year2_from} and {year3_from}, up to {heat_to}.
-- fobs_at_door: a key fob counts once for each hour of each day in which it opened a door.
-- The avg_ column divides by 52 weeks. pct_of_year is that hour's share of the year's total.
WITH RECURSIVE hours AS (
    SELECT 0 AS h UNION ALL SELECT h + 1 FROM hours WHERE h < 23
),
days AS (
    SELECT 0 AS dow UNION ALL SELECT dow + 1 FROM days WHERE dow < 6
),
years AS (
    SELECT 1 AS yr, {year1_from} AS from_d UNION ALL SELECT 2, {year2_from} UNION ALL SELECT 3, {year3_from}
),
taps AS (
    SELECT key_id, CONVERT_TZ(created_at, '+00:00', 'America/Toronto') AS t
    FROM authentications
    WHERE gatekeeper_id IN ({doors}) AND result = 'allow' AND key_id IS NOT NULL
),
fob_hours AS (   -- one row per key fob, day and hour
    SELECT DISTINCT key_id, DATE(t) AS d, HOUR(t) AS h
    FROM taps WHERE t >= {year1_from} AND t < {heat_to}
)
SELECT years.yr AS year_number, years.from_d AS year_starting,
       days.dow + 1 AS day_number,
       ELT(days.dow + 1, 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday') AS day_of_week,
       hours.h AS hour_starting,
       COUNT(f.key_id) AS fobs_at_door,
       ROUND(COUNT(f.key_id) / 52, 1) AS avg_fobs_at_door_per_week,
       ROUND(100 * COUNT(f.key_id) / SUM(COUNT(f.key_id)) OVER (PARTITION BY years.yr), 2) AS pct_of_year
FROM years CROSS JOIN days CROSS JOIN hours
LEFT JOIN fob_hours f ON f.d >= years.from_d AND f.d < years.from_d + INTERVAL 364 DAY
                     AND WEEKDAY(f.d) = days.dow AND f.h = hours.h
GROUP BY years.yr, years.from_d, days.dow, hours.h ORDER BY years.yr, days.dow, hours.h;
