# Data files

## postal-centres.csv

The centre point of each Canadian postal area (forward sortation area: the first three
characters of a postal code), used by the Statistics reports that measure how far members live
from the lab. The migration `create_postal_centres_table` loads it into the `postal_centres` table.

- **Source:** GeoNames postal code data for Canada, `CA.zip` from
  <https://download.geonames.org/export/zip/>, downloaded 16 November 2026.
- **Licence:** [Creative Commons Attribution 4.0](https://creativecommons.org/licenses/by/4.0/).
  Credit: GeoNames, <https://www.geonames.org>. The reports that use it show this credit.
- **Changes from the source:** only the postal area, place name, province, latitude and longitude
  columns are kept; codes are in capitals without spaces.

Full six-character postal codes (GeoNames `CA_full.csv.zip`) can be added to the same table: the
reports use a full-code match when there is one, and the postal area otherwise.
