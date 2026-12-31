#!/bin/sh
# Mette insieme le foto di una cartella:  sh tests/sheet.sh <uscita.jpg> <colonne> <larghezza> foto...
out=$1; cols=$2; w=$3; shift 3; n=$#; rows=$(( (n + cols - 1) / cols ))
args=""; i=0; f=""
for p in "$@"; do args="$args -i $p"; f="$f[$i:v]scale=$w:-2,setsar=1[v$i];"; i=$((i+1)); done
l=""; j=0; while [ $j -lt $n ]; do l="$l[v$j]"; j=$((j+1)); done
if [ $n -eq 1 ]; then cp "$1" "$out"; exit; fi
lay=""; j=0; while [ $j -lt $n ]; do c=$((j % cols)); r=$((j / cols)); x=0; k=0; X=$(( c * (w + 6) )); if [ $r -eq 0 ]; then Y=0; else Y=""; k=0; while [ $k -lt $r ]; do Y="$Y+h0"; k=$((k+1)); done; Y=${Y#+}; fi; lay="$lay|${X}_${Y}"; j=$((j+1)); done
ffmpeg -v error -y $args -filter_complex "$f${l}xstack=inputs=$n:layout=${lay#|}:fill=black" -frames:v 1 -q:v 3 "$out"
