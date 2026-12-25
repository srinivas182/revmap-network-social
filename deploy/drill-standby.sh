#!/usr/bin/env bash
# A fire drill on one computer: two databases, people writing, the first one is killed without warning, the second takes over.
# It counts what was lost and how long it took. Nothing of yours is touched: both databases live in a new folder.
#
#   deploy/drill-standby.sh [result.json] ["Where this runs"]     (not as root: PostgreSQL refuses that)
set -euo pipefail
here=$(cd "$(dirname "$0")" && pwd)
out=${1:-}; place=${2:-Test computer}
export BIN=${BIN:-$(pg_config --bindir)}
work=$(mktemp -d); first=$work/first; second=$work/second; export SOCKET=$work
stop() { for one in "$first" "$second"; do [[ -f $one/postmaster.pid ]] && "$BIN/pg_ctl" -D "$one" -m immediate stop >/dev/null 2>&1 || true; done; kill "${writer:-}" 2>/dev/null || true; rm -rf "$work"; }
trap stop EXIT
sql() { "$BIN/psql" -X -q -A -t -h "$work" -p "$1" -d postgres -c "$2"; }

"$BIN/initdb" -D "$first" -A trust >/dev/null
echo "wal_level = replica
max_slot_wal_keep_size = 10GB
unix_socket_directories = '$work'
listen_addresses = ''" >> "$first/postgresql.conf"
"$BIN/pg_ctl" -D "$first" -o "-p 5441" -l "$work/first.log" -w start >/dev/null
sql 5441 "create table written (id bigserial primary key, at timestamptz not null default clock_timestamp(), words text); insert into written (words) select repeat('x', 400) from generate_series(1, 200000)"

DATA=$second PRIMARY="host=$work port=5441 dbname=postgres" "$here/standby.sh" start 2>/dev/null
"$BIN/pg_ctl" -D "$second" -o "-p 5442" -l "$work/second.log" -w start >/dev/null

# Someone saves something a hundred times a second, and notes what the first database promised to keep.
( while id=$(sql 5441 "insert into written (words) values ('drill') returning id" 2>/dev/null); do echo "$id" >> "$work/promised"; sleep 0.01; done ) &
writer=$!
sleep 10
PORT=5442 DATA=$second "$here/standby.sh" behind

lost_at=$(date +%s.%N)
kill -9 "$(head -1 "$first/postmaster.pid")"
OLD_ONE_IS_OFF=yes PORT=5442 DATA=$second "$here/standby.sh" take-over
sql 5442 "insert into written (words) values ('after')"
seconds=$(awk -v a="$lost_at" -v b="$(date +%s.%N)" 'BEGIN { printf "%.1f", b - a }')

promised=$(wc -l < "$work/promised")
sql 5442 "create temp table promised (id bigint); copy promised from '$work/promised'; select count(*) from promised where id not in (select id from written)" > "$work/missing"
missing=$(cat "$work/missing")
echo "$promised saves, $missing lost, writing again after $seconds seconds."
[[ -z "$out" ]] || cat > "$out" <<JSON
{"kind": "standby", "place": "$place", "homes": null, "people": null, "done_at": "$(date -u +%Y-%m-%dT%H:%M:%SZ)", "results": [
  {"name": "Saves that were lost", "first": $missing, "usual": $missing, "target": 0, "unit": "", "note": "$promised saves in the seconds before the first database was killed"},
  {"name": "Until people could save again", "first": $seconds, "usual": $seconds, "target": 14400, "unit": "s", "note": "Both databases on one computer. Over the internet, and with a person who decides, it takes longer"}
]}
JSON
