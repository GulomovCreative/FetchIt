#!/usr/bin/env bash
# Puts the built script next to the landing page: its demo runs the script of
# the package, and site/ does not keep a copy in git. With a port it also
# serves the page: _build/ci/site.sh 8765
set -euo pipefail

root="$(cd "$(dirname "$0")/../.." && pwd)"
cp "$root/assets/components/fetchit/js/fetchit.js" "$root/site/js/fetchit.js"

if [ -n "${1:-}" ]; then
  exec python3 -m http.server "$1" --bind 127.0.0.1 --directory "$root/site"
fi
