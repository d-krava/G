# Docker image for GAAPSE (webapp)

## Prerequisites

- Docker CE with BuildKit enabled (default on recent installs)
- Optional: `hadolint`, `dive` for lint / image inspection locally; `./builder -H` / `-I` fall back to `hadolint/hadolint` and `wagoodman/dive` via Docker when not installed (hadolint config: `../.hadolint.yaml`)

## Quick start

```bash
cd docker

# 1. Prepare runtime configuration
cp custom/.env.example custom/.env
cp custom/personalization.json.example custom/personalization.json
# Edit custom/.env — point LDAP to a reachable host from the container.
# Redis is provided by the Compose stack (REDIS_*_SERVER='redis'); see compose.yaml.

# 2. Build (local checkout — dev)
./builder -B -l -v

# 3. Run locally (http://localhost:8080)
./builder -R -v

# 4. Stop
./builder -K
```

## Build modes

| Command | Dockerfile target | Use case |
|---------|---------------------|----------|
| `./builder -B` | `runtime-release` + `worker-release` | **Production / GitLab CI** (compositor: git clone + composer) |
| `./builder -B -l` | `runtime` + `worker` | Dev, Compose, uncommitted changes |

Release build (same as GitLab tag pipeline):

```bash
cd docker
export GAAPSE_GIT_REF=v2.0.0   # optional; CI uses CI_COMMIT_TAG
./builder -B -v -t "$(date +%y%m%d)" -s 001
```

