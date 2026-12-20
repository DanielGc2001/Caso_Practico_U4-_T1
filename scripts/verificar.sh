#!/usr/bin/env bash
# Recorre las verificaciones de las Fases 1–4 para tomar capturas.
#   bash scripts/verificar.sh
set -uo pipefail
title() { printf '\n\033[1;32m==== %s ====\033[0m\n' "$*"; }

title "Equipo / usuario (para la evidencia de máquina ajena)"
echo "usuario: $(whoami)   hostname: $(hostname)   fecha: $(date '+%F %T')"
docker --version; docker compose version

title "docker compose ps (todo debe estar healthy; solo web publica puerto)"
docker compose ps

title "Usuario dentro de api y worker (NO debe ser root)"
for s in api worker; do
    echo "--- $s"; docker compose exec -T "$s" sh -c 'whoami; id'
done

title "Permisos de escritura: solo storage/ y bootstrap/cache/"
docker compose exec -T api sh -c 'for d in . app vendor public storage bootstrap/cache; do if [ -w "$d" ]; then echo "escribible:    $d"; else echo "solo lectura:  $d"; fi; done'

title "Migraciones aplicadas"
docker compose exec -T api php artisan migrate:status | tail -n 8

title "Puertos 5432 / 6379 cerrados desde el host"
for p in 5432 5433 6379; do
    if (exec 3<>"/dev/tcp/127.0.0.1/$p") 2>/dev/null; then
        echo "localhost:$p  ABIERTO (revisar!)"
    else
        echo "localhost:$p  rechazado ✔"
    fi
done

title "Comunicación interna por DNS (desde la API)"
docker compose exec -T api php -r '
$pdo = new PDO("pgsql:host=db;port=5432;dbname=".getenv("DB_DATABASE"), getenv("DB_USERNAME"), getenv("DB_PASSWORD"));
echo "db    → ", gethostbyname("db"), "  PostgreSQL ", $pdo->query("show server_version")->fetchColumn(), PHP_EOL;
$r = new Redis(); $r->connect("redis", 6379); $r->auth(getenv("REDIS_PASSWORD"));
echo "redis → ", gethostbyname("redis"), "  PING ", var_export($r->ping(), true), PHP_EOL;'

title "Healthchecks configurados"
for c in $(docker compose ps -q); do
    docker inspect --format '{{.Name}}  {{if .State.Health}}{{.State.Health.Status}}{{else}}sin healthcheck{{end}}  restart={{.HostConfig.RestartPolicy.Name}}' "$c"
done

title "Tamaño de imágenes"
docker image ls --format 'table {{.Repository}}:{{.Tag}}\t{{.Size}}' | grep -E 'REPOSITORY|hotel-saas|postgres|redis'

title "docker compose stats (una muestra)"
docker compose stats --no-stream 2>/dev/null || docker stats --no-stream
