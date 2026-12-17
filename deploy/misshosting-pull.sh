#!/usr/bin/env bash
# WorkTasker static UI deployment. Install outside the document roots and run via cron.
set -euo pipefail
umask 077
BASE="$HOME/.worktasker-deploy"
REPO='tarekkasim/worktasker-arsredovisning'
mkdir -p "$BASE/backups"
exec 9>"$BASE/lock"
flock -n 9 || exit 0
tmp=$(mktemp -d "$BASE/tmp.XXXXXX")
trap 'rm -rf -- "$tmp"' EXIT
log(){ printf '%s %s\n' "$(date -Is)" "$*"; }
get(){ curl --proto '=https' --proto-redir '=https' --fail --location --silent --show-error --retry 2 --max-time 120 "$1" -o "$2"; }
deploy(){
  local env="$1" dest="$2" target="$tmp/$1.txt" sha digest extra archive extract backup item source outfile staged
  get "https://raw.githubusercontent.com/$REPO/deploy-control/deploy-targets/$env.txt" "$target"
  if [ "$(cat "$target")" = disabled ]; then return 0; fi
  read -r sha digest extra < "$target"
  [[ "$sha" =~ ^[0-9a-f]{40}$ && "$digest" =~ ^[0-9a-f]{64}$ && -z "$extra" ]] || { log "$env invalid deployment pointer"; return 1; }
  [ -d "$dest" ] && [ ! -L "$dest" ] && [ -f "$dest/config.js" ] || { log "$env expected docroot/config missing"; return 1; }
  if [ -f "$dest/worktasker-build.txt" ] && [ "$(cat "$dest/worktasker-build.txt")" = "$sha" ]; then return 0; fi
  if [ "$env" = production ]; then
    staged="$HOME/test-arsredovisning.worktasker.se/worktasker-build.txt"
    [ -f "$staged" ] && [ "$(cat "$staged")" = "$sha" ] || { log 'production blocked: exact build not deployed on test'; return 1; }
  fi
  archive="$tmp/worktasker-$env.zip"
  get "https://github.com/$REPO/releases/download/worktasker-build-$sha/worktasker-$env.zip" "$archive"
  printf '%s  %s\n' "$digest" "$archive" | sha256sum -c -
  unzip -tq "$archive" >/dev/null
  if unzip -Z1 "$archive" | grep -Eq '(^/|(^|/)\.\.(/|$)|\\)'; then log 'unsafe archive path'; return 1; fi
  extract="$tmp/$env"; mkdir "$extract"
  unzip -q "$archive" -d "$extract"
  if [ -n "$(find "$extract" -type l -print -quit)" ]; then log 'symlinks forbidden in build'; return 1; fi
  [ "$(cat "$extract/worktasker-build.txt")" = "$sha" ] || { log 'build marker mismatch'; return 1; }
  for item in assets fonts priser index.html verktyg.html landing.html; do
    [ -e "$extract/$item" ] || { log "missing $item"; return 1; }
  done
  backup="$BASE/backups/$env-$(date +%Y%m%dT%H%M%S)-$sha"; mkdir "$backup"
  # Copy only the allowlisted frontend. Keep config.js, .htaccess, robots, SCB, Stripe and other server endpoints untouched.
  for item in assets fonts priser index.html verktyg.html landing.html wt-arsredovisning.svg favicon.ico favicon-96x96.png README-WORKTASKER.md NOTICE LICENSE LICENSE-ADDITIONAL worktasker-build.txt; do
    [ ! -L "$dest/$item" ] || { log "destination symlink $item"; return 1; }
    if [ -e "$dest/$item" ]; then cp -a -- "$dest/$item" "$backup/"; fi
  done
  for item in assets fonts; do
    mkdir -p "$dest/$item"
    cp -a -- "$extract/$item/." "$dest/$item/"
    chmod -R u+rwX,go+rX "$dest/$item"
  done
  mkdir -p "$dest/priser"
  chmod u+rwx,go+rx "$dest/priser"
  # Replace public HTML only after versioned assets exist; old assets remain for users with open sessions.
  for item in wt-arsredovisning.svg favicon.ico favicon-96x96.png README-WORKTASKER.md NOTICE LICENSE LICENSE-ADDITIONAL priser/index.html landing.html verktyg.html index.html worktasker-build.txt; do
    source="$extract/$item"; [ -f "$source" ] || continue
    outfile="$dest/$item"
    install -m 0644 -- "$source" "$outfile.wt-new"
    mv -f -- "$outfile.wt-new" "$outfile"
  done
  log "$env deployed $sha, backup $backup"
}
deploy test "$HOME/test-arsredovisning.worktasker.se"
deploy production "$HOME/arsredovisning.worktasker.se"
