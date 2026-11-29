# CLAUDE.md

This file provides guidance to Claude Code (claude.ai/code) when working with code in this repository.

Shared context for all agents lives in [`docs/`](docs/README.md): architecture, the sync API contract, decisions, and development setup. When you change behavior those docs describe, update them in the same change.

## What this is

MineMe is a proof-of-concept Minecraft modpack sync system made of two parts that live in this repo:

- **Laravel 13 backend** (`web/`): Livewire 3/Volt + Breeze UI, Pest tests. Creators publish modpack versions as git-style commits. Files are stored in content-addressable storage.
- **Forge 1.20.1 client mod** (`minecraft/forge-mod/`, Forge 47.4.28, Java 17): on game startup it asks the backend for a diff and downloads, replaces, or deletes files under the game directory. See `minecraft/forge-mod/README.md` for install, config (players paste the pack link in game; `mineme-common.toml` `apiBaseUrl`/`modpackSlug` is a blank fallback), and on-screen behavior.

Development happens in WSL2, while Minecraft (TLauncher) runs on Windows. Copy the built jar to `/mnt/c/Users/rober/AppData/Roaming/.minecraft/mods/`. A Fabric 1.20.1 client mod lives in `minecraft/fabric-mod/` (see its README); it compiles `minecraft/mod-core/` and the Forge project's `ModpackSyncScreen` directly, so keep those free of Forge imports.

## Commands

The root `Makefile` wraps the common dev tasks (`make help`; `make jars` builds every mod into `output/`). Backend (run from `web/`):

```sh
composer setup                          # install, .env, key, migrate, npm build
composer dev                            # runs `php artisan dev` (server, queue, vite, etc.)
php artisan serve --host=0.0.0.0 --port=8000   # the mod defaults to localhost:8000
php artisan queue:work --tries=3        # needed for wizard/editor publishes outside tests
composer test                           # or ./vendor/bin/pest
./vendor/bin/pest tests/Feature/Api/ModpackDiffApiTest.php
./vendor/bin/pest --filter="some test name"
./vendor/bin/pint                       # code style
php artisan dusk                        # browser tests; needs `php artisan serve --port=8001` + .env.dusk.local (see docs/development.md)
php artisan app:make-admin {email}      # bootstrap an admin (roles: admin, creator; see docs/architecture.md)
php artisan app:seed-demo-modpack       # creates slug `demo-pack` with one commit
php artisan app:create-demo-commit update|remove   # advances demo-pack to test incremental sync
```

Forge mod (run from `minecraft/forge-mod/`):

```sh
./gradlew build                         # -> build/libs/mineme-0.1.0.jar
./gradlew test                          # JUnit 5, runs mod-core's tests (com.mineme.sync.core)
./gradlew check                         # tests + compileCoreJava8 (core must build for Java 8)
./gradlew test --tests '*UnknownCommitTest'
```

Fabric mod (run from `minecraft/fabric-mod/`): `./gradlew build` -> `build/libs/mineme-fabric-0.1.0.jar`. No tests of its own; the shared engine is tested in `minecraft/forge-mod/`.

Fabric 1.21.x (run from `minecraft/fabric-1.21/`): `JAVA_HOME=<jdk 21> ./gradlew build` -> `build/libs/mineme-fabric-1.21-0.1.0.jar`. Gradle itself must run on Java 21 for MC 1.21 (locally: `~/.local/jdks/jdk-21.0.13.1+2`). It reuses `minecraft/mod-core/`, `minecraft/fabric-mod/`'s loader glue and the shared 1.20.2+ `ModpackSyncScreen` in `minecraft/gui-1.20.2/`.

Forge 1.21.x (run from `minecraft/forge-1.21/`): `JAVA_HOME=<jdk 21> ./gradlew build` -> `build/libs/mineme-forge-1.21-0.1.0.jar`. Forge 52.1.0 / MC 1.21.1, ForgeGradle 6; compiles `minecraft/mod-core/` + `minecraft/gui-1.20.2/` with its own Forge glue.

