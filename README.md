# MasterBB 1.5

MasterBB is a port of phpBB 1.4.4 that preserves the original 2001 forum
layout and operation on a modern runtime.

The current compatibility milestone runs on:

- Apache 2.4 and PHP 8.4
- MariaDB 11.4 or SQLite 3
- PDO MySQL and PDO SQLite for database access

Only fresh installations are supported. The historical upgrade scripts have
been removed.

## Start

```sh
docker compose up --build
```

Open <http://localhost:8080/MasterBB/>. An unfinished board redirects to
the installer. Keep setup private until you have created the administrator
account and completed board configuration.

If setup reports a read-only configuration, the default Docker container
needs temporary owner write access. Run this only for an unfinished setup
and refresh the page.

```sh
docker exec masterbb-phpbb-1 chmod 600 /var/www/html/MasterBB/config.php
```

Setup locks the installer and changes the file to mode `400` on completion.
An installed board with a database connection error stays locked.

The Docker image redirects old `/phpBB` links to `/MasterBB`. Rebuild the
image with the existing volumes and update any explicit `MASTERBB_PUBLIC_URL`
and reverse proxy paths. Sign in again under the new cookie path. Existing
locked configuration files can stay in place.

For the single-container SQLite deployment, use:

```sh
docker compose -f docker-compose.sqlite.yml up --build
```

Then choose SQLite on the installer's first screen. The database is stored at
the server-controlled `MASTERBB_SQLITE_PATH`, which defaults to
`/var/lib/masterbb/data/masterbb.sqlite`; a browser cannot choose or disclose
that filesystem path.

The web service is deliberately published on `127.0.0.1` only.

The SQLite installer records progress in the database as each stage completes.
If the browser session or web container is lost after schema creation or
administrator creation, select SQLite again and the installer resumes at the
first incomplete stage. It will not overwrite a partial or unfamiliar schema;
because migrations are unsupported, reset the data volume if that diagnostic
appears.

## Installer database settings

For MariaDB, choose `MariaDB / MySQL` and use:

- Database server: `db`
- Database name: `phpbb`
- Database username: `phpbb`
- Database password: `phpbb`

The hostname is `db`, not `localhost`, because MariaDB runs in the other
Compose service.

These are development defaults. Override `MASTERBB_DB_ROOT_PASSWORD`,
`MASTERBB_DB_NAME`, `MASTERBB_DB_USER`, and `MASTERBB_DB_PASSWORD` before any
non-local deployment, then enter the matching non-root application credentials
in the installer. Do not use the example passwords outside an isolated local
environment.

For SQLite, choose `SQLite`. The MariaDB fields on the deliberately simple
historical form are ignored. SQLite is intended for one application container
on local persistent storage; use MariaDB for multiple replicas, network
filesystems, or sustained write-heavy traffic.

## After installation

The installer keeps database credentials in a short-lived server-side session;
they are not returned through hidden browser fields. Successful installation
adds a permanent marker to `config.php`, changes that file to mode `0400`,
destroys the installation session, and makes every later installer GET or POST
return HTTP 403. Removing `install.php` from a production image remains useful
defense in depth, but is no longer the lock mechanism.

Generated configuration is stored in the `phpbb-config` volume and therefore
survives web-container replacement. SQLite data uses the separate
`phpbb-data` volume; MariaDB uses `phpbb-db`. Back up the configuration plus
the selected provider's data. Deleting these volumes is destructive; this port
supports fresh installations only and does not provide schema or data
migrations or cross-provider data conversion.

## Smoke tests

The black-box smoke suite installs a fresh board and exercises:

- administrator creation, login, logout, and re-login
- category and forum creation
- user registration, login, and logout
- new topics and replies
- post editing and deletion
- private-message sending and reading
- search

Docker and Python 3.10 or newer are required. Run:

```sh
./tests/run-smoke.sh
```

The script creates a uniquely named Compose project plus database and
configuration volumes, uses port `18080` by default, and removes only those
isolated resources afterward.
It does not use or reset the ordinary development database. To choose another
port or retain the stack for inspection:

```sh
MASTERBB_SMOKE_PORT=18081 KEEP_SMOKE_STACK=1 ./tests/run-smoke.sh
```

MariaDB is the default test provider. Run the identical workflow on SQLite
with:

```sh
MASTERBB_DATABASE=sqlite ./tests/run-smoke.sh
```

## Security characterization

The companion negative suite starts another isolated fresh installation and
checks the current boundaries around:

- SQL-injection-shaped login input;
- cross-user post editing and deletion;
- unauthorized private-message access;
- forged private-message HTML options and stored script markup;
- arbitrary SQL sort expressions in search;
- password hashing and one-time reset behavior; and
- session entropy, rotation, expiry, logout isolation, cookie attributes, and
  trusted-proxy boundaries.

It also checks SQL injection, contextual encoding, CSRF, object authorization,
password/session behavior, installer locking, response headers, input and
asset validation, request limits, and login/password-reset throttling. Run it
with:

```sh
./tests/run-security.sh
```

