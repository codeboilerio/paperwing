#!/bin/zsh
# Render every SVG to PNG at its own size with headless Chrome. Usage: ./render.sh <svg> <png> <w> <h>
C="/Applications/Google Chrome.app/Contents/MacOS/Google Chrome"
"$C" --headless=new --disable-gpu --hide-scrollbars --no-first-run --default-background-color=00000000 \
  --window-size=$3,$4 --screenshot="$2" "file://${1:A}" >/dev/null 2>&1
