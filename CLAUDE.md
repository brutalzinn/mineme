# CLAUDE.md

This file provides guidance to Claude Code (claude.ai/code) when working with code in this repository.

Shared context for all agents lives in [`docs/`](docs/README.md): architecture, the sync API contract, decisions, and development setup. When you change behavior those docs describe, update them in the same change.

## What this is

MineMe is a proof-of-concept Minecraft modpack sync system made of two parts that live in this repo:

- **Laravel 13 backend** (repo root): Livewire 3/Volt + Breeze UI, Pest tests. Creators publish modpack versions as git-style commits. Files are stored in content-addressable storage.
- **Forge 1.20.1 client mod** (`forge-mod/`, Forge 47.4.28, Java 17): on game startup it asks the backend for a diff and downloads, replaces, or deletes files under the game directory. See `forge-mod/README.md` for install, config (`mineme-common.toml`: `apiBaseUrl`, `modpackSlug`), and on-screen behavior.

Development happens in WSL2, while Minecraft (TLauncher) runs on Windows. Copy the built jar to `/mnt/c/Users/rober/AppData/Roaming/.minecraft/mods/`. Scope is Forge only for now; Fabric is deferred.

## Commands

Backend (run from the repo root):

```sh
composer setup                          # install, .env, key, migrate, npm build
composer dev                            # runs `php artisan dev` (server, queue, vite, etc.)
php artisan serve --host=0.0.0.0 --port=8000   # the mod defaults to localhost:8000
php artisan queue:work --tries=3        # needed for wizard/editor publishes outside tests
composer test                           # or ./vendor/bin/pest
./vendor/bin/pest tests/Feature/Api/ModpackDiffApiTest.php
./vendor/bin/pest --filter="some test name"
./vendor/bin/pint                       # code style
php artisan app:seed-demo-modpack       # creates slug `demo-pack` with one commit
php artisan app:create-demo-commit update|remove   # advances demo-pack to test incremental sync
```

Forge mod (run from `forge-mod/`):

```sh
./gradlew build                         # -> build/libs/mineme-0.1.0.jar
./gradlew test                          # JUnit 5, covers com.mineme.sync.core only
./gradlew test --tests '*UnknownCommitTest'
```

`runClient` cannot work here because the client runs on Windows and there is no display.

Docker: `docker compose up -d --build` runs nginx on port 8000, the PHP app (which migrates on startup), a `queue-worker`, and MySQL 8. The app and worker share the `storage-app` volume. Settings come from `.env.docker`, created from `.env.docker.example`. Local development uses SQLite. Tests use in-memory SQLite and `QUEUE_CONNECTION=sync`.

## Architecture

**Data model: a full snapshot per commit, not deltas.** `commits` use a 12-character string ID, have a `parent_id`, and are immutable (no `updated_at`). `commit_files` stores a row for *every* file in that commit's tree (`file_path`, `file_hash`, `change_type` = added/modified/unchanged), so any commit's tree can be loaded with one query and nothing walks the parent chain. `modpacks.head_commit_id` points at the latest commit. `file_blobs` is keyed by SHA1 `hash`.

**Backend services** (`app/Services`):
- `SnapshotDiffer` compares two `path => hash` arrays. It is pure and has no framework dependencies; keep it that way.
- `BlobStore` is content-addressable storage on the `public` disk at `blobs/{2}/{4}/{sha1}`. It deduplicates by hash and handles insert races.
- `CommitService` is **the only place that creates commits**. It applies puts/deletes to the head snapshot, diffs the result, and throws `NoChangesToCommitException` when nothing changed. It then writes the commit and its `commit_files` rows and moves the head, all in one transaction. Console commands, jobs, and Livewire components are thin wrappers around it.
- `ModpackDiffService` resolves the client's current commit to HEAD and builds an add/modify/delete manifest with public blob URLs.

**Sync API:** `GET /api/modpacks/{slug}/diff?current_commit={id}`. If `current_commit` is omitted, the response is a full install. If the commit is unknown, the endpoint returns **409** `{error: unknown_commit, action: reset}`, and the mod then discards its local state and retries once from scratch. API routes always render errors as JSON (`bootstrap/app.php`).

**Publishing flow (UI):** `ModpackWizard` (`/modpacks/create`) and `CommitEditor` (`/modpacks/{slug}/edit`) are Livewire components. They copy uploads into `storage/app/mineme-staging/{uuid}/`, create a `CommitJob` status row, and dispatch `ProcessModpackCommit`, which calls `CommitService`. The UI then polls `checkCommitJobStatus()` while the job moves through pending, processing, and done or failed.

**Forge mod layout:** `com.mineme.sync.core` holds the sync engine, manifest, `PackState` (`config/mineme/pack-state.json`), `SyncProgress`, and `RestartManager`. It must not import Forge or Minecraft classes so it stays unit-testable. `com.mineme.sync` is the Forge loader and config glue. `com.mineme.sync.client` replaces the title screen with the sync progress screen once per session. Sync runs on a background thread and never blocks or crashes startup when the network fails.

## Project constraints

- **File paths are arbitrary.** Modpack files can live at any relative path (`config/`, `resourcepacks/`, and so on), not just `mods/`. Every layer is path-agnostic, and the mod resolves paths safely under the game directory with traversal protection. Upload UIs must let creators set real paths and must not use fixed "drop zones." Managing files must stay easy for creators.
- **Keep infrastructure simple.** Use the `database` queue, cache, and session drivers. Do not use Redis.
- Automatic restart in `RestartManager` falls back to a "restart manually" message on Windows with TLauncher. This is accepted behavior, so don't try to fix it unless asked.

<laravel-boost-guidelines>
# Laravel Application

This repository contains a Laravel application. Complete the following setup before working on the user's request.

## Prerequisites

Verify that PHP and Composer are available:

```sh
php -v
composer -V
```

If either command is unavailable, detect the user's operating system and install the prerequisites with the appropriate command:

macOS:

```sh
/bin/bash -c "$(curl -fsSL https://php.new/install/mac/8.5)"
```

Windows PowerShell:

```powershell
Set-ExecutionPolicy Bypass -Scope Process -Force; [System.Net.ServicePointManager]::SecurityProtocol = [System.Net.ServicePointManager]::SecurityProtocol -bor 3072; iex ((New-Object System.Net.WebClient).DownloadString('https://php.new/install/windows/8.5'))
```

Linux:

```sh
/bin/bash -c "$(curl -fsSL https://php.new/install/linux/8.5)"
```

After installation, ask the user to restart their terminal. If the agent needs the restarted shell to continue, ask the user to reopen their terminal and rerun their original prompt.

## Agent Setup

Install Laravel Boost from the application root before making application changes:

```sh
composer require laravel/boost --dev
php artisan boost:install
```

Boost replaces these bootstrap instructions with guidelines tailored to the application. After installation, read `AGENTS.md` again and continue with the user's original request using the generated guidelines.
</laravel-boost-guidelines>