The script uses port `18081` by default and removes its isolated Compose
project and volumes afterward. `MASTERBB_SECURITY_PORT` and
`KEEP_SECURITY_STACK=1` provide the same overrides as the smoke runner.
`MASTERBB_DATABASE=sqlite` runs the complete suite against SQLite. Release
verification should run both providers:

```sh
./tests/run-security.sh
MASTERBB_DATABASE=sqlite ./tests/run-security.sh
```

The security run also applies a small simultaneous-client workload. This is a
locking regression check, not a capacity benchmark.

## HTTPS, proxies, sessions, and mail

For an HTTPS deployment, set `MASTERBB_PUBLIC_URL` to the externally visible
forum base URL, for example `https://forums.example.test/MasterBB`. This is used
to construct password-reset links. Configure a working PHP `mail()` transport
in the production image; `MASTERBB_TEST_MAIL_LOG` is only a test-suite mail
sink and must not be set in production.

`MASTERBB_HTTPS_MODE` defaults to `auto`. In that mode direct TLS is detected
normally, while `X-Forwarded-Proto` and `X-Forwarded-For` are ignored unless
the immediate peer is listed in `MASTERBB_TRUSTED_PROXIES`. The proxy list is a
comma-separated set of exact IPv4/IPv6 addresses or CIDRs. List only reverse
proxies you control; do not use a broad private-network range merely for
convenience. `MASTERBB_HTTPS_MODE=on` can force Secure cookies when every
external request is guaranteed to use HTTPS, and `off` is intended only for a
deliberate HTTP development environment.

Set `MASTERBB_HSTS_SECONDS=31536000` only after HTTPS is working for the public
hostname and all traffic is redirected to it. HSTS is emitted only for requests
the application recognizes as HTTPS; it defaults to disabled to avoid trapping
local HTTP installations. Central responses enforce CSP, framing denial,
MIME-sniffing protection, a referrer policy, and a minimal permissions policy.

Requests are capped at 256 KiB by both Apache and PHP. The application limit
can be lowered with `MASTERBB_MAX_REQUEST_BYTES`; raising it also requires a
deliberate image/server configuration change. Authentication failures use a
15-minute window with limits of five failures per account key and thirty per
client-network key. Tune these with `MASTERBB_AUTH_WINDOW_SECONDS`,
`MASTERBB_AUTH_ACCOUNT_FAILURES`, and `MASTERBB_AUTH_NETWORK_FAILURES` after
monitoring real traffic. Authentication audit events contain only truncated
hashes of account/network keys and never passwords or tokens.

The defaults are a one-hour idle session lifetime, a 24-hour absolute session
lifetime, and a one-hour password-reset lifetime. They can be changed with
`MASTERBB_SESSION_IDLE_SECONDS`, `MASTERBB_SESSION_ABSOLUTE_SECONDS`, and
`MASTERBB_PASSWORD_RESET_SECONDS`; the absolute lifetime is never allowed to
be shorter than the idle lifetime.

## Deployment checklist

The supplied Compose file is a localhost development/reference deployment, not
a complete Internet edge. Before public deployment:

1. For MariaDB, use strong unique root and application credentials and
   restrict the application account to its database. For SQLite, keep the data
   volume on local storage, run one application replica, and retain its `0700`
   directory and `0600` database-file permissions.
2. Put the service behind a maintained TLS reverse proxy; expose only that
   proxy, configure `MASTERBB_PUBLIC_URL`, and narrowly set
   `MASTERBB_TRUSTED_PROXIES` or force HTTPS mode when appropriate.
3. Enable HSTS only after validating HTTPS and redirects, and retain the
   central security headers at the proxy rather than weakening them.
4. Configure a real mail transport, centralized application/Apache logs, log
   rotation, monitoring, and alerting for repeated throttling/database events.
5. Back up and restore-test `phpbb-config` plus either MariaDB data or SQLite
   data. Use SQLite's online backup API, `.backup`, or `VACUUM INTO` while the
   board is live rather than copying only the main file and omitting its WAL.
   Keep generated configuration readable only by the web-service account.
6. Set CPU, memory, process, and upstream request/time limits in the chosen
   orchestrator, and keep PHP, Apache, the base image, and MariaDB patched.
7. Run the smoke and security suites for every database provider you deploy
   against the exact release image before promotion.

## Reset everything

To discard the development database and start with a fresh installation:

```sh
docker compose down -v
docker compose up --build
```

For SQLite, use the same commands with `-f docker-compose.sqlite.yml`. These
commands destroy the selected Compose project's persistent board data.

## Security status

The planned application hardening slices are complete: SQL values are
parameterized; rendered content is constrained and encoded; passwords,
resets, sessions, cookies, CSRF, and authorization use centralized modern
boundaries; and the installer, response headers, validation, error handling,
request limits, and authentication abuse controls are covered by regression
tests. This is not a security certification, and the deliberately arcane code
and markup still merit conservative deployment and ongoing patch review.

Do not expose the PHP container directly to the public Internet. See
[MODERNIZATION_AUDIT.md](MODERNIZATION_AUDIT.md) for the current status and the
recommended hardening sequence, and [SECURITY_AUDIT.md](SECURITY_AUDIT.md) for
the detailed findings and remediation status.