One `docker build`: **compositor** stage clones GitLab and runs Composer → injects online help from [help-centers](https://gitlab.girondenumerique.fr/GirNumOpenSource/help-centers) (`centers/<slug>/help.md` + `images/`, default slug `gaapse`) → **runtime-release** copies the app tree.

Injection prefers a GitLab path-scoped archive (`path=centers/<slug>`), then falls back to a shallow git clone. If both fail or there is no `centers/<slug>/` folder yet, the image keeps the bundled `content/help/` from the GAAPSE checkout.

```bash
export HELP_CENTERS_GIT_REF=main      # optional
export HELP_CENTERS_SLUG=gaapse       # optional; another org uses their folder name
export HELP_CENTERS_ENABLED=0         # optional; skip fetch, use bundled content/help only
./builder -B -v
```

At **runtime**, set `HELP_ENABLED=false` in `.env` to hide help links and show an unavailable message on `/aide` (content is still whatever was baked into the image at build time).

**Lando:** `lando help-sync` runs the same overlay into the mounted project (`content/help` + `public/help/images`).

### Git authentication (release build `-B`)

The compositor runs `git clone` **inside** Docker. For a **private** repo, credentials must be supplied — Git cannot prompt in a build step.

| Where you build | What to do |
|-----------------|------------|
| **Local dev** | `./builder -B -l` — uses your checkout, **no clone** |
| **Local release test** | Create a GitLab [personal access token](https://docs.gitlab.com/user/profile/personal_access_tokens/) with `read_repository`, then: `export GITLAB_TOKEN=glpat-...` and `./builder -B` |
| **GitLab CI (tag job)** | Nothing — `CI_JOB_TOKEN` is set automatically; builder passes it as a **BuildKit secret** |

**How the secret works:** `builder` runs:

```bash
DOCKER_BUILDKIT=1 docker build --secret id=gitlab_token,env=GITLAB_TOKEN ...
```

Docker mounts the token at `/run/secrets/gitlab_token` **only during** the compositor `RUN` line. It is not stored in image layers or `--build-arg` (those would leak in `docker history`).

Without `GITLAB_TOKEN` or `CI_JOB_TOKEN`, you get `could not read Username for 'https://gitlab...'` — that is expected.

### GitHub auth for Composer (local and CI)

`composer install` downloads package zips from `codeload.github.com`. Anonymous requests are rate-limited (HTTP 429). Pass a GitHub PAT as a BuildKit secret — it is not stored in image layers.

**Local:**

```bash
export COMPOSER_GITHUB_TOKEN=ghp_...   # or: composer config --global github-oauth.github.com ghp_... is host-only
cd docker
./builder -B -l -v
```

Host `~/.config/composer/auth.json` is **not** visible inside Docker. The env var is required for image builds.

**GitLab CI:** add `COMPOSER_GITHUB_TOKEN` (Masked, Protected) in **gaapse** → Settings → CI/CD → Variables. The `quality` job and `./builder -B` pick it up automatically.

Classic PAT with no scopes is enough for public Packagist packages.

## GitLab CI

On **git tags**, `.gitlab-ci.yml` runs (runner tag `gaapse-ci`):

1. **quality** — MR/branches: `gn:lint`, `gn:stan`, `gn:test`
2. **build** — `./builder -B -t $CI_COMMIT_TAG -s ""` (webapp + worker)
3. **inspect** — `./builder -I -t $CI_COMMIT_TAG -s ""` (dive `--ci` on webapp + worker)
4. **push** — `docker login` then `./builder -P -t $CI_COMMIT_TAG -s ""` (versioned tag only, no `:latest`)
5. **promote-latest** — manual: `./builder -L -t $CI_COMMIT_TAG -s ""` (retag `:TAG` → `:latest`)
6. **clean** — `./builder -Dx -t $CI_COMMIT_TAG -s ""`

On a **branch** pipeline, **docker_snapshot** is a manual job. It builds the runner checkout (`./builder -B -l`) and pushes `:<branch-slug>.<short-sha>` without touching `:latest`.

Images are pushed to:

- `gitlab.girondenumerique.fr:5050/girnumopensource/docker_hub/gaapse-webapp.gir.num`
- `gitlab.girondenumerique.fr:5050/girnumopensource/docker_hub/gaapse-worker.gir.num`

### CI/CD variables (gaapse project)

Create the **deploy token** on the **docker_hub** project (see below), then add these variables in **gaapse** → Settings → CI/CD → Variables:

| Variable | Value | Flags |
|----------|--------|--------|
| `DOCKER_HUB_REGISTRY_USER` | Deploy token **username** (shown once at creation) | — |
| `DOCKER_HUB_REGISTRY_TOKEN` | Deploy token secret | Masked, Protected |
| `COMPOSER_GITHUB_TOKEN` | GitHub PAT for Composer dist downloads | Masked, Protected |

Built-in GitLab variables used by the push job (do not declare):

- `CI_REGISTRY` — registry host for `docker login` (e.g. `gitlab.girondenumerique.fr:5050`)

Optional override (usually omit):

- `DOCKER_HUB_IMAGE_PREFIX` — full image prefix if it differs from the `builder` default

### Deploy token (docker_hub project)

On **GirNumOpenSource/docker_hub** → Settings → Repository → **Deploy tokens**, create a token with:

| Scope | Required | Why |
|-------|----------|-----|
| `write_registry` | **Yes** | Push `:TAG`, branch snapshots, and `:latest` |
| `read_registry` | Recommended | Pull / layer checks; harmless to enable |

Do **not** enable `read_repository` or package scopes unless you need them — not required for image push.

Save the **username** and **token** at creation (token is shown only once). Store them in gaapse CI variables as above.

## Builder commands

| Flag | Action |
|------|--------|
| `-B` | Build webapp + worker release images from GitLab (`runtime-release` + `worker-release`) |
| `-B -l` | Build webapp + worker from local checkout (`runtime` + `worker`) |
| `-P` | Tag and push webapp + worker to docker_hub registry (versioned tag only) |
| `-L` | Promote an existing registry tag to `:latest` (webapp + worker) |
| `-R` | Run test container with config mounts |
| `-K` | Stop and remove test container |
| `-D` | Delete local webapp + worker images |
| `-Dx` | Delete local webapp + worker images + registry-tagged copies |
| `-g url` | Git URL for release build |
| `-t` / `-s` | Tag and subtag (default: date + `001`) |
| `-v` | Verbose |

## Dev stack with HTTPS (Compose + Caddy)

For a custom local domain and HTTPS (OIDC / Keycloak-friendly):

```bash
cd docker

cp custom/.env.example custom/.env
cp custom/personalization.json.example custom/personalization.json
cp compose.env.example compose.env   # optional

# In custom/.env, set for example:
#   DOMAIN='https://gaapse.gn.local'
#   OPENAPI_SERVER='https://gaapse.gn.local/api/v1'

# /etc/hosts
echo '127.0.0.1 gaapse.gn.local' | sudo tee -a /etc/hosts

docker compose -f compose.yaml up --build -d
```

Open **https://gaapse.gn.local** (Caddy uses a local CA via `tls internal`).

Trust the certificate once (browser / OS):

```bash
docker compose -f compose.yaml exec caddy caddy trust
```

Stop:

```bash
docker compose -f compose.yaml down
```

Caddy forwards `X-Forwarded-Proto` and `Host` to Apache on port 80. The app must honor those headers so PSR-7 URIs (OIDC logout, callbacks, etc.) use `https://` when the browser does.

| Layer | What to configure |
|-------|-------------------|
| **Application** | `akrabat/proxy-detection-middleware` (registered in `src/App/bootstrap/middleware.php`) rewrites the request URI from `X-Forwarded-*` headers. |
| **Apache** | `docker/configs/proxy-forwarded.conf` sets `HTTPS=on` when `X-Forwarded-Proto` is `https` (included via `/etc/apache2/conf.d/`). |
| **Production** | Set `TRUSTED_PROXIES` in `.env` to the reverse-proxy IP(s) so only trusted hops can influence scheme/host (empty = accept forwarded headers from any client, fine for local Compose). |

**Keycloak:** register `https://<GAAPSE_HOST>/*` under **Valid post logout redirect URIs** on the `gaapse` client (HTTPS only in production).

**Direct HTTP (port 8080):** `./builder -R` without the `https` profile still serves plain HTTP on `http://localhost:8080`. Set `DOMAIN='http://localhost:8080'` (or your dev URL) and use matching Keycloak redirect URIs for that mode.

**Diagnostic page (ADMINGN):** `/_admin/diagnostics` — PHP requirements, Redis/LDAP connectivity, proxy headers and resolved client IP (`TRUSTED_PROXIES`).

### Redis (included)

The Compose stack runs [redis-stack](https://redis.io/docs/stack/). Set in `custom/.env`:

```dotenv
REDIS_SERVER='redis'
REDIS_RESET_SERVER='redis'
LDAP_REDIS_SERVER='redis'
```

### Xdebug (optional)

```bash
docker compose -f compose.yaml -f compose.debug.yaml up --build -d
```

## Worker (scheduled cron jobs)

The Compose stack includes a **worker** service that runs [supercronic](https://github.com/aptible/supercronic) as PID 1. It is a **separate image**: PHP CLI + the application (no Apache, no `public/` assets).

```text
webapp  → Apache + HTTP (Caddy front) + public/
worker  → supercronic + console.php cron jobs (no httpd)
```

Both services mount the same `custom/.env`, `personalization.json`, and `var/logs` volume. LDAP and Redis must be reachable from the worker container (same as webapp).

### Enable / disable jobs

Set `CRON_*=1` or `0` in `custom/.env` (see `.env.example`). Schedules are fixed in `docker/configs/crontab.jobs`:

| Env flag | Schedule | Command |
|----------|----------|---------|
| `CRON_DEACTIVATE_USER` | `30 4 * * *` | `DeactivateUser` |
| `CRON_ROBOT_LOGS_PURGE` | `0 2 * * *` | `RobotLogsPurge` |
| `CRON_FLAG_INACTIVE_USERS` | `30 5 * * *` | `FlagAndDeactivateInactiveUser` |
| `CRON_SYNCHRONIZE_PASTELL` | `0 3 * * *` | `SynchronizePastellAccountWithGaapse` |

After changing flags, restart the worker:

```bash
docker compose -f compose.yaml restart worker
```

If no jobs are enabled, the worker exits with an error (misconfiguration is visible in `docker compose logs worker`).

### Logs and manual runs

```bash
docker compose -f compose.yaml up --build -d worker
docker compose -f compose.yaml logs -f worker

# Run a job once (same wrapper as cron)
docker compose -f compose.yaml exec worker /opt/run_cron_job RobotLogsPurge --dry-run

# Or invoke console directly
docker compose -f compose.yaml exec worker \
  su - apache -c "cd /var/www/localhost/htdocs && ./bin/console.php DeactivateUser"
```

Times are **Europe/Paris** (set in the Docker image).

## Image layout

| Path | Purpose |
|------|---------|
| `/var/www/localhost/htdocs/public` | Apache document root |
| `/var/www/localhost/htdocs/.env` | Mounted at runtime |
| `/var/www/localhost/htdocs/personalization.json` | Mounted at runtime |
| `/var/www/localhost/htdocs/var/logs` | Application logs — image `VOLUME`; Compose mounts a named volume (`gaapse-logs`) |
| `/var/www/localhost/htdocs/var/cache` | Twig filesystem compile cache (`var/cache/twig`) — lives in the container writable layer; discarded when the container is removed (no image `VOLUME`, no named volume) |
| `/home/www-data/.ssh` | SSH client key for Synology password sync. Bind-mounted on the **webapp** only |

**Caching:** Redis is the durable application/domain cache. `var/cache` is only the Twig compile cache — cheap and ephemeral per container. Do not add a named cache volume or a startup cache-clear unless you introduce multi-replica warm-up requirements.

## Container startup

The entrypoint (`/opt/mininit_webapp`) runs before Apache:

1. If `/home/www-data/.ssh` exists, chown it to `apache` and set `700` on directories and `600` on files (see Synology SSH below)
2. `app:personalize` — CSS from `personalization.json`
3. `assets:minify` — minify CSS/JS after personalization
4. `app:swagger:generate` — regenerate OpenAPI spec from `.env`
5. `httpd -DFOREGROUND`

Static CDN assets (`public/assets/`) are downloaded at **image build** time via Composer.
CSS/JS minification runs at **container startup** only — same as signclic.

## Dockerfile stages

| Stage | Role |
|-------|------|
| `builder` | Local context + Composer |
| `compositor` | Git clone GAAPSE + Composer + help-centers overlay (release) |
| `php-runtime` | Alpine + PHP CLI + extensions (shared) |
| `webapp-os` | `php-runtime` + Apache |
| `worker-os` | `php-runtime` + supercronic (no Apache) |
| `runtime` | Local webapp |
| `runtime-release` | Release webapp |
| `worker` | Local worker (no `public/`) |
| `worker-release` | Release worker (no `public/`) |
| `dev` | `runtime` + Xdebug (Compose debug) |

## Synology SSH (password sync)

`UpdatePassword` runs `src/script/altchgpass_syno` only from the webapp. An administrator password change (UI or HTTP API) calls it through Apache. The worker cron jobs never call it, so `openssh-client` is installed in the webapp image only.

The script forces `HOME=/home/www-data` and runs `ssh -nx root@<nas>`. `-n` closes stdin, so SSH cannot prompt for a password or to accept a host key. Compose bind-mounts a host directory onto that path (webapp service only):

```yaml
${GAAPSE_SSH_DIR:-./custom/ssh}:/home/www-data/.ssh
```

`GAAPSE_SSH_DIR` is optional (`docker/compose.env.example`). The default directory is `docker/custom/ssh` (gitignored except `.gitkeep`). The mount is writable: on startup `mininit_webapp` sets the owner to `apache` (the uid that actually runs `ssh`) and the modes OpenSSH accepts (`755` on `/home/www-data`, `700` on `.ssh`, `600` on files). That changes ownership of the host files to the container `apache` uid.

When `SYNOLOGY_SERVERS` is set, the directory must contain:

- a private key named `id_ed25519` or `id_rsa` (the script does not pass `-i`)
- `known_hosts` with the NAS host key

The matching public key must be in `root`'s `authorized_keys` on each NAS. Prepare the host files before the first start (the entrypoint will tighten modes afterwards):

```bash
mkdir -p docker/custom/ssh
ssh-keygen -t ed25519 -f docker/custom/ssh/id_ed25519 -N ''
ssh-keyscan -H nas.example.tld >> docker/custom/ssh/known_hosts
```

Leave the directory empty when `SYNOLOGY_SERVERS` is empty. Startup still succeeds; the NAS sync is skipped.

## Notes

- `vendor/bin` is not included in the image.
- App ownership via `COPY --chown=apache:apache` (no `chown -R` on the tree).
- Compose includes Redis; LDAP must be configured in `custom/.env`.
