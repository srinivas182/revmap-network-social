#!/usr/bin/env bash
# Runs inside the checks, on an Android phone made of software.
set -euo pipefail
out="$PWD/try/shots"; mkdir -p "$out"
adb install -r android/app/build/outputs/apk/release/app-release.apk
adb shell settings put global window_animation_scale 0
trap 'adb logcat -d -t 400 "*:E" ReactNativeJS:V > "$out/log.txt" || true; adb exec-out screencap -p > "$out/last.png" || true' EXIT
cd "$out" && maestro test ../walk.yaml
