-- Weekly visits: visits to the lab in each complete Monday-to-Sunday week.
-- A visit is one key fob passing a successful ("allow") check at any door on one Toronto day. Passing
-- through several times, or through different doors, on the same day is still one visit. A key fob
-- stands in for a person: guests and tailgaters are not counted, and a member with two key fobs
-- counts as two. Denied attempts and passes with no key fob recorded are not counted.
-- visits: one per key fob per day, added up over the week (a fob used all 7 days counts 7).
-- distinct_fobs: how many different key fobs were used at least once that week.
-- {visits_from}: the Monday of the first week with a door pass. {week_start}: the last complete week.
WITH RECURSIVE weeks AS (
    SELECT {visits_from} AS w
    UNION ALL SELECT w + INTERVAL 7 DAY FROM weeks WHERE w < {week_start}
),
fob_days AS (
    SELECT DISTINCT key_id, DATE(CONVERT_TZ(created_at, '+00:00', 'America/Toronto')) AS d
    FROM authentications
    WHERE result = 'allow' AND gatekeeper_id IN ({doors}) AND key_id <> 0
),
fob_days_w AS (
    SELECT key_id, d, DATE_SUB(d, INTERVAL WEEKDAY(d) DAY) AS w FROM fob_days
)
SELECT weeks.w                    AS week_start,
       weeks.w + INTERVAL 6 DAY   AS week_end,
       COUNT(f.key_id)            AS visits,
       COUNT(DISTINCT f.key_id)   AS distinct_fobs
FROM weeks
LEFT JOIN fob_days_w f ON f.w = weeks.w
GROUP BY weeks.w ORDER BY weeks.w;
