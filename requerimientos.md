# Checklist de requerimientos — unidad3-saas-demo

> Referenciado desde `.windsurfrules`. Marcar `[x]` al completar cada ítem.
> Ejecutar los pasos **en orden**; todos los comandos corren dentro de Docker.

## 1. Infraestructura Docker

- [x] `docker-compose.yml` con servicios `app`, `vite` y `db`
- [x] `docker/app/Dockerfile` con PHP 8.4-cli, extensiones `pdo_pgsql`, `intl`, `zip` y Node/npm
- [x] `.dockerignore` configurado
- [x] Servicio `db` con PostgreSQL 16, volumen persistente `pgdata` y healthcheck
- [x] Variables `DB_*` de PostgreSQL inyectadas al servicio `app` por entorno
- [x] Volumen `node_modules` para evitar escrituras lentas sobre el bind mount de Windows
- [x] Rendimiento: volumen `vendor` (nativo), opcache con revalidación de timestamps, `PHP_CLI_SERVER_WORKERS=4`, `watch.interval=1000` en Vite → requests ~0.4s (antes 3-15s)
- [x] Imagen del servicio `app` construida: `docker compose build app`

## 2. Scaffolding Laravel 13

- [x] Proyecto Laravel 13 creado en `./src` (`laravel/framework ^13.17`, `laravel/laravel v13.11.0`)
- [x] `src/.env` generado y `APP_KEY` seteada
- [x] `.env` configurado a `pgsql` (`DB_HOST=db`, `DB_DATABASE=saas_demo`, `DB_USERNAME=saas`)

## 3. Autenticación con Laravel Breeze

- [x] Paquete instalado: `laravel/breeze ^2.4` (dev)
- [x] Stack Blade instalado: controladores en `app/Http/Controllers/Auth`, vistas en `resources/views/auth`, rutas en `routes/auth.php`
- [x] Assets compilados (`npm run build` → `public/build`) y dev server Vite activo

## 3.1. Tailwind CSS v4

- [x] `tailwindcss ^4.0` + `@tailwindcss/vite` en `package.json` (sin dependencias v3: removidos `postcss`, `autoprefixer`)
- [x] Plugin `@tailwindcss/vite()` registrado en `vite.config.js`
- [x] `resources/css/app.css` en sintaxis v4: `@import 'tailwindcss'`, `@plugin '@tailwindcss/forms'`, `@theme` con font `Figtree`, `@source` para paginación de vendor
- [x] Config v3 eliminada (`postcss.config.js`, `tailwind.config.js`)
- [x] `npm run build` compila correctamente (CSS con variables de tema y utilities verificadas)
- [x] Páginas renderizan con estilos (`GET /login` → 200 con CSS compilado)
- [x] Dev server Vite accesible desde el navegador: `server.origin = 'http://localhost:5173'` en `vite.config.js` (evita que el `hot` file quede con `0.0.0.0`); `watch.usePolling` activado para HMR sobre bind mount de Windows
- [x] CORS habilitado en dev server (`server.cors: true`) — Vite 6+ restringe orígenes por defecto y bloqueaba `@vite/client`/`app.js` desde `localhost:8000`

## 3.2. Laravel Boost — desinstalado

- [x] ~~`laravel/boost ^2.10` instalado (dev)~~ → removido de `composer.json`/`vendor`
- [x] ~~`php artisan boost:install`~~ → artefactos eliminados (`.mcp.json`, `boost.json`, `.claude/`, `CLAUDE.md`, `AGENTS.md`, `BOOST_BROWSER_LOGS_WATCHER` del `.env`)

## 3.3. Multitenancy (tenant_id + subdominio)

Modelo: **una base de datos, aislamiento por columna `tenant_id`** con global scope.

- [x] Migraciones: `tenants` (name, slug único), `users.tenant_id` (FK), `projects` (tenant_id, name, description), `tasks` (tenant_id, project_id, user_id, title, is_done)
- [x] `App\Tenancy\TenantManager` — singleton con el tenant del request (registrado en `AppServiceProvider`)
- [x] Trait `App\Models\Concerns\BelongsToTenant` — global scope filtra por tenant + asigna `tenant_id` al crear (aplicado en `Project`, `Task`, `User`)
- [x] Middleware `ResolveTenant` en grupo `web`: resuelve `{slug}.localhost` → tenant (404 si no existe); usuario de otro tenant → redirigido a su subdominio; usuario con tenant en dominio central → redirigido a su subdominio
- [x] `Task` hereda `tenant_id` de su proyecto cuando no hay contexto (seeders/consola)
- [x] Registro en dominio central crea organización (slug único) + usuario admin y redirige a `{slug}.localhost/login`
- [x] Dashboard por tenant: resumen con contadores (proyectos, tareas, completadas) + link a Proyectos
- [x] Página `/projects` (`projects.index`): lista proyectos/tareas del tenant + crear proyecto + agregar/marcar tareas
- [x] Menú de navegación: links Dashboard + Projects en desktop (`x-nav-link`) y responsive (`x-responsive-nav-link`), con estado `active` por `routeIs`
- [x] Seeder idempotente: tenants `andes`/`pacifico` (hoteles), usuarios por rol (password `password`), proyectos demo
- [x] Verificado: cada hotel solo ve sus datos; subdominio inexistente → 404; login cruzado → redirect al subdominio propio
- [x] **Importante:** el seeder NO usa `WithoutModelEvents` (los eventos `creating` son parte de la asignación de `tenant_id`)

