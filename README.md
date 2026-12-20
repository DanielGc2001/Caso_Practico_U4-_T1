# Hotel SaaS — Backend Laravel endurecido con Docker Compose

API REST **multitenant de reservas de hotel** (Laravel 13 · PHP 8.4 · PostgreSQL 16 · Redis 7),
orquestada con Docker Compose para un despliegue reproducible y seguro en cualquier máquina.
Cada hotel es un *tenant*: comparte la plataforma pero nunca ve los datos de otro hotel.

> Unidad 4 — Trabajo autónomo: auditoría, endurecimiento y orquestación segura (Framework Programación Web, UPSE).

## Arquitectura de red y puertos

```
                    HOST (tu máquina)
                    └── localhost:8000  ◄── ÚNICO puerto publicado
                              │
 ┌──────────── red "edge" (bridge) ─────────────┐
 │   web  · Nginx sin root (:8080)              │
 │     │  FastCGI api:9000                      │
 │   api  · PHP-FPM + Laravel (:9000, expose)   │
 └─────┼────────────────────────────────────────┘
 ┌─────┼──── red "backend" (bridge, internal: true) ─────────────┐
 │   api        worker (queue:work)       scheduler (schedule)  │
 │     │             │                          │                │
 │     ├─────────────┴───────────┬──────────────┘                │
 │   db · PostgreSQL :5432    redis · Redis :6379                │
 │   (expose, sin ports)      (expose, sin ports, requirepass)   │
 └───────────────────────────────────────────────────────────────┘
 Volúmenes nombrados: pgdata · redisdata · app-storage
```

| Servicio | Imagen | Puerto | Usuario | Función |
|---|---|---|---|---|
| `web` | `nginxinc/nginx-unprivileged` + `public/` | **host 8000 → 8080** | `nginx` (101) | Único punto de entrada HTTP |
| `api` | `hotel-saas/app` (multi-stage) | 9000 (solo interno) | `appuser` (10001) | PHP-FPM, migraciones al arrancar |
| `worker` | `hotel-saas/app` | — | `appuser` | `queue:work redis` (correos y comprobantes) |
| `scheduler` | `hotel-saas/app` | — | `appuser` | `schedule:work` (libera reservas sin pago) |
| `db` | `postgres:16-alpine` | 5432 (solo interno) | `postgres` | Datos de tenants, usuarios y reservas |
| `redis` | `redis:7-alpine` | 6379 (solo interno) | `redis` | Colas, caché y sesiones |

## Requisitos

- Docker Engine 24+ con el plugin `docker compose` (o Docker Desktop).
- Puerto `8000` libre (se cambia con `APP_PORT` en `.env`).
- **No** se necesita PHP, Composer, Node ni PostgreSQL instalados en la máquina.

## Despliegue en una máquina limpia

```bash
git clone https://github.com/DanielGc2001/Caso_Practico_U4-_T1.git
cd Caso_Practico_U4-_T1
cp .env.example .env            # Windows PowerShell: Copy-Item .env.example .env
docker compose up -d --build
```

Eso es todo. En el primer arranque el contenedor `api`:

1. genera `APP_KEY` (si está vacía en `.env`) y la guarda en el volumen `app-storage`;
2. cachea configuración y rutas (`php artisan optimize`);
3. ejecuta `php artisan migrate --force`;
4. carga los datos demo (`SEED_DEMO_DATA=true`, seeder idempotente).

Espera ~1 minuto y comprueba:

```bash
docker compose ps                      # todos "healthy"
curl http://localhost:8000/api/health  # {"status":"ok","checks":{"database":"ok","redis":"ok"}}
```

## Verificación (evidencias de las Fases 1–4)

```bash
bash scripts/verificar.sh       # ps, whoami/id, permisos, puertos cerrados, DNS interno, tamaños, stats
bash scripts/e2e.sh             # login JWT → POST /reservas → pago → PUT /estado
docker compose logs -f worker   # ver los Background Jobs procesados en Redis
bash scripts/reinicio.sh worker # caída abrupta (SIGKILL) y reinicio automático
docker compose down && docker compose up -d
bash scripts/persistencia.sh <id_reserva>   # la reserva sigue en PostgreSQL
```

En Windows ejecuta los scripts desde **Git Bash**. Para probar los puertos en PowerShell:

```powershell
Test-NetConnection localhost -Port 5432   # TcpTestSucceeded : False
Test-NetConnection localhost -Port 6379   # TcpTestSucceeded : False
Test-NetConnection localhost -Port 8000   # TcpTestSucceeded : True
```

Comandos manuales equivalentes:

```bash
docker compose exec -it api sh -c 'whoami; id'
docker compose exec -it worker sh -c 'whoami; id'
docker compose exec -it api php artisan migrate:status
nc -zv localhost 5432 ; nc -zv localhost 6379     # Linux/macOS: Connection refused
docker compose stats --no-stream
```

## API de reservas