Forge 1.12.2 (`minecraft/forge-1.12/`): `./gradlew build` -> `build/libs/mineme-forge-1.12-0.1.0.jar` (SRG-remapped; ignore the `-dev` jar). Built with Unimined + MCP `stable_39`; all glue is in `MineMeMod` and a `GuiScreen` `ModpackSyncScreen`; config is `config/mineme.cfg`; slf4j is shaded into the jar.

Forge 1.16.5 / 1.18.2 / 1.19.2 (`minecraft/forge-1.16/`, `forge-1.18/`, `forge-1.19/`): `./gradlew build` -> `build/libs/mineme-forge-<ver>-0.1.0.jar`. ForgeGradle 6 (runs on Java 21; toolchain Java 8 for 1.16, 17 otherwise). Each has its own Forge glue and a PoseStack (`MatrixStack` on 1.16) `ModpackSyncScreen` copy.

Fabric 1.16.5 / 1.17.1 (`minecraft/fabric-1.16/`, `fabric-1.17/`) have their own Java 8 / Mojang-mapped `ModpackSyncScreen` and reuse `minecraft/fabric-mod/`'s glue, which must stay Java 8 compatible. Fabric 1.18.2 / 1.19.2 (`minecraft/fabric-1.18/`, `fabric-1.19/`): `./gradlew build` -> `build/libs/mineme-fabric-<ver>-0.1.0.jar`. They compile `minecraft/fabric-mod/`'s glue and the `ModpackSyncScreen` from `minecraft/forge-1.18|1.19/` (keep those screens free of Forge imports).

NeoForge 1.20.6 (`minecraft/neoforge-1.20/`): `JAVA_HOME=<jdk 21> ./gradlew build` -> `build/libs/mineme-neoforge-1.20-0.1.0.jar`. Compiles `minecraft/neoforge-1.21/`'s glue unchanged, so keep that glue compatible with NeoForge 20.6.

NeoForge 1.21.x (run from `minecraft/neoforge-1.21/`): `JAVA_HOME=<jdk 21> ./gradlew build` -> `build/libs/mineme-neoforge-1.21-0.1.0.jar`. ModDevGradle; compiles `minecraft/mod-core/` + `minecraft/gui-1.20.2/`, with its own NeoForge glue (`MineMeMod`, `Config` via `ModConfigSpec`, `ClientEvents`).

