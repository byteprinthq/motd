#!/usr/bin/env bash
# What people read when the owner of a machine set no ports aside, or too few. Starts a program of its own beside the one of the panel, with a
# node of its own that is only a row. ports.sh <folder with these tests in the container>, PANEL=byteprint-live1. Takes away everything it made.
# NODE_FROM=<folder of the extension Node> tries it with that one instead: its PHP is loaded for these tests only, and its program is started.
set -eu; export MSYS_NO_PATHCONV=1; base=${PANEL:-byteprint-live1}; panel=$base-panel-1; live=byteprint-node-${base#byteprint-}; me=byteprint-motd-ports; d=$1
clean() { docker rm -f $me >/dev/null 2>&1 || true; docker exec $panel php "$d/tests/ports.php" away || true; docker volume rm $me-config $me-state $me-bin >/dev/null 2>&1 || true; }
clean; trap clean EXIT
image=$(docker inspect $live --format '{{.Config.Image}}'); data=/var/lib/$base/data
binary=$(docker inspect $live --format '{{range .Mounts}}{{if eq .Destination "/usr/local/lib/byteprint-node/byteprint-node"}}{{.Source}}{{end}}{{end}}')
if [ -n "${NODE_FROM:-}" ]; then
    tar -C "$NODE_FROM" -cf - php resources/lang | docker exec -i $panel sh -c "mkdir -p $d/node && tar -C $d/node -xf -"
    docker run --rm -i --user 0 --entrypoint sh -v $me-bin:/b "$image" -c 'cat > /b/byteprint-node; chmod 755 /b/byteprint-node' < "$NODE_FROM/bin/byteprint-node-$(docker exec $panel uname -m)"; binary=
fi
about=$(docker exec $panel php "$d/tests/ports.php" make); uuid=${about% *}; key=${about#* }
config() { docker run --rm -i --user 0 --entrypoint sh -v $me-config:/c -v $me-state:/s "$image" -c 'cat > /c/config.toml; chown 988:988 /s; chmod 700 /s; chmod 644 /c/config.toml' <<C
$1
panel = "http://localhost:9"
node = "$uuid"
panel_key = "$key"
listen = "127.0.0.1:8447"
only_from = []
volumes = "$data"
state = "/var/lib/byteprint-node"
backups = "/var/lib/byteprint-node/backups"
C
}
config ''
docker run -d --name $me --network container:$panel --user 988:988 --cap-drop ALL --read-only --tmpfs /tmp -v $data:$data:ro -v $me-config:/etc/byteprint-node:ro -v $me-state:/var/lib/byteprint-node ${NODE_FROM:+-v $me-bin:/usr/local/lib/byteprint-node:ro} ${binary:+-v "$binary:/usr/local/lib/byteprint-node/byteprint-node:ro"} "$image" run >/dev/null
sleep 3; docker exec $panel timeout 200 php "$d/tests/ports.php" none || { docker logs $me 2>&1 | tail -3; exit 1; }
config 'motd_ports = "25990-25990"'; docker restart -t 2 $me >/dev/null
sleep 3; docker exec $panel timeout 200 php "$d/tests/ports.php" one || { docker logs $me 2>&1 | tail -3; exit 1; }
