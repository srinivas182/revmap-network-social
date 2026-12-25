#!/usr/bin/env bash
# A second PostgreSQL that follows the first one all the time, at another provider if you like.
# If the first one is lost, the second takes over with almost everything in it.
#
# This is for a PostgreSQL that we run ourselves. A managed database (DigitalOcean, AWS) does this inside its own
# walls, and lets no one follow it from outside. There, the backup every 10 minutes is the copy at another provider.
#
#   On the second server, with PostgreSQL 16 installed and an empty data folder:
#     PRIMARY="host=first.example port=5432 user=follower sslmode=verify-full" DATA=/var/lib/postgresql/16/main deploy/standby.sh start
#     DATA=... deploy/standby.sh behind      how many seconds it is behind
#     DATA=... deploy/standby.sh take-over   makes it the first one. Only when the old one is really off
#
#   The password comes from ~/.pgpass, never from the command line.
set -euo pipefail
: "${DATA:?Set DATA to the data folder of this PostgreSQL}"
BIN=${BIN:-$(pg_config --bindir)}
PORT=${PORT:-5432}
ask() { "$BIN/psql" -X -A -t -p "$PORT" -h "${SOCKET:-/var/run/postgresql}" -d postgres -c "$1"; }

case "${1:-}" in
    start)
        : "${PRIMARY:?Set PRIMARY to the address of the first database}"
        [[ -z "$(ls -A "$DATA" 2>/dev/null)" ]] || { echo "$DATA is not empty. Nothing was changed."; exit 1; }
        # The slot makes the first server keep every change until this one has it, up to max_slot_wal_keep_size.
        "$BIN/pg_basebackup" --pgdata="$DATA" --dbname="$PRIMARY" --write-recovery-conf --wal-method=stream --create-slot --slot="${SLOT:-sre_second}" --checkpoint=fast --progress
        chmod 700 "$DATA"
        echo "Copied. Start this PostgreSQL now, and it follows the first one."
        ;;
    behind)
        [[ "$(ask 'select pg_is_in_recovery()')" == t ]] || { echo "This one follows nobody."; exit 1; }
        ask "select case when pg_last_wal_receive_lsn() = pg_last_wal_replay_lsn() then 0 else ceil(extract(epoch from now() - pg_last_xact_replay_timestamp())) end || ' seconds behind'"
        ;;
    take-over)
        [[ "$(ask 'select pg_is_in_recovery()')" == t ]] || { echo "This one is already the first."; exit 1; }
        [[ "${OLD_ONE_IS_OFF:-}" == yes ]] || { echo "Two first databases at once mix up everything. Turn the old one off, then run this with OLD_ONE_IS_OFF=yes."; exit 1; }
        ask 'select pg_promote(true, 60)' >/dev/null
        [[ "$(ask 'select pg_is_in_recovery()')" == f ]] || { echo "It did not take over."; exit 1; }
        echo "This one is the first now. Point DB_HOST at it and restart the app."
        ;;
    *) sed -n '2,15p' "$0"; exit 1 ;;
esac
