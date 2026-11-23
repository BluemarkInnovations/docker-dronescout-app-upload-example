# Docker DroneScout pro app data upload example

[![Software License][ico-license]](LICENSE)

## What is it?

A basic reference server for the **Push to External Server** feature of the [DroneScout pro app](https://dronescout.pro/). It receives the drones that the app detects and stores them in a MariaDB (MySQL) database. It is based on PHP-FPM, nginx, MariaDB and phpMyAdmin. You need a Platinum subscription in the app.

It is meant as a starting point for your own server: all logic is in one file, [public/index.php](public/index.php). The message format is described [below](#message-format).

## Installation

You need [Docker][install-docker] with Docker Compose v2.

``` bash
git clone https://github.com/BluemarkInnovations/docker-dronescout-app-upload-example
cd docker-dronescout-app-upload-example
cp .env.example .env
```

Edit `.env` and set:

- `APP_USERNAME` and `APP_PASSWORD`: the login that you enter in the app.
- `DB_PASSWORD` and `DB_ROOT_PASSWORD`: the database passwords.

There are no default passwords; the server doesn't start without them. Then start it:

``` bash
docker compose up -d
```

The server now listens on port 8080 (`WEB_PORT` in `.env`).

## HTTPS

Over plain HTTP, anyone on the network path can read the password, drone positions and pilot positions. Use plain HTTP only for testing on your own network, and HTTPS for anything reachable from the internet. Two ways:

**a) A reverse proxy on the same machine** (Caddy, nginx, Traefik, ...) that forwards to port 8080. Set `WEB_PORT=127.0.0.1:8080` in `.env`, so that port isn't reachable from outside.

**b) [nginx-proxy](https://github.com/nginx-proxy/nginx-proxy) with [acme-companion](https://github.com/nginx-proxy/acme-companion)**. Set `DOMAIN` and `LETSENCRYPT_EMAIL` in `.env`. The proxy and this server need a network in common; create it once (the last word is the name of your proxy container):

``` bash
docker network create nginx-proxy
docker network connect nginx-proxy nginx-proxy
```

Then start with the extra file (needs Docker Compose 2.24.4 or newer):

``` bash
docker compose -f docker-compose.yml -f docker-compose.proxy.yml up -d
```

## Set up the app

In **Preferences**, under **Push to External Server**, choose **Own server** and enter:

- Server: the full address **including `https://` or `http://`**, e.g. `https://push.example.com` or `http://192.168.1.10:8080`
- Username and password: `APP_USERNAME` and `APP_PASSWORD`

Press **Test server**. It checks the connection, the login and the database. Then switch the feature on with **Enable**.

## View the data

Detections are in the table **data**. phpMyAdmin is at http://127.0.0.1:8081, only on the machine itself; log in with user `dronescout` and `DB_PASSWORD`. From another computer, use an SSH tunnel: `ssh -L 8081:127.0.0.1:8081 your-server`.

Some columns that need explanation:

| Column | Meaning |
| --- | --- |
| `received_at` | Time of the server, UTC |
| `timestamp` | Time of the detection on the phone, **in the phone's own time zone** |
| `timestamp_utc` | The same in UTC (app version 26.11.1 and newer) |
| `sensor_timestamp` | Time that the phone first sent it, UTC |
| `serial_number`, `id_type` | The drone's ID. Not always a serial number: can be a CAA registration, UTM or session ID |
| `standard` | `astmAsdStan` (ASTM F3411 / EN 4709-002), `gb46750` (China) or `infoDrone` (France) |
| `sensor_source`, `sensor_latitude`, `sensor_longitude` | The phone that received the drone: ID of the app installation and last known position |

Empty (`NULL`) means: not broadcast by the drone.

## Message format

One HTTP `POST` per detection, at most one per second per drone and phone:

- `Content-Type: application/json`, `Content-Encoding: gzip`
- HTTP Basic authentication
- Body: see [examples/detection.json](examples/detection.json). `metadata.source` is 0 = Bluetooth Legacy, 1 = Bluetooth Long Range, 2 = Wi-Fi NaN, 3 = Wi-Fi Beacon, 4 = unknown. Units are metres, m/s and degrees. New fields can be added, so ignore fields you don't know.

If you write your own server:

- **Answer 200 within a second.** Answer 5xx only if the app should send the detection again later.
- **Expect missing fields.** Every message part can be `null`, e.g. `locationMessage` without a position or `systemDataMessage` without an operator location.
- **Expect duplicates.** If there is no connection, no answer in time or a 5xx answer, the app sends the detection again later, for up to 24 hours. This example skips detections that are already stored.
- **`lastUpdate` is the local time of the phone, without time zone.** Use `lastUpdateUtc` if it is present.
- **App versions before 26.11.1:**
  - There is no `lastUpdateUtc`.
  - Accented letters are in ISO 8859-1 instead of UTF-8; other scripts are corrupted.
  - Only 200 counts as received, not 201 or 204.
  - A detection that gets a 5xx answer on the first attempt is lost.
  - Detections that are sent again don't say which phone received the drone (no `sensor`). If the drone has no serial number but another ID, such as a CAA registration, `serialNumber` is `null`; read the ID from `basicIdMessages`.
- **Test server** sends `{"api": "health", ...}`, once with the right and once with a wrong password. Answer 200, and 401 for the wrong password.

Send the example message yourself:

``` bash
gzip -c examples/detection.json | curl -u 'APP_USERNAME:APP_PASSWORD' \
  -H 'Content-Type: application/json' -H 'Content-Encoding: gzip' \
  --data-binary @- http://127.0.0.1:8080/
```

## Troubleshooting

- `docker compose logs php web` shows the requests and errors.
- `LOG_PAYLOADS=1` in `.env`, followed by `docker compose up -d`, also writes every message to that log. Switch it off after testing.
- **Database error** (503): right after the first start, wait until the database is ready. Otherwise, check that `DB_PASSWORD` is the password the database was created with.

## Personal data

Pilot positions, operator IDs and the position of the phone can be personal data. Store them no longer than needed, for example by running this daily:

``` sql
DELETE FROM data WHERE received_at < UTC_TIMESTAMP() - INTERVAL 30 DAY;
```

## Upgrading from the 2025 version

The old version had passwords that are public on GitHub, and phpMyAdmin was reachable from outside. If you used those passwords on a server that is reachable from the internet, change them.

1. Back up the database, with your own root password:
   `docker compose exec -T db sh -c 'mariadb-dump -uroot -p"$MYSQL_ROOT_PASSWORD" data' > backup.sql`
2. Check the version of your database: `docker compose exec db mariadb --version`. If it is newer than 12.3, change the image in the new `docker-compose.yml` to your version: a database can't go back to an older version.
3. `docker compose down`, and get the new version. Your changes to the old `docker-compose.yml` and `public/index.php` move to `.env`.
4. Create `.env`. Use your **existing** database passwords.
5. Start it and upgrade the table. Existing rows are kept:

   ``` bash
   docker compose up -d --build
   docker compose exec -T db sh -c 'mariadb -uroot -p"$MARIADB_ROOT_PASSWORD"' < sql_upgrade/2026.sql
   ```

6. Press **Test server** in the app. Delete `public/data.log` if it is still there.

## License

The MIT License (MIT). Please see [License File](LICENSE) for more information.

[ico-license]: https://img.shields.io/badge/license-MIT-brightgreen.svg?style=flat-square
[install-docker]: https://docs.docker.com/engine/install/