Base: `http://localhost:8000/api`. Todas las rutas salvo `health` y `auth/login` requieren `Authorization: Bearer <token>`.

| Método | Ruta | Rol | Descripción |
|---|---|---|---|
| GET | `/health` | — | Sonda de salud (PostgreSQL + Redis) usada por los healthchecks |
| POST | `/auth/login` | — | Devuelve el JWT (claims `sub`, `tid` = hotel/tenant, `role`) |
| GET | `/auth/me` · POST `/auth/logout` | todos | Usuario actual · revoca el token |
| GET | `/tipos-habitacion` | todos | Tipos de habitación del hotel |
| GET | `/disponibilidad?check_in=&check_out=` | todos | Habitaciones libres y precio |
| GET | `/habitaciones` | admin, recepcionista | Inventario físico |
| POST / PATCH | `/tipos-habitacion`, `/habitaciones` | admin | Alta / edición |
| GET | `/reservas?status=&desde=` | todos | Listado (el huésped solo ve las suyas) |
| POST | `/reservas` | todos | Crea la reserva (header opcional `Idempotency-Key`) |
| GET | `/reservas/{id}` | dueño o personal | Detalle con habitaciones e historial |
| POST | `/reservas/{id}/pago` | dueño o personal | `card_token`: `tok_visa` aprueba, `tok_declined` rechaza |
| PUT | `/reservas/{id}/estado` | personal; huésped solo cancela | `en_curso`, `finalizada`, `cancelada`, `confirmada` |

> En este proyecto el recurso de negocio es **reservas** (equivalente a los *pedidos* del enunciado):
> `POST /reservas` ≙ `POST /pedidos`, `PUT /reservas/{id}/estado` ≙ `PUT /pedidos/{id}/estado`.

Usuarios demo (password `password`): `ana@andes.test` (admin), `rita@andes.test` (recepcionista),
`hugo@andes.test` y `paola@andes.test` (huéspedes), `pedro@pacifico.test` (admin Pacífico),
`lucia@pacifico.test` (huésped Pacífico). Colección Postman: `postman/Reservas-Hotel-SaaS.postman_collection.json`.

## Medidas de endurecimiento

| Área | Medida |
|---|---|
| Secretos | `.env` fuera de Git (`.gitignore`) y fuera de la imagen (`.dockerignore`); solo se versiona `.env.example` sin secretos reales; `env_file` inyecta las variables |
| Imagen | `docker/php/Dockerfile` multi-etapa: `vendor` (Composer `--no-dev --optimize`), `assets` (Vite), `builder` (compila `pdo_pgsql`, `redis`, `intl`, `zip`, `pcntl`, `opcache`), `runtime` (PHP-FPM Alpine sin compiladores) y `web` (Nginx) |
| Usuario | `appuser` (uid 10001) sin shell; código propiedad de root (solo lectura); escritura solo en `storage/` y `bootstrap/cache/`; Nginx sin privilegios |
| Capacidades | `cap_drop: ALL` y `no-new-privileges` en web/api/worker/scheduler; `init: true` (tini) |
| Red | `backend` con `internal: true`; PostgreSQL y Redis sin `ports:`; solo `web` publica un puerto |
| Redis | Protegido con `requirepass`; persistencia AOF |
| Persistencia | Volúmenes nombrados `pgdata`, `redisdata`, `app-storage`; sin bind mounts de código |
| Salud | `pg_isready`, `redis-cli ping`, `GET /api/health` (API y Nginx), `pgrep` en worker/scheduler |
| Arranque | `depends_on` con `condition: service_healthy` |
| Resiliencia | `restart: unless-stopped` en todos los servicios |
| PHP | `php.ini-production`, `expose_php=Off`, OPcache sin revalidación, `APP_DEBUG=false` |
| Nginx | Solo ejecuta `index.php`; bloquea archivos ocultos (`.env`, `.git`); `server_tokens off` y cabeceras de seguridad |

## Desarrollo local (opcional)

El perfil endurecido no monta código. Para desarrollar con recarga en caliente:

```bash
docker compose -f compose.yaml -f compose.dev.yaml up -d --build
```

## Comandos útiles

```bash
docker compose logs -f api worker
docker compose exec -it api php artisan tinker
docker compose exec -it api php artisan reservas:expirar
docker compose down          # detiene (los datos se conservan en los volúmenes)
docker compose down -v       # ⚠ borra también los volúmenes (datos)
```

## Estructura

```
compose.yaml            Orquestación endurecida
compose.dev.yaml        Override solo para desarrollo (bind mount)
.env.example            Plantilla de variables (sin secretos)
.dockerignore           Contexto de build mínimo
docker/php/             Dockerfile multi-etapa, php.ini, pool FPM, entrypoint, healthcheck
docker/nginx/           Configuración del proxy / servidor web
scripts/                verificar.sh, e2e.sh, reinicio.sh, persistencia.sh
src/                    Código Laravel
postman/                Colección de pruebas de la API
```