## 4. Base de datos

- [x] Contenedores levantados: `docker compose up -d` (app, vite, db healthy)
- [x] Migraciones ejecutadas en PostgreSQL (users, sessions, cache, jobs, etc.)
- [x] Tabla `users` y demás verificadas vía `psql`

## 5. Verificación final

- [x] App accesible en `http://localhost:8000` (`GET /` → 200)
- [x] Vite corriendo en `http://localhost:5173` (HMR, plugin Laravel detectado)
- [x] Registro de usuario funcional (`POST /register` → 302 a `/dashboard`)
- [x] Login / sesión funcionales (`GET /dashboard` autenticado → 200)
- [ ] PostgreSQL persiste datos tras `docker compose down && docker compose up -d`

## 6. Livewire (gestión de tareas reactiva)

- [x] `livewire/livewire` ^4.4 instalado vía `composer require` dentro del contenedor `app` (vendor en volumen nativo)
- [x] Componente `App\Livewire\TaskList` (`make:livewire TaskList --class`) + vista `resources/views/livewire/task-list.blade.php`
- [x] `/projects` renderiza un `<livewire:task-list>` por proyecto; add/toggle/edit/delete sin recargar página
- [x] Aislamiento de tenant verificado en componente (`$project->tasks()->findOrFail` + scope global)
- [x] Probado con `Livewire::test()` en tinker: addTask, toggle, deleteTask

## 7. Caso práctico — Backend de reservas de hotel (Unidad 3)

- [x] Tenants = hoteles (`andes`, `pacifico`); el seeder crea habitaciones, usuarios por rol y reservas en todos los estados
- [x] Migraciones v1.1: `users.role` (admin/recepcionista/huesped), `room_types`, `rooms`, `reservations`, `reservation_rooms` (tabla puente N:M), `reservation_status_histories`
- [x] Integridad en PostgreSQL: `CHECK` (fechas, capacidad, estados, montos) y `EXCLUDE USING gist` con `btree_gist`: una habitación no puede tener dos ocupaciones activas con fechas cruzadas
- [x] Máquina de estados `App\Enums\ReservationStatus`: pendiente → confirmada → en_curso → finalizada · cancelada (antes del check-in)
- [x] `App\Services\ReservationService` inyectado por el Service Container: disponibilidad por fechas, asignación de habitaciones con `lockForUpdate`, totales (IVA 15 %), check-in/out, salida anticipada, cancelación que libera habitaciones, `Idempotency-Key`
- [x] Pasarela desacoplada: `PaymentGateway` + `FakePaymentGateway`
- [x] API REST `/api` sin estado con JWT HS256 propio; middlewares `auth.jwt` (401), `tenant.api` (403), `role:` (403) con prioridad antes de `SubstituteBindings`
- [x] `ReservationPolicy`: el huésped solo ve, paga y cancela lo suyo; el personal opera todo el hotel
- [x] Jobs en cola: `SendReservationStatusNotification` y `GenerateReservationVoucher` (`afterCommit`)
- [x] Tarea programada `reservas:expirar` (cada 5 min): cancela reservas pendientes sin pago y libera habitaciones
- [x] Vista web `/reservations` (Blade) que reutiliza el mismo servicio
- [x] Corrección de seguridad: `ResolveTenant` corre antes del route-model binding
- [x] Zona horaria `America/Guayaquil` para que "hoy" sea la fecha local del hotel
- [x] 77 pruebas PHPUnit en verde (PostgreSQL y SQLite), colección Postman, evidencias de API y de concurrencia

## Notas

- `README.md` (raíz) documenta la instalación completa en un equipo nuevo (build, composer install, .env, up, migrate, verificación y troubleshooting).
- Tenants: `http://andes.localhost:8000` y `http://pacifico.localhost:8000` (`*.localhost` lo resuelven los navegadores modernos sin configurar hosts).
- Dominio central `http://localhost:8000`: registro de nuevas organizaciones.
- Comandos `artisan`/`composer` siempre con `docker compose exec -T app ...` o `docker compose run --rm -T app ...` (el flag `-T` evita errores de TTY en Windows).
- En Windows, las operaciones de Composer que crean/eliminan muchos archivos fallan sobre el bind mount; ejecutarlas en `/tmp` del contenedor y copiar el resultado a `/var/www/html`.
- Si el puerto 8000, 5173 o 5432 está ocupado, ajustar el mapeo en `docker-compose.yml`.
