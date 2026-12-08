# Deploying Jale

Jale runs on one server with Docker Compose. `compose.prod.yaml` starts six services:

| Service | What it does |
| --- | --- |
| `app` | Caddy and PHP (FrankenPHP). Gets its HTTPS certificate from Let's Encrypt and renews it. |
| `queue` | Runs queued work: emails, the confirmation of each payment with Pey and the check of each pending charge. |
| `scheduler` | Runs the Laravel scheduler every minute. It queues a check with Pey for each charge that is about to expire or already has (`jale:reconcile-payments`). If it stops, lost webhooks are not recovered and charges nobody paid never expire. |
| `postgres` | The database. No port is published. |
| `redis` | Cache, sessions, queues and locks. Runs with `noeviction`. |
| `backup` | Dumps the database once a day into `./backups`. |

The image holds the code, its PHP dependencies without the development ones, and the built assets. Nothing is installed or built on the server outside Docker.

**What CI proves and what it does not.** The `production` job builds this image and runs this stack on every pull request: it checks that the app answers in production mode with debug off, the headers, what is in the image, a backup followed by a restore, and a second site behind the same Caddy (section 8). It runs over plain HTTP. Two things have never run anywhere yet: getting the certificate for the real domain, and `make deploy` over SSH. Expect to watch the first deploy.

## 1. Before the first deploy

You need:

- A server with a public IP address. Ubuntu 24.04 with 2 GB of memory is enough.
- Docker Engine with the Compose plugin, `git` and `make` on it.
- Ports 80 and 443 (TCP) and 443 (UDP) open to the internet. Port 80 is needed too: Let's Encrypt and the redirect to HTTPS use it.
- A DNS `A` record for `jale.dev1.mx` that points to the server. **Create it before starting the app**: Caddy asks for the certificate when it starts, and Let's Encrypt limits failed attempts.
- An SMTP account for the emails the app sends (verification, password reset, a new request).
- A user on the server that can run `docker` and read the repository, and SSH access to it from your machine.

## 2. First deploy

On the server:

```bash
sudo mkdir -p /srv/jale && sudo chown "$USER" /srv/jale
git clone git@github.com:DEV1-Softworks/jale-web.git /srv/jale
cd /srv/jale
git checkout --detach origin/master     # or a tag, for example v0.1.0
```

Before the first release `master` holds no code: check out `origin/develop` instead, and pass `DEPLOY_REF=develop` to `make deploy` (section 4).

Create `/srv/jale/.env` (section 3), then:

```bash
chmod 600 .env
make prod-up
```

`make prod-up` builds the image, starts the database and Redis, makes a backup, runs the migrations and starts everything. It ends by printing the state of each service; `app` must say `healthy`.

Then check from your machine:

```bash
curl -fsS https://jale.dev1.mx/up                       # 200
curl -sI http://jale.dev1.mx/ | head -n 1               # 308, to https
curl -sI https://jale.dev1.mx/login | grep -iE 'strict-transport|content-security|set-cookie'
```

The last one must show `Strict-Transport-Security`, the Content Security Policy, and cookies marked `secure` and `httponly`. Then register a worker in the browser and confirm that the verification email arrives.

## 3. The `.env` file

`.env` lives only on the server. It is never in the repository, and the image does not contain it.

```dotenv
APP_NAME=Jale
APP_KEY=
APP_URL=https://jale.dev1.mx
APP_LOCALE=es_MX
APP_FALLBACK_LOCALE=en

# The domain Caddy serves and gets a certificate for.
SERVER_NAME=jale.dev1.mx

DB_DATABASE=jale
DB_USERNAME=jale
DB_PASSWORD=

CACHE_STORE=redis
QUEUE_CONNECTION=redis
SESSION_DRIVER=redis
LOG_LEVEL=info

MAIL_MAILER=smtp
MAIL_HOST=
MAIL_PORT=587
MAIL_USERNAME=
MAIL_PASSWORD=
MAIL_FROM_ADDRESS=hola@jale.dev1.mx
MAIL_FROM_NAME=Jale

# Days a backup is kept on the server.
BACKUP_KEEP_DAYS=14
```

Fill in the empty ones:

- `APP_KEY`: `echo "base64:$(openssl rand -base64 32)"`. **Store a copy outside the server.** It encrypts every worker's Pey key, webhook secret and CLABE; without it a backup of the database cannot be read.
- `DB_PASSWORD`: `openssl rand -hex 24`. Use letters and digits only. PostgreSQL takes this password the first time it starts; changing it later in `.env` alone does not change it in the database.
- The `MAIL_*` values from your SMTP provider.

