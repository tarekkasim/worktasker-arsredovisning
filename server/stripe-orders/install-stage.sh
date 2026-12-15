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
base=https://raw.githubusercontent.com/tarekkasim/worktasker-arsredovisning/cfc8db3d880cf1645aa4bde55dd6e6f05696b4d7/server/stripe-orders
curl -fsSL --retry 2 "$base/index.php" -o "$stage/api/index.php"
curl -fsSL --retry 2 "$base/lib.php" -o "$stage/api/lib.php"
curl -fsSL --retry 2 "$base/history.php" -o "$stage/admin/history.php"
echo "a13ff6184db57da1f9959388e7552615eb4442898543aed883f715c73a5a2009  $stage/api/index.php" | sha256sum -c -
echo "80ed65a589006f7e94c8b8d065e0e7d19cda35501c3eb7cb491649838d392d72  $stage/api/lib.php" | sha256sum -c -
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
pass=$(openssl rand -hex 32)
hash=$(printf '%s' "$pass" | sha256sum | cut -d ' ' -f1)
test "${#hash}" = 64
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
