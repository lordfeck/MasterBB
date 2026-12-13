#!/bin/sh
set -eu

repo_dir=$(CDPATH= cd -- "$(dirname -- "$0")/.." && pwd)
project_name="masterbb-security-$$"
security_port="${MASTERBB_SECURITY_PORT:-18081}"
keep_stack="${KEEP_SECURITY_STACK:-0}"
database="${MASTERBB_DATABASE:-mysql}"

if [ "$database" != "mysql" ] && [ "$database" != "sqlite" ]; then
    echo "MASTERBB_DATABASE must be mysql or sqlite" >&2
    exit 2
fi

compose() {
    if [ "$database" = "sqlite" ]; then
        MASTERBB_SESSION_IDLE_SECONDS=5 MASTERBB_SESSION_ABSOLUTE_SECONDS=300 \
        MASTERBB_TEST_MAIL_LOG=/tmp/masterbb-security-mail.log \
        PHPBB_HTTP_PORT="$security_port" docker compose \
            -f "$repo_dir/docker-compose.sqlite.yml" \
            --project-directory "$repo_dir" -p "$project_name" "$@"
    else
        MASTERBB_SESSION_IDLE_SECONDS=5 MASTERBB_SESSION_ABSOLUTE_SECONDS=300 \
        MASTERBB_TEST_MAIL_LOG=/tmp/masterbb-security-mail.log \
        PHPBB_HTTP_PORT="$security_port" docker compose \
            --project-directory "$repo_dir" -p "$project_name" "$@"
    fi
}

db_assert() {
    compose run --rm --no-deps -T --user www-data -v "$repo_dir:/workspace:ro" phpbb \
        php /workspace/tests/database_assertions.php "$@"
}

cleanup() {
    if [ "$keep_stack" = "1" ]; then
        echo "Keeping security stack $project_name on port $security_port"
        echo "Remove it with: docker compose -p $project_name down -v --remove-orphans"
    else
        compose down -v --remove-orphans >/dev/null 2>&1 || true
    fi
}

trap cleanup EXIT INT TERM

echo "Starting isolated $database security stack $project_name on port $security_port"
compose up -d --build

base_url="http://127.0.0.1:$security_port/MasterBB"
python3 "$repo_dir/tests/smoke.py" --base-url "$base_url" --database "$database" install
config_mode=$(compose exec -T phpbb stat -Lc '%a' /var/www/html/MasterBB/config.php)
if [ "$config_mode" != "400" ]; then
    echo "not ok - installer did not make config.php read-only (mode $config_mode)" >&2
    exit 1
fi
echo "ok - installed configuration is read-only"
if [ "$database" = "sqlite" ]; then
    sqlite_mode=$(compose exec -T phpbb stat -Lc '%a' /var/lib/masterbb/data/masterbb.sqlite)
    sqlite_state=$(db_assert sqlite-state)
    if [ "$sqlite_mode" != "600" ] || [ "$sqlite_state" != "wal 1 5000" ]; then
        echo "not ok - SQLite permissions or connection safeguards are incorrect ($sqlite_mode; $sqlite_state)" >&2
        exit 1
    fi
    echo "ok - SQLite data is private and uses WAL, foreign keys, and a busy timeout"
fi
if compose logs --no-color phpbb 2>&1 | grep -F 'installer-secret-must-not-echo' >/dev/null; then
    echo "not ok - installer credentials appeared in server logs" >&2
    exit 1
fi
if [ "$database" = "mysql" ] && ! compose logs --no-color phpbb 2>&1 | grep -F '"event":"database_error"' >/dev/null; then
    echo "not ok - structured database diagnostic event was not logged" >&2
    exit 1
fi
echo "ok - installer diagnostics do not disclose secrets"
compose up -d --force-recreate --no-deps phpbb >/dev/null
echo "ok - installed configuration survives container replacement"
python3 "$repo_dir/tests/smoke.py" --base-url "$base_url" exercise
python3 "$repo_dir/tests/concurrency.py" --base-url "$base_url"
python3 "$repo_dir/tests/security.py" --base-url "$base_url" --idle-timeout-test-seconds 6

set -- $(db_assert auth-attempts)
auth_attempt_rows=$1
invalid_auth_keys=$2
if [ "$auth_attempt_rows" -le 0 ] || [ "$auth_attempt_rows" -gt 10000 ] || [ "$invalid_auth_keys" -ne 0 ]; then
    echo "not ok - authentication throttle storage is missing, unbounded, or contains raw keys" >&2
    exit 1
fi
echo "ok - authentication throttle storage is bounded and keyed by digests"
db_assert bounded-delete >/dev/null
echo "ok - bounded throttle cleanup is portable"

expired_token=$(compose exec -T phpbb sed -n 's/.*token=\([a-f0-9]\{64\}\).*/\1/p' /tmp/masterbb-security-mail.log | tail -n 1)
if [ "${#expired_token}" -ne 64 ]; then
    echo "not ok - could not recover the disposable reset token from the test mail sink" >&2
    exit 1
fi
if compose exec -T phpbb grep -F -e smoke-user-pass -e smoke-attacker-pass /tmp/masterbb-security-mail.log >/dev/null; then
    echo "not ok - a registration email contained a plaintext password" >&2
    exit 1
fi
echo "ok - registration email omits plaintext credentials"
set -- $(db_assert reset-token "$expired_token")
raw_token_rows=$1
digest_token_rows=$2
if [ "$raw_token_rows" -ne 0 ] || [ "$digest_token_rows" -ne 1 ]; then
    echo "not ok - reset token was not stored exclusively as a digest" >&2
    exit 1
fi
echo "ok - password-reset secrets are stored only as digests"
db_assert expire-reset SmokeUser >/dev/null
python3 "$repo_dir/tests/reset_security.py" --base-url "$base_url" --token "$expired_token" expired

python3 "$repo_dir/tests/reset_security.py" --base-url "$base_url" request
reset_token=$(compose exec -T phpbb sed -n 's/.*token=\([a-f0-9]\{64\}\).*/\1/p' /tmp/masterbb-security-mail.log | tail -n 1)
if [ "${#reset_token}" -ne 64 ] || [ "$reset_token" = "$expired_token" ]; then
    echo "not ok - replacement reset token was not freshly generated" >&2
    exit 1
fi
python3 "$repo_dir/tests/reset_security.py" --base-url "$base_url" --token "$reset_token" consume

set -- $(db_assert credential-state)
short_hashes=$1
plain_reset_tokens=$2
if [ "$short_hashes" -ne 0 ]; then
    echo "not ok - found a legacy-length password hash" >&2
    exit 1
fi
if [ "$plain_reset_tokens" -ne 0 ]; then
    echo "not ok - consumed reset token remained in the database" >&2
    exit 1
fi
echo "ok - installed credentials use modern hashes and consumed reset state is cleared"

compose run --rm --no-deps -v "$repo_dir:/workspace:ro" phpbb php /workspace/tests/security_helpers.php
compose run --rm --no-deps -v "$repo_dir:/workspace:ro" phpbb php /workspace/tests/sqlite_schema.php
