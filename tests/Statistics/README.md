# Statistics suite

The Statistics reports (`app/Statistics`) are written in MySQL: window functions, recursive
queries and `CONVERT_TZ` with the `America/Toronto` zone. The default test run uses in-memory
SQLite, so these tests are skipped there and run as their own suite against a throwaway MySQL
database. Never point them at a database whose data you want to keep: `RefreshDatabase` wipes it.

The official `mysql` image includes the time zone tables. On a MySQL server without them, load
them first (`mysql_tzinfo_to_sql /usr/share/zoneinfo | mysql -u root mysql`), or `CONVERT_TZ`
returns NULL and every report is empty.

    docker network create kos-stats-test
    docker run -d --rm --name kos-stats-test-db --network kos-stats-test \
        -e MYSQL_ROOT_PASSWORD=test -e MYSQL_DATABASE=kos_test mysql:8.4
    # wait for it to accept connections, then:
    docker run --rm --network kos-stats-test -v "$PWD":/app -w /app kos-base-app:latest \
        env DB_CONNECTION=mysql DB_HOST=kos-stats-test-db DB_DATABASE=kos_test DB_USERNAME=root DB_PASSWORD=test \
        vendor/bin/phpunit --testsuite Statistics
    docker rm -f kos-stats-test-db && docker network rm kos-stats-test
