#!/usr/bin/env bash
set -euo pipefail
tmp=$(mktemp -d)
trap 'rm -rf "$tmp"' EXIT
cp "$(cd "$(dirname "$0")" && pwd)/misshosting-pull.sh" "$tmp/deploy.sh"
bash -n "$tmp/deploy.sh"
mkdir -p "$tmp/bin" "$tmp/remote" "$tmp/home/test-arsredovisning.worktasker.se" "$tmp/home/arsredovisning.worktasker.se" "$tmp/pkg/assets" "$tmp/pkg/fonts" "$tmp/pkg/priser"
cat > "$tmp/bin/curl" <<'CURL'
#!/bin/bash
set -euo pipefail
while (($#)); do
 case "$1" in
  https://*) url="$1"; shift;;
  -o) out="$2"; shift 2;;
  *) shift;;
 esac
done
cp "$FIXTURE_REMOTE/$(basename "$url")" "$out"
CURL
chmod +x "$tmp/bin/curl"
export PATH="$tmp/bin:$PATH" HOME="$tmp/home" FIXTURE_REMOTE="$tmp/remote"
for dest in "$HOME/test-arsredovisning.worktasker.se" "$HOME/arsredovisning.worktasker.se"; do printf 'config-private\n' > "$dest/config.js"; printf 'host-rules\n' > "$dest/.htaccess"; printf 'old\n' > "$dest/index.html"; done
sha=$(printf 'a%.0s' {1..40})
printf '%s\n' "$sha" > "$tmp/pkg/worktasker-build.txt"
for f in index.html landing.html verktyg.html priser/index.html assets/a.js fonts/font.woff; do echo new > "$tmp/pkg/$f"; done
echo unwanted > "$tmp/pkg/config.js"
echo unwanted > "$tmp/pkg/.htaccess"
(cd "$tmp/pkg" && zip -qr "$FIXTURE_REMOTE/worktasker-test.zip" .)
cp "$FIXTURE_REMOTE/worktasker-test.zip" "$FIXTURE_REMOTE/worktasker-production.zip"
d=$(sha256sum "$FIXTURE_REMOTE/worktasker-test.zip" | cut -d' ' -f1)
echo disabled > "$FIXTURE_REMOTE/test.txt"; echo disabled > "$FIXTURE_REMOTE/production.txt"
bash "$tmp/deploy.sh"; test "$(cat "$HOME/test-arsredovisning.worktasker.se/index.html")" = old
printf '%s %064d\n' "$sha" 0 > "$FIXTURE_REMOTE/test.txt"
if bash "$tmp/deploy.sh"; then echo "checksum gate failed"; exit 1; fi
test "$(cat "$HOME/test-arsredovisning.worktasker.se/index.html")" = old
printf '%s %s\n' "$sha" "$d" > "$FIXTURE_REMOTE/test.txt"
bash "$tmp/deploy.sh"
test "$(cat "$HOME/test-arsredovisning.worktasker.se/index.html")" = new
test "$(cat "$HOME/test-arsredovisning.worktasker.se/config.js")" = config-private
test "$(cat "$HOME/test-arsredovisning.worktasker.se/.htaccess")" = host-rules
test "$(cat "$HOME/arsredovisning.worktasker.se/index.html")" = old
printf '%040d %s\n' 0 "$d" > "$FIXTURE_REMOTE/production.txt"
if bash "$tmp/deploy.sh"; then echo "production gate failed"; exit 1; fi
printf '%s %s\n' "$sha" "$d" > "$FIXTURE_REMOTE/production.txt"
bash "$tmp/deploy.sh"
test "$(cat "$HOME/arsredovisning.worktasker.se/index.html")" = new
test "$(cat "$HOME/arsredovisning.worktasker.se/config.js")" = config-private
echo "PASS: disabled, staging, production gate, explicit approval, protected config and .htaccess"
