# Development

## Environment

- The code runs in **WSL2 Ubuntu**, with PHP 8.4, Composer, Node, and JDK 17.
- **Minecraft runs on Windows** through TLauncher, using the Forge 1.20.1 profile. From WSL, the Windows game folder is `/mnt/c/Users/rober/AppData/Roaming/.minecraft/`.
- On this machine, `localhost:8000` is reachable from Windows into WSL2. If the networking mode changes, see `minecraft/forge-mod/README.md` for the fallback that uses the WSL IP address.
- `sudo` needs a real terminal. Agents can't run it, so ask the user to run it themselves.

## Repo layout and root Makefile

The Laravel app lives in `web/`; the mods live in `minecraft/`. Run backend commands from `web/`, or use the root `Makefile` from the repo root (`make help`): `make setup|dev|serve|queue|test|pint|dusk`, `make demo|demo-update|demo-remove`, `make mod` (Forge 1.20.1), `make mod-<project>`, `make mods` (every target in `minecraft/targets.json`, using `JDK21` for Java 21 targets), `make jars` (builds all and copies them to `output/` under their release asset names), `make install-mod`, `make docker-up|docker-down`, and `make deploy` (forwards to `web/Makefile`).

## Backend

Run from `web/`:

```sh
composer setup                                  # first-time setup
php artisan serve --host=0.0.0.0 --port=8000    # API and UI (the mod defaults to :8000)
php artisan queue:work --tries=3                # required for wizard and editor publishes
composer dev                                    # alternative: runs all dev processes

php artisan app:make-admin you@example.com      # give an existing account the admin role (first admin)
php artisan db:seed                             # roles + admin account from ADMIN_EMAIL / ADMIN_PASSWORD in .env
php artisan app:seed-demo-modpack               # creates slug `demo-pack` with one commit
php artisan mineme:ingest-ftp                   # publish whatever is waiting in the SFTP inboxes
php artisan app:create-demo-commit update       # next commit: modify plus two adds
php artisan app:create-demo-commit remove       # next commit: delete one file
curl "http://localhost:8000/api/modpacks/demo-pack/diff"
```

## Tests and style

```sh
composer test                                   # whole Pest suite
./vendor/bin/pest tests/Feature/Api/ModpackDiffApiTest.php
./vendor/bin/pest --filter="test name"
./vendor/bin/pint                               # format PHP
```

Tests under `Feature/` and `Unit/Services/` use `RefreshDatabase` on in-memory SQLite, with the queue set to `sync`.

### Browser tests (Laravel Dusk)

`tests/Browser/` holds Dusk tests that drive headless Chrome against a running server. `composer test` does not run them. `ModpackWizardEndToEndTest` registers a user, uploads `tests/Browser/fixtures/demo-pack/` through the wizard's folder picker, publishes, and checks that the sync API serves the files. `CommitEditorEndToEndTest` seeds a pack from that fixture, then in the file manager opens `config/`, deletes `config/example.toml`, goes back to the root, and uploads `tests/Browser/fixtures/edit-pack/` (one replaced file, one new file), publishes, and checks that the diff from the old commit contains exactly one add, one modify, and one delete.

One-time setup: install Google Chrome in WSL, run `php artisan dusk:chrome-driver --detect`, and create `.env.dusk.local` (gitignored) with `APP_URL=http://127.0.0.1:8001`, `DB_CONNECTION=sqlite`, an absolute `DB_DATABASE` pointing at an empty `database/dusk.sqlite`, `QUEUE_CONNECTION=sync`, and `REGISTRATION_ENABLED=true` (public registration is off by default via `config('auth.registration_enabled')`).

```sh
php artisan serve --host=127.0.0.1 --port=8001 &   # Dusk swaps in .env.dusk.local while it runs
php artisan dusk
```

## Forge mod

```sh
cd minecraft/forge-mod
./gradlew build      # -> build/libs/mineme-0.1.0.jar (the first run takes several minutes)
./gradlew test       # JUnit 5, covers the core package only
cp build/libs/mineme-0.1.0.jar "/mnt/c/Users/rober/AppData/Roaming/.minecraft/mods/"
```

`./gradlew runClient` cannot work here because there is no display and the real client runs on Windows. Verify in game through TLauncher, and check `.minecraft/logs/latest.log` for lines prefixed `[MineMe]`.

## Mod releases

