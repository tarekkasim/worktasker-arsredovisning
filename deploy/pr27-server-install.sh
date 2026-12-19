#!/bin/bash
set -euo pipefail
umask 077
sha=0d486b4526bc727ffeed3f99bab8b58e30f13a79
b="$HOME/.worktasker-deploy/pr27-${sha:0:12}"
mkdir -p "$b"
exec 9>"$b/lock"
flock -n 9 || exit 0
stage="$b/stage"
mkdir -p "$stage"
verify(){
  (cd "$stage"
    echo "ba4e7379ec5542681eb885a20ea2a56f3e49679bbc58150eff6844fca56a4025  comparison-lib.php" | sha256sum -c -
    echo "e882a6b195775765b9a1731a3761d20f1e5c1c274574673d30399c75f69c9224  history.php" | sha256sum -c -
    echo "f53d2611ab4cc15fe0e4d2a58911883b223af306430f293ad52b7137aee8f0b8  test.php" | sha256sum -c -
  )
}
install_php(){
  local env="$1" d="$2" f
  [ -d "$d" ] && [ ! -L "$d" ]
  mkdir -p "$b/$env-backup"
  for f in comparison-lib.php history.php; do
    [ -f "$d/$f" ] && [ ! -L "$d/$f" ]
    if [ ! -f "$b/$env-backup/$f" ]; then cp -a "$d/$f" "$b/$env-backup/$f"; fi
    [ -s "$b/$env-backup/$f" ]
  done
  for f in comparison-lib.php history.php; do
    install -m 0644 "$stage/$f" "$d/$f.wt-new"
    mv -f "$d/$f.wt-new" "$d/$f"
    cmp "$d/$f" "$stage/$f"
  done
  touch "$b/$env-ok"
  echo "PR27 $env PHP deployed; backup retained"
}
testroot="$HOME/test-arsredovisning.worktasker.se"
prodroot="$HOME/arsredovisning.worktasker.se"
if [ ! -f "$b/test-ok" ]; then
  for f in lib.php bolagsverket.php history-lib.php company-lib.php; do cp -a "$testroot/scb-lookup/$f" "$stage/$f"; done
  for f in comparison-lib.php history.php test.php; do
    curl --proto '=https' --proto-redir '=https' -fsSL --max-time 40 "https://raw.githubusercontent.com/tarekkasim/worktasker-arsredovisning/$sha/server/scb-lookup/$f" -o "$stage/$f"
  done
  verify
  for f in comparison-lib.php history.php test.php; do /usr/local/bin/php -l "$stage/$f"; done
  /usr/local/bin/php "$stage/test.php"
  install_php test "$testroot/scb-lookup"
fi
if [ "${1:-}" = production ] && [ ! -f "$b/production-ok" ]; then
  [ "$(cat "$testroot/worktasker-build.txt")" = "$sha" ]
  verify
  for f in comparison-lib.php history.php; do cmp "$testroot/scb-lookup/$f" "$stage/$f"; done
  install_php production "$prodroot/scb-lookup"
fi
