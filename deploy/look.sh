#!/usr/bin/env bash
# Fetches the people photos and the Silka font from the live website, while the repository is public and may
# not hold them. Runs before each build of the test server. A file that does not come is left out, and the
# page then shows its own drawing or the font of the phone.
set -euo pipefail
cd "$(dirname "$0")/../web/public"
files="${LOOK_FILES:-https://socialrealestate.syd1.cdn.digitaloceanspaces.com/public}"
site="${LOOK_SITE:-https://www.socialrealestate.ai}"
work=$(mktemp -d)
trap 'rm -rf "$work"' EXIT
mkdir -p brand/home fonts/silka
get() { curl -fsSL --retry 3 --max-time 40 -o "$work/file" "$1" || { echo "::warning::Not fetched: $1"; return 1; }; }

photo() { # from, to, widest
    [[ -f "$2" ]] && return 0
    get "$1" || return 0
    # shellcheck disable=SC2016
    php -r '[, $from, $to, $most] = $argv; $photo = imagecreatefromstring(file_get_contents($from)) ?: exit(1); imagepalettetotruecolor($photo); if (imagesx($photo) > $most) { $photo = imagescale($photo, (int) $most); } $page = imagecreatetruecolor(imagesx($photo), imagesy($photo)); imagefill($page, 0, 0, imagecolorallocate($page, 255, 255, 255)); imagecopy($page, $photo, 0, 0, 0, 0, imagesx($photo), imagesy($photo)); imagewebp($page, $to, 82);' "$work/file" "$2" "$3" \
        && echo "Here: $2" || { rm -f "$2"; echo "::warning::Not a photo: $1"; }
}

photo "$files/home_assets/img/background1.png" brand/hero.webp 1672
photo "$files/images/agents.jpg" brand/home/agents.webp 640
photo "$files/images/buyers.webp" brand/home/buyers.webp 640
photo "$files/home_assets/img/community.png" brand/home/community.webp 640
photo "$files/images/seller.jpg" brand/home/sellers.webp 640
photo "$files/images/promoter.webp" brand/home/socialisers.webp 640

# The picture beside the sign-in card is see-through, so it stays as it is.
if [[ ! -f brand/login.webp ]]; then
    for from in "$site" "$files"; do
        get "$from/home_assets/img/loginimage.webp" && [[ "$(head -c 12 "$work/file" | tail -c 4)" == WEBP ]] && cp "$work/file" brand/login.webp && echo "Here: brand/login.webp" && break || true
    done
fi

for weight in regular medium semibold bold; do
    font="fonts/silka/silka-$weight-webfont.woff2"
    [[ -f "$font" ]] && continue
    get "$site/$font" && [[ "$(head -c 4 "$work/file")" == wOF2 ]] && cp "$work/file" "$font" && echo "Here: $font" || true
done
