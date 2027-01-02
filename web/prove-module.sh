#!/usr/bin/env bash
# Proves that a module can be added, switched and removed without touching another.
set -euo pipefail
cd "$(dirname "$0")"
module=app/Modules/ProofSample
trap 'rm -rf "$module"' EXIT

before=$(git status --porcelain)
php artisan make:module ProofSample
vendor/bin/pest --compact "$module/Tests"
rm -rf "$module"
[[ "$(git status --porcelain)" == "$before" ]] || { echo "FAILED: something else changed"; exit 1; }
# The whole set of tests runs beside this, in parts. Here: nothing that lists the modules is broken.
vendor/bin/pest --compact tests
echo "PROVED: added, switched on, removed, and nothing else changed"
