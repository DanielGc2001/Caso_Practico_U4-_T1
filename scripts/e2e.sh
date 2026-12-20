#!/usr/bin/env bash
# Prueba End-to-End del flujo de reservas sobre el despliegue Docker.
# Requiere solo bash + curl (Linux, macOS o Git Bash en Windows).
#
#   bash scripts/e2e.sh                 # usa http://localhost:8000/api
#   BASE=http://localhost:8080/api bash scripts/e2e.sh
set -euo pipefail

BASE="${BASE:-http://localhost:8000/api}"
EMAIL="${EMAIL:-hugo@andes.test}"      # huésped del Hotel Andes (seeder)
STAFF="${STAFF:-rita@andes.test}"      # recepcionista del Hotel Andes
PASS="${PASS:-password}"

# Fechas futuras (GNU date o BSD date)
CHECK_IN=$(date -d '+40 day' +%F 2>/dev/null || date -v+40d +%F)
CHECK_OUT=$(date -d '+42 day' +%F 2>/dev/null || date -v+42d +%F)

title() { printf '\n\033[1;34m### %s\033[0m\n' "$*"; }
json_field() { sed -n "s/.*\"$1\":\"\{0,1\}\([^\",}]*\).*/\1/p" | head -n1; }

login() {
    curl -s -X POST "$BASE/auth/login" -H 'Accept: application/json' \
        -H 'Content-Type: application/json' \
        -d "{\"email\":\"$1\",\"password\":\"$PASS\"}" | json_field access_token
}

title "0. Salud de la API (PostgreSQL + Redis)"
curl -s "$BASE/health"; echo

title "1. Login JWT del huésped ($EMAIL) — contexto Tenant 'andes'"
TOKEN=$(login "$EMAIL")
[ -n "$TOKEN" ] || { echo "No se obtuvo token"; exit 1; }
echo "token: ${TOKEN:0:25}..."
curl -s "$BASE/auth/me" -H "Authorization: Bearer $TOKEN" -H 'Accept: application/json'; echo

title "2. Sin token → 401"
curl -s -o /dev/null -w "HTTP %{http_code}\n" "$BASE/reservas" -H 'Accept: application/json'

title "3. Tipos de habitación del hotel"
TIPOS=$(curl -s "$BASE/tipos-habitacion" -H "Authorization: Bearer $TOKEN" -H 'Accept: application/json')
echo "$TIPOS" | head -c 400; echo
TIPO_ID=$(echo "$TIPOS" | json_field id)

title "4. POST /reservas ($CHECK_IN → $CHECK_OUT, tipo $TIPO_ID)"
RESP=$(curl -s -w '\n%{http_code}' -X POST "$BASE/reservas" \
    -H "Authorization: Bearer $TOKEN" -H 'Accept: application/json' \
    -H 'Content-Type: application/json' -H "Idempotency-Key: e2e-$(date +%s)" \
    -d "{\"check_in\":\"$CHECK_IN\",\"check_out\":\"$CHECK_OUT\",\"guests\":1,\"rooms\":[{\"room_type_id\":$TIPO_ID,\"quantity\":1}]}")
BODY=$(echo "$RESP" | sed '$d'); CODE=$(echo "$RESP" | tail -n1)
echo "$BODY" | head -c 600; echo; echo "HTTP $CODE"
RES_ID=$(echo "$BODY" | json_field id)
[ -n "$RES_ID" ] || { echo "No se creó la reserva"; exit 1; }

title "5. Pago de la reserva $RES_ID (pendiente → confirmada, dispara jobs en Redis)"
curl -s -w '\nHTTP %{http_code}\n' -X POST "$BASE/reservas/$RES_ID/pago" \
    -H "Authorization: Bearer $TOKEN" -H 'Accept: application/json' \
    -H 'Content-Type: application/json' -d '{"card_token":"tok_visa"}' | tail -c 300

title "6. PUT /reservas/$RES_ID/estado → en_curso (check-in por recepción)"
STAFF_TOKEN=$(login "$STAFF")
curl -s -w '\nHTTP %{http_code}\n' -X PUT "$BASE/reservas/$RES_ID/estado" \
    -H "Authorization: Bearer $STAFF_TOKEN" -H 'Accept: application/json' \
    -H 'Content-Type: application/json' -d '{"status":"en_curso"}' | tail -c 300

title "7. Detalle final de la reserva"
curl -s "$BASE/reservas/$RES_ID" -H "Authorization: Bearer $TOKEN" -H 'Accept: application/json' | head -c 500; echo

echo
echo "RESERVA_ID=$RES_ID  → revisa 'docker compose logs worker' (jobs procesados) y"
echo "luego ejecuta: docker compose down && docker compose up -d && bash scripts/persistencia.sh $RES_ID"
