-- Distance: members by straight-line distance from the lab, in rings.
-- Needs the postal_centres table: the centre point of each postal area (GeoNames, CC BY 4.0).
-- Each member is placed at the centre of their postal code: the full six-character code when the
-- table has it, otherwise the postal area (the first three characters).
-- Distance is flat-map straight line: 111.32 km per degree of latitude, and the same times
-- cos(latitude of the lab) per degree of longitude. Good to well under 1% at these distances.
-- Rings are folded into one "Farther than" row from the point where every later ring has fewer
-- than {small_ring} members.
-- Member means active or on hiatus; a suspended member counts as whatever they were before.
WITH RECURSIVE settings AS (
    SELECT {lab_latitude} AS lab_lat,
           {lab_longitude} AS lab_lng,
           {ring_km} AS ring_km,
           {small_ring} AS small_ring
),
st AS (
    SELECT s.id, s.user_id, s.status, DATE(CONVERT_TZ(s.created_at, '+00:00', 'America/Toronto')) AS d,
           CASE WHEN s.status IN ('active', 'hiatus') THEN 1 WHEN s.status = 'suspended' THEN NULL ELSE 0 END AS raw_flag
    FROM user_statuses s JOIN users u ON u.id = s.user_id
),
carried AS (  -- a suspension takes the member flag of the status before it
    SELECT t.*, COALESCE(MAX(raw_flag) OVER (PARTITION BY user_id, grp), 0) AS member
    FROM (SELECT st.*, COUNT(raw_flag) OVER (PARTITION BY user_id ORDER BY d, id) AS grp FROM st) t
),
spans AS (    -- each status with the date it started and the date the next one started
    SELECT user_id, member, d AS start_d, LEAD(d) OVER (PARTITION BY user_id ORDER BY d, id) AS end_d
    FROM carried
),
real_spans AS (  -- up to {month_end}, without same-day spans that were replaced at once
    SELECT * FROM spans WHERE start_d <= {month_end} AND (end_d IS NULL OR end_d > start_d)
),
current_members AS (
    SELECT user_id, (SELECT c.status FROM carried c WHERE c.user_id = r.user_id AND c.d <= {month_end}
                       AND c.status <> 'suspended' ORDER BY c.d DESC, c.id DESC LIMIT 1) AS status
    FROM real_spans r
    WHERE member = 1 AND (end_d IS NULL OR end_d > {month_end})
),
located AS (     -- each member with the centre point of their postal code
    SELECT m.user_id, m.status,
           COALESCE(pf.latitude, pa.latitude) AS lat, COALESCE(pf.longitude, pa.longitude) AS lng
    FROM current_members m
    JOIN users u ON u.id = m.user_id
    LEFT JOIN postal_centres pf ON pf.code = UPPER(REPLACE(u.postal, ' ', '')) AND CHAR_LENGTH(pf.code) = 6
    LEFT JOIN postal_centres pa ON pa.code = UPPER(LEFT(REPLACE(u.postal, ' ', ''), 3))
),
ringed AS (
    SELECT l.user_id, l.status,
           FLOOR(SQRT(POW((l.lat - s.lab_lat) * 111.32, 2)
                    + POW((l.lng - s.lab_lng) * 111.32 * COS(RADIANS(s.lab_lat)), 2)) / s.ring_km) AS ring
    FROM located l CROSS JOIN settings s
),
per_ring AS (
    SELECT ring, COUNT(*) AS n FROM ringed WHERE ring IS NOT NULL GROUP BY ring
),
cut AS (         -- the first ring of the "Farther than" group
    SELECT COALESCE(MAX(p.ring) + 1, 0) AS first_far
    FROM per_ring p CROSS JOIN settings s WHERE p.n >= s.small_ring
),
rings AS (
    SELECT 0 AS ring UNION ALL SELECT ring + 1 FROM rings, cut WHERE ring + 1 <= cut.first_far
),
labelled AS (
    SELECT r.user_id, r.status,
           CASE WHEN r.ring IS NULL THEN NULL ELSE LEAST(r.ring, cut.first_far) END AS row_ring
    FROM ringed r CROSS JOIN cut
)
SELECT rings.ring + 1 AS ring,
       CASE WHEN rings.ring = cut.first_far THEN CONCAT('Farther than ', rings.ring * s.ring_km, ' km')
            ELSE CONCAT(rings.ring * s.ring_km, ' to ', (rings.ring + 1) * s.ring_km, ' km') END AS distance_from_lab,
       COUNT(l.user_id) AS members,
       COALESCE(SUM(l.status = 'active'), 0) AS active,
       COALESCE(SUM(l.status = 'hiatus'), 0) AS on_hiatus,
       SUM(COUNT(l.user_id)) OVER (ORDER BY rings.ring) AS members_within_this_distance
FROM rings CROSS JOIN cut CROSS JOIN settings s
LEFT JOIN labelled l ON l.row_ring = rings.ring
GROUP BY rings.ring, cut.first_far, s.ring_km
UNION ALL
SELECT NULL, 'Postal code not known', COUNT(*), COALESCE(SUM(status = 'active'), 0), COALESCE(SUM(status = 'hiatus'), 0), NULL
FROM labelled WHERE row_ring IS NULL
ORDER BY ring IS NULL, ring;
