# Decisions and constraints

These were decided by the project owner. Don't reopen them unless asked.

## Scope

- **End goal: host MineMe on a VPS** so the owner's friends can install the mod, sync the modpack, and play together. Prioritize whatever gets there; this is a PoC, so skip polish that doesn't serve it.
- **Universal mod: Forge and Fabric from MC 1.12.2 to latest** (decided 2026-11-21). One jar can't span that range, so there is one shared Java 8 core (`minecraft/mod-core/`) and one small loader project per (loader, MC range), each building its own jar. Per-target Gradle projects were chosen over Stonecutter/Architectury to keep the build simple; new targets go next to `minecraft/forge-mod/` and `minecraft/fabric-mod/` (for example `forge-1.12.2/`) and only contain loader glue plus a `SyncScreenModel` renderer. Work is tracked as tasks #1409–#1413 in the mineme project. Done so far: Forge 1.20.1, Fabric 1.20.1, Fabric 1.21.x (`minecraft/fabric-1.21/`, reusing `minecraft/fabric-mod/`'s glue sources), NeoForge 1.21.x (`minecraft/neoforge-1.21/`), Forge 1.21.x (`minecraft/forge-1.21/`), Forge 1.16.5/1.18.2/1.19.2 (`minecraft/forge-1.16|1.18|1.19/`, each with its own small PoseStack/MatrixStack screen copy), Fabric 1.18.2/1.19.2 (`minecraft/fabric-1.18|1.19/`, compiling `fabric-mod` glue plus the matching Forge project's screen). Fabric 1.16.5/1.17.1 (`minecraft/fabric-1.16|1.17/`; `fabric-mod`'s glue is kept Java 8 compatible for them, and 1.16 bundles slf4j + the log4j bridge as jar-in-jar since vanilla 1.16 has no slf4j). Forge 1.12.2 (`minecraft/forge-1.12/`, built with Unimined on modern Gradle instead of ForgeGradle 2.3, which needs Gradle 4 + Java 8). NeoForge 1.20.6 (`minecraft/neoforge-1.20/`, same glue as 1.21; ModDevGradle can't build NeoForge 20.4 and earlier, and NeoForge 1.20.1 loads the Forge 1.20.1 jar). Fabric 1.14/1.15 are not planned for now. The 1.20.2+ screen renderer is shared in `minecraft/gui-1.20.2/`. None is tested in-game yet.
- **All mod projects live under `minecraft/`** (decided 2026-11-21, user request). **The Laravel app lives under `web/`** (decided 2026-11-29, user request), so the root only holds `web/`, `minecraft/`, `docs/`, CI and the dev `Makefile`.
- **Forge and Fabric 1.20.1 share one sync implementation.** Both add `minecraft/mod-core/src/main/java`; `minecraft/fabric-mod/` also adds `minecraft/forge-mod/src/main/java` (excluding the Forge glue) for the 1.20 screen renderer instead of copying code, and uses Mojang mappings so `ModpackSyncEngine`, `SyncProgress` and `ModpackSyncScreen` compile unchanged. Fabric hooks the title screen with a mixin on `Minecraft.setScreen` rather than Fabric API, so players only need Fabric Loader. Its config is `config/mineme.properties` (Fabric has no config system).
- **Roles and ownership (spatie/laravel-permission).** Decided 2026-11-18, replacing the earlier "no ownership checks" call. Users see and manage only their own packs; `modpacks.manage-any` sees and manages all of them; the `admin` role passes every check (`Gate::before`). Public registration stays off, and admins create accounts at `/admin/users`.
- The current priority is a solid client sync experience: the sync engine, the in-game progress screen, and the restart prompt.

## Product

- **Files can live at any path in the modpack.** Creators must be able to add, update, and delete files anywhere (`mods/`, `config/`, `resourcepacks/`, `shaderpacks/`, nested folders, and so on). Upload UIs need a real path input or folder-preserving upload. Fixed "drop zone" pickers were rejected.
- **Managing files has to be easy for creators.** Prefer simple, low-friction add, update, and delete over power-user workflows. This matters most in `CommitEditor`.
- **Automatic restart may fail, and that is fine.** On Windows with TLauncher, `ProcessHandle` returns no command line, so `RestartManager` shows a "restart manually" message. This was accepted as good enough, so don't spend time fixing it.

## Infrastructure

- **Keep it simple.** Use Laravel's `database` driver for queue, cache, and session. **No Redis.** When in doubt, pick the simplest option.
- Local development uses SQLite. Docker uses MySQL 8. Tests use in-memory SQLite.
- Blobs live on the `public` disk and are served as static files. They are never streamed through PHP.
- **Large uploads go over SFTP, not the browser.** `docker-compose.yml` runs one SFTPGo container (SFTP only; plain FTP, FTPS and WebDAV disabled) with virtual users managed by the app over the REST API. Each modpack has at most one `ftp_accounts` row. The SFTP volume (`sftp-inbox`) is mounted at `/srv/ftp` in SFTPGo and `storage/app/mineme-ftp-inbox` in the app, so ingesting is a local file move. `mineme:ingest-ftp` runs every minute on the `scheduler` service, and the file editor's SFTP panel can publish immediately. FTP ingest never commits directly: it reuses `ProcessModpackCommit`/`CommitService`, the single commit path.

## Design

- Each commit stores a full snapshot rather than deltas (see [architecture.md](architecture.md)). This uses more rows but keeps diffs to two simple queries.
- Commits and blobs are immutable. A change always creates a new commit, and an identical snapshot is rejected (`NoChangesToCommitException`), never saved as an empty commit.
- **Rollback is a forward commit, not a head reset.** Moving `head_commit_id` back would leave clients on the newer commit fine, but would orphan history and break the "commits only move forward" model. A new commit with the old tree keeps the audit trail and needs no client changes.
- **History is ordered by the parent chain, not `created_at`.** History is linear (every commit's parent is the head at the time), so `Modpack::orderHistory()` walks from head. Commits created in the same second, or by a container with a skewed clock, still list in the right order. Timestamps are UTC everywhere (`APP_TIMEZONE`, `DB_TIMEZONE`, MySQL `--default-time-zone`), and the pack page clamps future times to "now" so it never shows "N seconds from now".
