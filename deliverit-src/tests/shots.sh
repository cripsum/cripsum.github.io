#!/bin/sh
# Foto di molte scene insieme, divise fra più finestre:  sh tests/shots.sh <cartella> <apparecchio> gruppo1 -- gruppo2 ...
out=$1; dev=$2; shift 2; mkdir -p "$out"; rm -f "$out/$dev"-*.txt; n=0; set -- "$@" --; g=""
for w in "$@"; do if [ "$w" = "--" ]; then n=$((n+1)); timeout 80 node tests/look.mjs "$out" "$dev" $g > "$out/$dev-$n.txt" 2>&1 & g=""; else g="$g $w"; fi; done
wait; grep -h -A9 "PROBLEMI\|successo\|Error" "$out/$dev"-*.txt; true
