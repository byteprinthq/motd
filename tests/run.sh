#!/usr/bin/env bash
# run.sh <panel> (byteprint-live1, byteprint-all ...): every test of Server List on a test panel with Node 1.2 or newer, one line for each part.
#   ends with 0: everything right   1: something wrong or without a result   3: nothing wrong, but a part was not tried (its line says why)
# It makes the servers "Motd test" and "Motd changes" and takes them away. ONLY="units rules" tries only these. LONG=1 also tries the stop
# by the scheduler (not where Automation is installed: there the stopping is its rule) and starts without a panel, about half an hour more. Never point it at a panel people use.
set -u; cd "$(dirname "$0")/.." || exit 1; export MSYS_NO_PATHCONV=1 MSYS2_ARG_CONV_EXCL='*'
id=motd; panel=${1:?which panel}; box=$panel-panel-1; d=/tmp/$id-run; wrong=0; skipped=0; made=
docker exec "$box" test -d "/app/extensions/$id" || { echo "nothing was tried: $box does not answer, or $id is not installed there"; exit 1; }
docker exec "$box" mkdir "$d" 2>/dev/null || { echo "nothing was tried: $box has $d already, another run is on or was killed"; exit 1; }
out=$(mktemp 2>/dev/null || mktemp -p "$PWD") || { docker exec "$box" rmdir "$d"; echo "nothing was tried: no place for the output"; exit 1; }
away() {
    trap - EXIT INT TERM HUP
    [ -n "$made" ] && docker exec "$box" timeout 300 php "$d/tests/run.setup.php" clean >/dev/null 2>&1
    docker exec "$box" rm -rf "$d"; rm -f "$out"
}
trap away EXIT; trap 'echo "stopped from outside, not finished"; exit 143' INT TERM HUP
tar -cf - php resources/lang tests | docker exec -i "$box" tar -C "$d" -xf - || { echo 'nothing was tried: the files did not arrive'; exit 1; }
[ -n "$(docker exec "$box" sh -c "diff -rq $d/php /app/extensions/$id/php 2>&1")" ] && { echo "WRONG the $id installed there is not this one"; wrong=1; }
since=$(docker exec "$box" date '+%F %T')

wanted() { [ -z "${ONLY:-}" ] || case " $ONLY " in *" $1 "*) true ;; *) false ;; esac; }
skip() { wanted "$1" || return 0; echo "$1: skipped, $2"; skipped=1; }
# told <name> <code>: one line from what is in $out. A test says "12 right" or "ok ..." at its end; anything else is wrong.
told() {
    local said; said=$(grep -v '^[[:space:]]*$' "$out" | tail -1 | cut -c1-200)
    if [ "$2" = 0 ] && grep -qE '^([0-9]+ right|ok )' <<< "$said"; then echo "$1: $said"; return; fi
    # The machine leads nobody to the port the test server got: a setting of the node, not a fault here.
    if grep -qE '(WRONG|rror|xception|Trouble).*(port_closed|adds it to server_ports)' "$out"; then
        echo "$1: not run, the node does not lead people to the port of the test server: add the ports of the free allocations to server_ports in the settings of its program"; skipped=1; return
    fi
    echo "$1: WRONG (code $2$([ "$2" = 124 ] && echo ', took too long')) ${said:-no result}"; wrong=1
    grep -E 'WRONG|rror|xception' "$out" | head -15 | cut -c1-400 | sed 's/^/    /'
}
# part <name> <seconds> <file of tests/ and arguments>
part() {
    local name=$1 most=$2 code=0; shift 2; wanted "$name" || return 0
    docker exec -w "$d" "$box" sh -c "timeout $most php tests/$*" > "$out" 2>&1 || code=$?
    told "$name" $code
}

if wanted writing; then code=0; node tests/writing.mjs > "$out" 2>&1 || code=$?; told writing $code; fi
part units 120 units.php
part words 120 words.php
part mute 120 mute.php
part rules 300 rules.php
# The page of somebody whose machine has no ports for this, with a program of its own: works on every panel with Node.
if wanted ports; then code=0; PANEL=$panel timeout 600 bash tests/ports.sh "$d" > "$out" 2>&1 || code=$?; told ports $code; fi
# Everything after this needs ports that were set aside.
range=$(docker exec "$box" php "$d/tests/run.setup.php" range 2>&1 | tail -1)
if ! [[ $range =~ ^[0-9]+-[0-9]+$ ]]; then
    [ "$range" = none ] && why='this node has no ports set aside: write motd_ports into the settings of its program (README, Install)' || why="the program on the node cannot be asked: ${range:0:120}"
    for one in changes live names zones more long; do wanted $one && { echo "$one: not run, $why"; skipped=1; }; done
    ONLY=none
fi
made=1
part changes 900 changes.php
# These go on with one server.
if wanted live || wanted names || wanted zones || wanted more || wanted long; then
    code=0; docker exec -w "$d" "$box" timeout 900 php tests/live.php keep > "$out" 2>&1 || code=$?; told live $code
    part names 600 names.php
    for zone in UTC Europe/Berlin America/New_York; do
        wanted zones || break; code=0; docker exec -w "$d" "$box" timeout 120 php tests/zones.php "$zone" > "$out" 2>&1 || code=$?; told "zones $zone" $code
    done
    if [ -n "${LONG:-}" ] && wanted long; then code=0; PANEL=$panel timeout 1500 bash tests/lonely.sh 10 > "$out" 2>&1 || code=$?
        grep -q ' 0 failed' "$out" && grep -q '^after a reinstall: running' "$out" && tail -1 "$out" | grep -q ': 0$' && echo "ok $(grep ' 0 failed' "$out")" >> "$out" || code=1
        told long $code; else skip long 'starts without a panel and the stop by the scheduler take half an hour: LONG=1'; fi
    if wanted more; then
        port=$(docker exec "$box" php "$d/tests/run.setup.php" port); docker exec -d "$box" timeout 1500 php "$d/tests/relay.php" "$port" 1500
        part more 1500 "more.php $([ -n "${LONG:-}" ] || echo quick)"
        docker exec "$box" pkill -f "$d/tests/relay.php" 2>/dev/null
    fi
fi

# A refusal or a service being down is never written down as this extension having failed.
said=$(docker exec "$box" sh -c 'cat /app/storage/logs/laravel-$(date +%F).log 2>/dev/null' | grep -a 'Failed to load' | grep -aE "Failed to load .?\"$id\\\\?\"" | awk -v since="[$since" 'substr($0, 1, 20) >= since' | cut -c1-300)
if [ -z "$said" ]; then echo 'log: the panel wrote down no failure'; else echo "log: WRONG, $(wc -l <<< "$said") failures"; head -5 <<< "$said" | sed 's/^/    /'; wrong=1; fi
[ $wrong = 1 ] && exit 1; [ $skipped = 1 ] && exit 3; exit 0