Automated game runs: `.github/workflows/mod-runtime-test.yml` (see docs/development.md). System properties override the loader config: `-Dmineme.apiBaseUrl`, `-Dmineme.modpackSlug` (`core.SyncSettings`), `-Dmineme.packLink` (pastes a pack link like the in-game form's Save; used by CI) and `-Dmineme.disableSyncScreen=true`. Every loader's title-screen hook only checks `instanceof` and asks `core.FirstTitleScreen.INSTANCE.claim(phase)` (once-per-session latch). The list of release targets (project, asset name, MC, loader, Java) is `minecraft/targets.json`, read by both mod workflows; add a new target there and to the download list in `welcome.blade.php` (ThemeTest cross-checks them).

`runClient` cannot work here because the client runs on Windows and there is no display.

Production deploy (`web/Makefile`): Apache + PHP-FPM on the `contabo` VPS, same layout as the other sites there (`/var/www/html/mineme.robertinho.net/prod`). `make setup` once, then `make deploy` (rsync over SSH). `FORCE_HTTPS=true` in the server `.env`.

Docker (from `web/`): `docker compose up -d --build` runs nginx on port 8000, the PHP app (which migrates on startup), a `queue-worker`, and MySQL 8. The app and worker share the `storage-app` volume. Settings come from `.env.docker`, created from `.env.docker.example`. `docker-compose.override.yml` is loaded automatically and bind-mounts the source into app, worker and scheduler, so code changes apply without a rebuild. Use `-f docker-compose.yml` alone for an image-only run (see docs/development.md). Local development uses SQLite. Tests use in-memory SQLite and `QUEUE_CONNECTION=sync`.

## Architecture

**Data model: a full snapshot per commit, not deltas.** `commits` use a 12-character string ID, have a `parent_id`, and are immutable (no `updated_at`). `commit_files` stores a row for *every* file in that commit's tree (`file_path`, `file_hash`, `change_type` = added/modified/unchanged), so any commit's tree can be loaded with one query and nothing walks the parent chain. `modpacks.head_commit_id` points at the latest commit. `file_blobs` is keyed by SHA1 `hash`.

**Backend services** (`web/app/Services`; backend paths below are relative to `web/`):
- `SnapshotDiffer` compares two `path => hash` arrays. It is pure and has no framework dependencies; keep it that way.
- `BlobStore` is content-addressable storage on the `public` disk at `blobs/{2}/{4}/{sha1}`. It deduplicates by hash and handles insert races.
- `CommitService` is **the only place that creates commits**. It applies puts/deletes to the head snapshot, diffs the result, and throws `NoChangesToCommitException` when nothing changed. It then writes the commit and its `commit_files` rows and moves the head, all in one transaction. Console commands, jobs, and Livewire components are thin wrappers around it.
- `ModpackDiffService` resolves the client's current commit to HEAD and builds an add/modify/delete manifest with public blob URLs.

**Sync API:** `GET /api/modpacks/{slug}/diff?current_commit={id}`. If `current_commit` is omitted, the response is a full install. If the commit is unknown, the endpoint returns **409** `{error: unknown_commit, action: reset}`, and the mod then discards its local state and retries once from scratch. API routes always render errors as JSON (`bootstrap/app.php`).

**Publishing flow (UI):** `ModpackWizard` (`/modpacks/create`) and `CommitEditor` (`/modpacks/{slug}/edit`) are Livewire components. They copy uploads into `storage/app/mineme-staging/{uuid}/`, create a `CommitJob` status row, and dispatch `ProcessModpackCommit`, which calls `CommitService`. The UI then polls `checkCommitJobStatus()` while the job moves through pending, processing, and done or failed.

**Mod layout:** `minecraft/mod-core/` holds `com.mineme.sync.core` (sync engine, manifest, `PackState` at `config/mineme/pack-state.json`, `SyncLauncher` + `PackLink`/`SavedServer` for the in-game pack link saved at `config/mineme/server.json`, `SyncProgress`, `SyncScreenModel`, `RestartManager`) and its tests; every loader project compiles it via `srcDir`. It must not import Forge or Minecraft classes, and must stay Java 8 compatible (target: MC 1.12.2 to latest); `minecraft/forge-mod`'s `./gradlew check` runs `compileCoreJava8` to enforce this. Per-version GUIs only render `SyncScreenModel` draw ops. `com.mineme.sync` is the Forge loader and config glue. `com.mineme.sync.client` replaces the title screen with the sync progress screen once per session. Sync runs on a background thread and never blocks or crashes startup when the network fails.

## Project constraints

- **File paths are arbitrary.** Modpack files can live at any relative path (`config/`, `resourcepacks/`, and so on), not just `mods/`. Every layer is path-agnostic, and the mod resolves paths safely under the game directory with traversal protection. Upload UIs must let creators set real paths and must not use fixed "drop zones." Managing files must stay easy for creators.
- **Keep infrastructure simple.** Use the `database` queue, cache, and session drivers. Do not use Redis.
- Automatic restart in `RestartManager` falls back to a "restart manually" message on Windows with TLauncher. This is accepted behavior, so don't try to fix it unless asked.

<laravel-boost-guidelines>
=== foundation rules ===

# Laravel Boost Guidelines

## Foundational Context

This application is a Laravel application running on PHP 8.4. Always use the APIs that match the installed major version of each package — do not assume a version.

Before relying on a package's API, confirm its installed version:
- PHP packages: run `composer show --direct` to list direct dependencies with versions, or `composer show <vendor/package>` for a single package.
- JS packages: check `package.json` for the installed versions.

## Skills Activation

This project has domain-specific skills available in `**/skills/**`. You MUST activate the relevant skill whenever you work in that domain—don't wait until you're stuck.

## Conventions

- You must follow all existing code conventions used in this application. When creating or editing a file, check sibling files for the correct structure, approach, and naming.
- Use descriptive names for variables and methods. For example, `isRegisteredForDiscounts`, not `discount()`.
- Check for existing components to reuse before writing a new one.

## Verification Scripts

- Do not create verification scripts or tinker when tests cover that functionality and prove they work. Unit and feature tests are more important.

## Application Structure & Architecture

- Stick to existing directory structure; don't create new base folders without approval.
- Do not change the application's dependencies without approval.

## Frontend Bundling

- If a frontend change doesn't show in the UI or you get a "Unable to locate file in Vite manifest" error, run `npm run build` or ask the user to run `npm run dev` or `composer run dev`.

## Documentation Files

- You must only create documentation files if explicitly requested by the user.

=== boost rules ===

# Laravel Boost

## Tools

- Laravel Boost is an MCP server with tools designed specifically for this application. Prefer Boost tools over manual alternatives like shell commands or file reads.
- Use `database-query` to run read-only queries against the database instead of writing raw SQL in tinker.
- Use `database-schema` to inspect table structure before writing migrations or models.
- Use `get-absolute-url` to resolve the correct scheme, domain, and port for project URLs. Always use this before sharing a URL with the user.
- Use `browser-logs` to read browser logs, errors, and exceptions. Only recent logs are useful, ignore old entries.

## Searching Documentation (IMPORTANT)

- Use `search-docs` before changes that depend on Laravel ecosystem APIs, behavior, configuration, or version-specific syntax. Skip it for copy-only edits and other changes where package documentation is irrelevant. Reuse sufficient results already in context instead of searching again.
- Pass a `packages` array to scope results when you know which packages are relevant.
- Use multiple broad, topic-based queries: `['rate limiting', 'routing rate limiting', 'routing']`. Expect the most relevant results first.
- Do not add package names to queries because package info is already shared. Use `test resource table`, not `filament 4 test resource table`.

### Search Syntax

1. Use words for auto-stemmed AND logic: `rate limit` matches both "rate" AND "limit".
2. Use `"quoted phrases"` for exact position matching: `"infinite scroll"` requires adjacent words in order.
3. Combine words and phrases for mixed queries: `middleware "rate limit"`.
4. Use multiple queries for OR logic: `queries=["authentication", "middleware"]`.

## Project Rules

- This project contains committed, area-grouped rules in `.ai/rules` when that directory exists, including path-scoped framework guidelines under `.ai/rules/boost`. Before you enter plan mode or create/edit any file, you MUST first: open @.ai/rules/index.md (it maps file globs to rule files), read every rule file whose globs cover the path(s) in scope, and run `grep -rin 'keyword' .ai/rules` to catch what a path match alone misses. Do not write code until you have read and are following every matching rule. If `.ai/rules` does not exist, continue without it.

## Artisan

- Run Artisan commands directly via the command line (e.g., `php artisan route:list`). Use `php artisan list` to discover available commands and `php artisan [command] --help` to check parameters.
- Inspect routes with `php artisan route:list`. Filter with: `--method=GET`, `--name=users`, `--path=api`, `--except-vendor`, `--only-vendor`.
- Read configuration values using dot notation: `php artisan config:show app.name`, `php artisan config:show database.default`. Or read config files directly from the `config/` directory.

## Tinker

- Execute PHP in app context for debugging and testing code. Do not create models without user approval, prefer tests with factories instead. Prefer existing Artisan commands over custom tinker code.
- Always use single quotes to prevent shell expansion: `php artisan tinker --execute 'Your::code();'`
  - Double quotes for PHP strings inside: `php artisan tinker --execute 'User::where("active", true)->count();'`

=== php rules ===

# PHP

- Always use curly braces for control structures, even for single-line bodies.
- Use PHP 8 constructor property promotion: `public function __construct(public GitHub $github) { }`. Do not leave empty zero-parameter `__construct()` methods unless the constructor is private.
- Use explicit return type declarations and type hints for all method parameters: `function isAccessible(User $user, ?string $path = null): bool`
- Use TitleCase for Enum keys: `FavoritePerson`, `BestLake`, `Monthly`.
- Prefer PHPDoc blocks over inline comments. Only add inline comments for exceptionally complex logic.
- Use array shape type definitions in PHPDoc blocks.

=== deployments rules ===

# Deployment

- Laravel can be deployed using [Laravel Cloud](https://cloud.laravel.com/), which is the fastest way to deploy and scale production Laravel applications.
- Activate the `deploying-to-cloud` skill whenever deploying to Laravel Cloud, configuring Cloud environments or resources, using the Cloud CLI, or troubleshooting Cloud deployments.

=== tests rules ===

# Test Enforcement

- Add or update tests for behavior and logic changes when a test provides meaningful regression coverage.
- Pure copy, styling, and layout-only changes do not require new or updated tests.
- When test coverage applies, run the affected tests and ensure they pass.
- Test the changed behavior and its important failure modes, but do not add tests beyond them.
- Read the `testing-best-practices` skill before writing tests.

=== laravel/core rules ===

# Do Things the Laravel Way

- Use `php artisan make:` commands to create new files (i.e. migrations, controllers, models, etc.). You can list available Artisan commands using `php artisan list` and check their parameters with `php artisan [command] --help`.
- If you're creating a generic PHP class, use `php artisan make:class`.
- Pass `--no-interaction` to all Artisan commands to ensure they work without user input. You should also pass the correct `--options` to ensure correct behavior.

### Model Creation

- When creating new models, create useful factories and seeders for them too. Ask the user if they need any other things, using `php artisan make:model --help` to check the available options.

## APIs & Eloquent Resources

- For APIs, default to using Eloquent API Resources and API versioning unless existing API routes do not, then you should follow existing application convention.

## URL Generation

- When generating links to other pages, prefer named routes and the `route()` function.

## Testing

- When creating models for tests, use the factories for the models. Check if the factory has custom states that can be used before manually setting up the model.
- Faker: Use methods such as `$this->faker->word()` or `fake()->randomDigit()`. Follow existing conventions whether to use `$this->faker` or `fake()`.
- When creating tests, make use of `php artisan make:test [options] {name}` to create a feature test, and pass `--unit` to create a unit test. Most tests should be feature tests.

=== livewire/core rules ===

# Livewire

- Livewire allows you to build dynamic, reactive interfaces in PHP without writing JavaScript.
- You can use Alpine.js for client-side interactions instead of JavaScript frameworks.
- Keep state server-side so the UI reflects it. Validate and authorize in actions as you would in HTTP requests.

=== volt/core rules ===

# Livewire Volt

- Single-file Livewire components: PHP logic and Blade templates in one file.
- Always check existing Volt components to determine functional vs class-based style.
- IMPORTANT: Always use `search-docs` tool for version-specific Volt documentation and updated code examples.
- IMPORTANT: Activate `volt-development` every time you're working with a Volt or single-file component-related task.

=== pint/core rules ===

# Laravel Pint Code Formatter

- If you have modified any PHP files, you must run `vendor/bin/pint --dirty --format agent` before finalizing changes to ensure your code matches the project's expected style.
- Do not run `vendor/bin/pint --test --format agent`, simply run `vendor/bin/pint --format agent` to fix any formatting issues.

=== pest/core rules ===

# Pest

- This project uses Pest. Create tests with `php artisan make:test --pest {name}`.
- Do not include the test suite directory in `{name}`. Use `SomeFeatureTest`, not `Feature/SomeFeatureTest`.
- Read the `testing-best-practices` skill for guidance on coverage, naming, structure, dependency isolation, and review.
- Do not delete tests or test files without approval. They are part of the application.

## Running Tests

- Run the narrowest set of tests that covers the change. Pass a file path or `--filter=testName` to `php artisan test --compact`.
- Rerun a test after each change to it.
- Run `vendor/bin/pest` to call the test runner directly. It accepts the same file path and `--filter=testName` arguments.

</laravel-boost-guidelines>
