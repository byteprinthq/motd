#!/usr/bin/env bash
# Starts, stops, kills and a reinstall while no panel can be reached. On this bench the program of Node sits in the network of the
# panel's container, where it could never be in Docker's way. So this runs a second program in the network Docker opens the ports in, as on a real
# node, with one door on port 25790 and the address of a panel where nobody listens. First comes a check that a port taken by somebody is noticed.
# lonely.sh [rounds], after "php live.php keep". Takes away everything it made, except for the server "Motd test".
set -e; export MSYS_NO_PATHCONV=1; base=${PANEL:-byteprint-live1}; panel=$base-panel-1; live=byteprint-node-${base#byteprint-}; me=byteprint-motd-lonely
clean() { docker exec $panel rm -rf /tmp/motd-proof; docker rm -f $me $me-thief >/dev/null 2>&1 || true; docker volume rm $me-config $me-state >/dev/null 2>&1 || true; }

clean; [ -n "$KEEP" ] || trap clean EXIT
image=$(docker inspect $live --format '{{.Config.Image}}'); data=/var/lib/$base/data
binary=$(docker inspect $live --format '{{range .Mounts}}{{if eq .Destination "/usr/local/lib/byteprint-node/byteprint-node"}}{{.Source}}{{end}}{{end}}')
docker cp "$(cygpath -m "$PWD/tests")" $panel:/tmp/motd-proof
about=$(docker exec $panel php /tmp/motd-proof/starts.php about); uuid=${about% *}; to=${about#* }
gate=$(docker inspect $panel --format '{{range .NetworkSettings.Networks}}{{.Gateway}}{{end}}')
docker run --rm -i --user 0 --entrypoint sh -v $me-config:/c -v $me-state:/s "$image" -c 'cat > /c/config.toml; chown 988:988 /s; chmod 700 /s; chmod 644 /c/config.toml' <<C
panel = "http://localhost:9"
node = "00000000-0000-4000-8000-000000000001"
panel_key = "$(head -c 32 /dev/urandom | base64)"
listen = "127.0.0.1:25791"
only_from = []
volumes = "$data"
state = "/var/lib/byteprint-node"
backups = "/var/lib/byteprint-node/backups"
motd_ports = "25790-25790"
C
docker run --rm -i --user 988:988 --entrypoint sh -v $me-state:/s "$image" -c 'cat > /s/motd.json; chmod 600 /s/motd.json' <<C
[{"server":"$uuid","door":{"port":25790,"address":"127.0.0.1","to":$to,"ask":true,"real_address":false,"icon":null,"text":"","about":{"description":{"text":"The door answers"},"version":null,"players":{"online":0,"max":0,"sample":[]}},"refusal":"The door says no"}}]
C
docker exec $panel php /tmp/motd-proof/starts.php off
echo "Check: somebody sits on port $to"
docker run -d --name $me-thief --network host --entrypoint python byteprint-game:1 -c "import socket,time; s=socket.socket(); s.bind(('127.0.0.1',$to)); s.listen(); time.sleep(600)" >/dev/null
sleep 2; docker exec -e DOOR_HOST="$gate" $panel php /tmp/motd-proof/starts.php once || true
docker rm -f $me-thief >/dev/null
since=$(date -u +%Y-%m-%dT%H:%M:%SZ)
docker run -d --name $me --network host --user 988:988 --cap-drop ALL --read-only --tmpfs /tmp -v $data:$data:ro -v $me-config:/etc/byteprint-node:ro -v $me-state:/var/lib/byteprint-node ${binary:+-v "$binary:/usr/local/lib/byteprint-node/byteprint-node:ro"} "$image" run >/dev/null
sleep 2; docker logs $me 2>&1 | tail -3
docker exec -e DOOR_HOST="$gate" $panel php /tmp/motd-proof/starts.php 25790 "${1:-30}" reinstall
docker logs $me 2>&1 | tail -3
echo "Wings about a taken port $to since then: $(docker logs --since "$since" $base-wings-1 2>&1 | grep -c ":$to.*\(in use\|allocated\)" || true)"