`.github/workflows/mod-release.yml` builds the Forge and Fabric jars and publishes a GitHub release. Trigger it by pushing a tag (`git tag mod-v0.2.0 && git push origin mod-v0.2.0`) or run it by hand from the Actions tab with a version. The tag version overrides `mod_version` in both `gradle.properties`. Assets always have the names `mineme-forge-1.20.1.jar` and `mineme-fabric-1.20.1.jar`, so the landing page (`/#download`) links straight to `releases/latest/download/...`. Set `MINEME_MOD_REPOSITORY` (default `brutalzinn/mineme`) to point those links at another repo. The repo must be public, or anonymous downloads fail.

## Mod runtime test

`.github/workflows/mod-runtime-test.yml` boots a real client for every target in `minecraft/targets.json` (HeadlessMC under Xvfb, via `headlesshq/mc-runtime-test`). Each job starts the backend with `demo-pack`, installs the built jar, points it at the backend with `-Dmineme.packLink=http://127.0.0.1:8000/modpacks/demo-pack` (the same path as a player pasting the link and clicking Save), lets the test mod load a world, then checks that `mods/hello-mod.txt`, `config/mineme/pack-state.json` and `config/mineme/server.json` exist. It runs on pull requests that touch `minecraft/**` and on manual dispatch (the workflow must be on the default branch for dispatch). The game is launched with `-Dmineme.disableSyncScreen=true` so the sync screen never waits for a click; sync itself still runs.

## Docker

Run from `web/`. First-time setup: `cp .env.docker.example .env.docker`, then fill in `APP_KEY` with the output of `php artisan key:generate --show`. `.env.docker` is gitignored.

`docker compose up -d --build` starts everything the project needs:

- nginx on **`:8000`**, the same port the mod uses by default
- the PHP app, which runs migrations on startup
- a `queue-worker` using the database driver
- a `scheduler`, which runs `mineme:ingest-ftp` every minute
- `sftpgo`, the SFTP endpoint on **`:2022`** (SFTP only), after the one-shot `sftp-inbox-init` makes the shared inbox volume writable for SFTPGo and the app
- MySQL 8

Settings come from `.env.docker`. The `storage-app` named volume holds `storage/app` and is shared by the app, the worker, the scheduler, and nginx. The app stages uploads there, the worker ingests them, and nginx serves the blobs. The `sftp-inbox` volume is mounted at `/srv/ftp` in SFTPGo and at `storage/app/mineme-ftp-inbox` everywhere else; `sftpgo-data` holds SFTPGo's own database. Data survives rebuilds. `docker compose down -v` wipes it.

### SFTP smoke test

Open a pack's file editor (`/modpacks/{slug}/edit`), expand **Upload via SFTP** (the login is created automatically the first time), and copy the password. Then, from the host:

```sh
sftp -P 2022 ftp-pack@localhost      # username = the modpack slug
put -r mods config                    # any paths, nested as deep as you like
```

Within a minute (or immediately with **Publish pending uploads now**) the new version appears in the pack's History. SFTPGo's admin UI is not published; the app talks to its REST API over the Docker network with the `SFTPGO_*` settings in `.env.docker`.

### Live code in Docker (development)

`docker-compose.override.yml` is loaded automatically by `docker compose`. It mounts the working tree into `app`, `queue-worker` and `scheduler` and mounts `public/build` into nginx, so edits show up without rebuilding:

```sh
docker compose up -d --build --renew-anon-volumes   # first time, or after dependency/Dockerfile changes
docker compose up -d                                # day to day
```

To run the images alone, without the source mounted, use `docker compose -f docker-compose.yml up -d --build`.

- PHP and Blade changes apply on the next request.
- CSS and JS: run `npm run build` on the host.
- The queue worker runs `queue:listen` in development, so job and service changes apply to the next job without a restart.
- `vendor/`, `bootstrap/cache`, `storage/framework` and `storage/logs` stay inside the containers as anonymous volumes. The image keeps its production `vendor/` this way, and the host's dev packages and file ownership don't leak in. After changing `composer.json` or `composer.lock`, the Dockerfile or `docker/`, rerun the command above. `--renew-anon-volumes` refreshes `vendor/`.
- Laravel inside the container also reads the host `.env`, but `.env.docker` values win because they are real environment variables.

On a VPS, use `docker-compose.yml` alone.

Don't run `php artisan serve` at the same time, because both use port 8000. Seed the demo pack with `docker compose exec app php artisan app:seed-demo-modpack`.

Docker Desktop must have WSL integration enabled for this distro (Settings → Resources → WSL integration).
