#!/usr/bin/env bash
# Simula la caída abrupta de un contenedor y muestra cómo Docker lo reinicia.
#   bash scripts/reinicio.sh            # por defecto: worker
#   bash scripts/reinicio.sh api
set -uo pipefail
SVC="${1:-worker}"
CID=$(docker compose ps -q "$SVC")
[ -n "$CID" ] || { echo "Servicio $SVC no está corriendo"; exit 1; }

echo "Antes:  $(docker inspect -f '{{.State.Status}} pid={{.State.Pid}} reinicios={{.RestartCount}}' "$CID")"
echo ">>> Matando con SIGKILL el proceso principal de $SVC (caída abrupta, como un crash)"
# Con init: true, PID 1 es tini y el proceso de la app es su hijo directo.
# (docker kill / docker stop cuentan como parada manual y NO dispararían el reinicio.)
docker compose exec -T "$SVC" sh -c 'kill -9 $(ps -o pid,ppid | awk "NR>1 && \$2==1 {print \$1}")'
for i in $(seq 1 20); do
    sleep 2
    echo "t+$((i*2))s: $(docker inspect -f '{{.State.Status}} pid={{.State.Pid}} reinicios={{.RestartCount}} {{if .State.Health}}health={{.State.Health.Status}}{{end}}' "$CID")"
    [ "$(docker inspect -f '{{if .State.Health}}{{.State.Health.Status}}{{else}}x{{end}}' "$CID")" = "healthy" ] && [ "$i" -gt 2 ] && break
done
docker compose ps "$SVC"
