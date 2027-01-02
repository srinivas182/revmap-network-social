#!/usr/bin/env bash
# One part of all tests, for running several parts beside each other: ./test-part.sh <part> <parts>
# The files are divided by their size. Pest has a way of its own, but it leaves out the tests that stand inside the modules.
set -euo pipefail
cd "$(dirname "$0")"
part=$1 parts=$2
mapfile -t files < <(find app/Modules/*/Tests app/Platform tests -name '*Test.php' -printf '%s %p\n' | sort -k1,1nr -k2 | awk -v me="$part" -v n="$parts" '
  { least = 1; for (i = 2; i <= n; i++) if (sum[i] + 0 < sum[least] + 0) least = i; sum[least] += $1; if (least == me) print $2 }')
[ "${#files[@]}" -gt 0 ] || { echo "No tests in part $part"; exit 1; }
vendor/bin/pest --compact --log-junit storage/logs/tests.xml "${files[@]}"
# A green sign counts only when every file of this part really ran.
ran=$(grep -o 'file="[^":]*Test.php' storage/logs/tests.xml | sort -u | wc -l)
echo "Part $part of $parts: $ran of ${#files[@]} files ran"
[ "$ran" -ge "${#files[@]}" ] || { echo "Some files did not run"; exit 1; }
