#!/usr/bin/env bash
# Runs inside the checks, on an Android phone made of software.
set -euo pipefail
out="$PWD/try/shots"; mkdir -p "$out"
# The phone's own programs may be slow here. Their messages must not cover our app.
adb shell settings put global hide_error_dialogs 1
adb install -r android/app/build/outputs/apk/release/app-release.apk
adb shell settings put global window_animation_scale 0
# What was on the screen at the end goes in the log too, so a failure can be read without the pictures.
trap 'adb shell uiautomator dump /sdcard/end.xml >/dev/null 2>&1; adb shell cat /sdcard/end.xml | grep -oE "(text|content-desc)=\"[^\"]+\"" | head -60 || true; adb logcat -d -t 2000 | grep -E "ReactNativeJS|FATAL|AndroidRuntime" | tail -20 || true; adb logcat -d -t 400 "*:E" ReactNativeJS:V > "$out/log.txt" || true; adb exec-out screencap -p > "$out/last.png" || true' EXIT
cd "$out" && maestro test ../walk.yaml