You do not set `APP_ENV`, `APP_DEBUG`, `LOG_CHANNEL`, `DB_HOST` or `REDIS_HOST`. `compose.prod.yaml` sets them (production, debug off, logs to the container's output) and its values win over `.env`.

There is **no Pey key here**. Each worker types their own key in the app, and it is stored encrypted in the database. `PEY_ALLOWED_CLABES` stays empty.

## 4. Updating

From your machine, with SSH access to the server:

```bash
make deploy DEPLOY_HOST=deploy@jale.dev1.mx DEPLOY_REF=v0.1.0
```

`DEPLOY_REF` is a tag or a branch; it defaults to `master`. `DEPLOY_PATH` defaults to `/srv/jale`. The command fetches on the server, checks out that version and runs `make prod-up` there. The site is down for a few seconds while the containers are replaced.

Or, on the server: `git fetch --tags origin && git checkout --detach v0.1.0 && make prod-up`.

## 5. Backups

- The `backup` service writes `backups/jale-<UTC time>.sql.gz` when it starts and every 24 hours, and deletes files older than `BACKUP_KEEP_DAYS`.
- `make prod-up` makes one before it migrates. `make prod-backup` makes one now.
- The files are readable by `root` only. They hold the names and phone numbers clients typed, in plain text; Pey keys and CLABEs are in them encrypted.
- **They are on the same disk as the database.** Copy them to another place on a schedule, for example from another machine: `rsync -a root@jale.dev1.mx:/srv/jale/backups/ ./jale-backups/`. This is not set up for you.

To restore, on the server:

```bash
ls backups
make prod-restore FILE=jale-20261208T060000Z.sql.gz CONFIRM=yes
```

This stops the app, **replaces the whole database** with the backup and starts the app again. Everything written after that backup is lost, so make a backup first if the current data is worth keeping.

A restore needs the `APP_KEY` that was in use when the backup was made. If you changed the key since, put the old one in `APP_PREVIOUS_KEYS` (comma-separated) so the app can still read what the old key encrypted.

## 6. Going back to an earlier version

```bash
make deploy DEPLOY_HOST=deploy@jale.dev1.mx DEPLOY_REF=v0.1.0
```

This puts the older code back. It does not undo migrations. If the newer version changed the database in a way the older code cannot use, restore the backup that `make prod-up` made just before that deploy (section 5).

## 7. Looking at it

On the server, in `/srv/jale`:

| Command | Shows |
| --- | --- |
| `make prod-ps` | The state of each service. |
| `make prod-logs` | The logs of every service, live. The app logs to the container's output; nothing is written to a log file. |
| `docker compose -f compose.prod.yaml logs backup` | When each backup was written, or `backup: FAILED`. |
| `make prod-down` | Stops everything. The database, Redis and the certificates are kept in Docker volumes. |

Do not delete the `jale-prod_caddy-data` volume: it holds the certificate, and Let's Encrypt limits how often a new one can be issued.

## 8. Sharing the server with another site

Jale's Caddy owns ports 80 and 443, so no other web server can listen on them. To run a second site on the same server, for example a store at `tienda.dev1.mx`, let the same Caddy serve it: Caddy gets a certificate for the second name and passes its requests to the other site's container over plain HTTP.

The other site keeps its own Compose project, its own database and its own files. Jale never starts it, stops it or reads its data. Only Jale's web server joins the network they share; Jale's queue, scheduler, database and Redis stay out of the other site's reach.

**On the server**, add two lines to `/srv/jale/.env` and run `make prod-up`:

```dotenv
# The second site's name, and the container and port that answer for it.
SHARED_SITE_NAME=tienda.dev1.mx
SHARED_SITE_UPSTREAM=tienda:80
```

- `SHARED_SITE_NAME` needs its own DNS `A` record that points to this server, created before `make prod-up`, for the same reason as Jale's.
- `SHARED_SITE_UPSTREAM` is a name the other container has on the shared network, and the port it listens on inside the container.
- With `SHARED_SITE_NAME` set, every `make prod-*` target adds `compose.shared-host.yaml` by itself, and `make prod-up` creates the Docker network `shared-host` if it is missing. To stop sharing, remove the two lines and run `make prod-up`.

**In the other site's Compose project**, put the container that serves HTTP on that network, with the name used above. It must not publish ports 80 or 443 on the server itself.

```yaml
services:
    web:
        networks:
            default:
            shared-host:
                aliases:
                    - tienda

networks:
    shared-host:
        external: true
```

Start Jale first, so the network exists, then the other site. Until the other site is up, its address answers 502 and Jale is not affected.

What the other site has to know:

- Caddy ends HTTPS. The other site receives plain HTTP with `X-Forwarded-Proto: https`, the visitor's address in `X-Forwarded-For`, and the `Host` header unchanged. An application that builds links or redirects from the scheme must be told to trust that header, or it redirects for ever.
- None of Jale's headers apply to it, including the Content Security Policy. It sends its own.
- A deploy of Jale restarts Caddy, so the other site is also down for those few seconds.
- The two sites share one machine: its memory, its disk and its fate. Use 4 GB of memory, and keep the other site as up to date as Jale.

CI serves a second site this way on every pull request, over plain HTTP. Getting a certificate for a second name has never run anywhere yet.

## 9. Not covered yet

- Backups are not copied off the server, and nothing alerts when one fails.
- Nothing watches the site from outside or tells you when it is down.
- The server's own firewall and updates are yours to set up.
- Each deploy has a few seconds of downtime.
