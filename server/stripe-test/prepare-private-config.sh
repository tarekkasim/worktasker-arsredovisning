#!/bin/bash
set -eu
umask 077
cd "$HOME"
test -d arsredovisning.worktasker.se/betalning-test
cfg=.worktasker-stripe-test.json
code=.worktasker-stripe-test-access-code
test ! -e "$cfg" && test ! -e "$code"
pass=$(openssl rand -hex 16)
hash=""
if command -v htpasswd >/dev/null 2>&1; then
  hash=$(printf '%s\n' "$pass" | htpasswd -niBC 12 worktasker 2>/dev/null | sed 's/^worktasker://') || true
fi
case "$hash" in
  \$2*) ;;
  *) hash=$(printf '%s\n' "$pass" | openssl passwd -6 -stdin);;
esac
test -n "$hash"
(set -C; printf '%s\n' "$pass" > "$code")
(set -C; printf '{"test_key":"PASTE_RESTRICTED_TEST_KEY_HERE","access_hash":"%s"}\n' "$hash" > "$cfg")
chmod 600 "$cfg" "$code"
echo "Private Stripe test config initialized successfully"
