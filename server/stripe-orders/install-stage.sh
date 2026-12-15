#!/bin/bash
set -eu
umask 077
site="$HOME/arsredovisning.worktasker.se"
test -d "$site"
test ! -e "$site/betalning"
test ! -e "$site/betalning-preview"
test ! -e "$HOME/.worktasker-stripe-orders.json"
test ! -e "$HOME/.worktasker-stripe-orders-test-access-code"
stage=$(mktemp -d "$HOME/stripe-order-stage-XXXXXXXX")
mkdir "$stage/api" "$stage/preview" "$stage/admin"
base=https://raw.githubusercontent.com/tarekkasim/worktasker-arsredovisning/d7eb7a66618a48f2f26fff55eb9bf3350f176c7c/server/stripe-orders
curl -fsSL --retry 2 "$base/index.php" -o "$stage/api/index.php"
curl -fsSL --retry 2 "$base/lib.php" -o "$stage/api/lib.php"
curl -fsSL --retry 2 "$base/history.php" -o "$stage/admin/history.php"
echo "c18d425df38e2e18063b1003a758c3307f166662b2c92bde742108448d9cbcb3  $stage/api/index.php" | sha256sum -c -
echo "60fb090b047c0ec47faa48d8b82bc7a4872e5fb6af6b0acd300e67a91746a75d  $stage/api/lib.php" | sha256sum -c -
echo "3ad6644aadfab0801b4a29851c029ebc9c631543f1df8f4b5141d41bd59a3dd4  $stage/admin/history.php" | sha256sum -c -
cp "$stage/api/lib.php" "$stage/admin/lib.php"
php -l "$stage/api/index.php"
php -l "$stage/api/lib.php"
curl -fsSL --retry 2 "https://github.com/tarekkasim/worktasker-arsredovisning/releases/download/worktasker-paytest-d7eb7a66618a/worktasker-order-stage.zip" -o "$stage/preview.zip"
echo "c5ccbe0540b3849cfc6898b732c64649b5b3472c00ece14292992bbc3177df8d  $stage/preview.zip" | sha256sum -c -
unzip -tq "$stage/preview.zip"
unzip -q "$stage/preview.zip" -d "$stage/preview"
test -f "$stage/preview/index.html"
grep -q 'VITE_WORKTASKER_ORDER_MODE:"test"' "$stage/preview/config.js"
pass=$(openssl rand -hex 16)
hash=""
if command -v htpasswd >/dev/null 2>&1; then
  hash=$(printf '%s\n' "$pass" | htpasswd -niBC 12 wt 2>/dev/null | sed 's/^wt://') || true
fi
case "$hash" in
  \$2*) ;;
  *) hash=$(printf '%s\n' "$pass" | openssl passwd -6 -stdin);;
esac
test -n "$hash"
printf '%s\n' "$pass" > "$stage/access"
printf '{"enabled":true,"mode":"test","key":"PASTE_NEW_RESTRICTED_TEST_KEY_HERE","webhook_secret":"PASTE_TEST_WEBHOOK_SECRET_HERE","test_access_hash":"%s","live_review_complete":false}\n' "$hash" > "$stage/config"
chmod 600 "$stage/config" "$stage/access"
find "$stage/api" "$stage/preview" -type d -exec chmod 755 {} +
find "$stage/api" "$stage/preview" -type f -exec chmod 644 {} +
mv "$stage/config" "$HOME/.worktasker-stripe-orders.json"
mv "$stage/access" "$HOME/.worktasker-stripe-orders-test-access-code"
mv "$stage/api" "$site/betalning"
mv "$stage/preview" "$site/betalning-preview"
touch "$HOME/.worktasker-orders-stage-installed"
echo "Stripe orders staging installed successfully"
