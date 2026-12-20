#!/usr/bin/env bash
# Verifica que una reserva siga en PostgreSQL después de "docker compose down" + "up -d".
#   bash scripts/persistencia.sh <id_reserva>
set -euo pipefail
BASE="${BASE:-http://localhost:8000/api}"
ID="${1:?Indica el id de la reserva creada por scripts/e2e.sh}"

echo "Esperando a que la API esté healthy..."
for _ in $(seq 1 60); do
    curl -s "$BASE/health" | grep -q '"status":"ok"' && break
    sleep 2
done

TOKEN=$(curl -s -X POST "$BASE/auth/login" -H 'Content-Type: application/json' -H 'Accept: application/json' \
    -d '{"email":"hugo@andes.test","password":"password"}' | sed -n 's/.*"access_token":"\([^"]*\)".*/\1/p')

curl -s -w '\nHTTP %{http_code}\n' "$BASE/reservas/$ID" \
    -H "Authorization: Bearer $TOKEN" -H 'Accept: application/json' | head -c 600
echo
echo "Conteo directo en PostgreSQL (dentro de la red interna):"
docker compose exec -T db sh -c 'psql -U "$POSTGRES_USER" -d "$POSTGRES_DB" -c "select count(*) as tenants from tenants; select count(*) as reservas from reservations;"'
