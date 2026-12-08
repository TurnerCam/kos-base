-- Evening arrivals: is evening attendance up since skill-group nights started in 2026?
-- Counts key fobs that opened a door between 6:00 pm and 7:59 pm, Toronto time, on each weekday.
-- A key fob counts once per evening. Each year covers January to the same month as the last
-- complete month ({month_end}), so the years compare.
-- per_week divides by the number of that weekday with any door use in the period.
-- all_day_per_week is every key fob using a door that day, for comparison.
WITH taps AS (
    SELECT key_id, CONVERT_TZ(created_at, '+00:00', 'America/Toronto') AS t
    FROM authentications
    WHERE gatekeeper_id IN ({doors}) AND result = 'allow' AND key_id IS NOT NULL
),
days AS (        -- one row per key fob per day, flagged if it came in between 6 and 8 pm
    SELECT key_id, DATE(t) AS d, MAX(HOUR(t) IN (18, 19)) AS evening
    FROM taps
    WHERE YEAR(t) BETWEEN {first_year} AND {last_year} AND MONTH(t) <= {month_number} AND t < {next_month}
    GROUP BY key_id, DATE(t)
),
per_day AS (
    SELECT YEAR(d) AS y, WEEKDAY(d) AS dow, d, SUM(evening) AS evening_fobs, COUNT(*) AS all_fobs
    FROM days GROUP BY YEAR(d), WEEKDAY(d), d
)
SELECT y AS year, dow + 1 AS day_number,
       ELT(dow + 1, 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday') AS day_of_week,
       SUM(evening_fobs) AS evening_arrivals,
       ROUND(SUM(evening_fobs) / COUNT(*), 1) AS evening_arrivals_per_week,
       ROUND(SUM(all_fobs) / COUNT(*), 1) AS all_day_per_week,
       ROUND(100 * SUM(evening_fobs) / SUM(all_fobs), 1) AS pct_of_day_in_evening
FROM per_day
GROUP BY y, dow ORDER BY y, dow;
