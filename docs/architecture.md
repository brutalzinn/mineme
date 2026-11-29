# Architecture

```
Creator (browser)                     Laravel backend                         Player (Windows)
  ModpackWizard / CommitEditor ──► staging dir ─► ProcessModpackCommit job        Forge mod
                                               └► CommitService ─► BlobStore      │
                                                       │               │          │ GET /api/modpacks/{slug}/diff
                                                 commits, commit_files  file_blobs ◄┘ then download blob URLs
                                                                       (public disk)
```

## Data model

Each commit stores a full snapshot, not a delta.

| Table | Key | Notes |
|---|---|---|
| `modpacks` | int `id`, unique `slug` | `loader_type` (forge or fabric), `mc_version`, `head_commit_id` pointing at the latest commit |
| `commits` | `char(12)` `id` | `parent_id`, `message`. Immutable: `created_at` only. |
| `commit_files` | int `id`, unique (`commit_id`, `file_path`) | One row for **every** file in the commit's tree. `change_type` is added, modified, or unchanged. Deleted files have no row. |
| `file_blobs` | `char(40)` SHA1 `hash` | `size_bytes`, `mime_type`, `storage_path`. Immutable and shared across modpacks. |
| `commit_jobs` | int `id` | Tracks an async publish: `status` is pending, processing, done, or failed. Also holds `error_message` and `resulting_commit_id`. |
| `ftp_accounts` | int `id`, unique `modpack_id`, unique `username` | Optional per-modpack SFTP login: encrypted `password`, `enabled`, `last_ingested_at`, `last_error`. |

Because every commit holds its full tree, any commit's contents load as `path => hash` with one query. Diffing two commits never walks the parent chain.

## Backend services (`app/Services`)

- **`SnapshotDiffer`** is a pure function that takes two `path => hash` arrays and returns add, modify, and delete sets. It has no framework dependencies; keep it that way.
- **`BlobStore`** is content-addressable storage on the `public` disk at `blobs/{hash[0:2]}/{hash[2:6]}/{hash}`. Storing identical bytes twice does nothing, and a race on duplicate inserts is handled.
- **`CommitService::createCommit($modpack, $filesToPut, $pathsToDelete, $message)`** is the **only** place that creates commits. It applies the changes to the head snapshot and diffs the result. If nothing changed, it throws `NoChangesToCommitException`. Otherwise it writes the commit and its `commit_files` rows and moves `head_commit_id`, all in one transaction. Console commands, jobs, and Livewire components are thin wrappers around it.
- **`CommitService::rollbackTo($modpack, $commitId)`** restores an earlier commit's tree. It never rewrites history: it creates a new head commit (parent = current head) whose snapshot equals the target's, so every client simply syncs forward. Blobs already exist, so nothing is re-uploaded. Exposed as `POST /modpacks/{slug}/rollback/{commit}` (owner, `modpacks.manage-any` or admin) from the History list on the pack page.
- **`ModpackDiffService::resolve($modpack, $currentCommit)`** builds the manifest the client needs to get from its current commit to HEAD. See [sync-api.md](sync-api.md).
- **`FtpAccountService`** creates, rotates and revokes the single SFTPGo login a modpack can have, through `SftpgoClient` (SFTPGo REST API, API key or cached JWT). `ModpackFtpPanel` (in the file editor) creates it automatically the first time it is shown and always shows the stored (encrypted) password; "revoke" in the UI means generating a new password, and the login itself is only deleted with the modpack. Usernames are the modpack slug; the home directory is `{ftp.home_root}/{username}`.
- **`FtpIngestService`** moves every file in a modpack's SFTP inbox into `storage/app/mineme-ftp-staging/{uuid}/`, creates a `CommitJob` and dispatches `ProcessModpackCommit`. Junk files (`.DS_Store`, `Thumbs.db`, `desktop.ini`) are deleted, unsafe paths go through `ModpackPath::normalize` and are left in place with `last_error` set. `mineme:ingest-ftp` runs every minute and ingests every enabled account; the file editor's SFTP panel (`ModpackFtpPanel`) has a "Publish pending uploads now" button that does the same for one pack. `ProcessModpackCommit` deletes the staging copies once the blobs exist.

## Roles and authorization

[spatie/laravel-permission](https://spatie.be/docs/laravel-permission) on `User` (`HasRoles`). Names live in `App\Support\Roles`.

- Permissions: `modpacks.create`, `modpacks.manage-any`, `users.manage`. Roles: `admin` (all of them) and `creator` (`modpacks.create`).
- `RolesAndPermissionsSeeder` is idempotent. A migration runs it (so roles exist everywhere, tests included) and gives every existing user `creator`. Self-registration, admin-created accounts and `UserFactory` all assign `creator`.
- `Gate::before` in `AppServiceProvider` lets the `admin` role through every ability, so admins manage everything even without explicit permissions.
- `ModpackPolicy`: view/update/delete = owner or `modpacks.manage-any`; create = `modpacks.create`. It's enforced in `ModpackController` (show, rollback), `CommitEditor` and `ModpackSettings` (mount, delete), `ModpackWizard::publish` and the `modpacks.create` route (`can:` middleware). `ModpackList` shows only the user's own packs unless they have `modpacks.manage-any`.
- Admin area `/admin/users` (`App\Livewire\Admin\UserIndex`, `UserForm`) sits behind `permission:users.manage` (spatie middleware aliases are registered in `bootstrap/app.php`). Admins list, create (with an initial password or an emailed reset link), edit (name, email, roles, direct permissions, password) and delete accounts. You can't delete yourself or remove your own admin role. Deleting a user cascades to their modpacks.
- Spatie caches permissions in the default cache store (`database`), so there's no Redis.

## Publish flow (web UI)

1. The creator uses `ModpackWizard` (`/modpacks/create`) or `CommitEditor` (`/modpacks/{slug}/edit`). Both include the shared drop zone (`resources/js/modpack-file-drop.js`), which uploads files in **5 MB chunks, 3 files in parallel**, through `ChunkedUploadController` (`POST /uploads`, `PUT /uploads/{id}/chunks/{n}` with an `X-Chunk-Sha1` header when the browser has SubtleCrypto, `POST /uploads/{id}/complete`). Failed chunks are retried with backoff, and failed files can be resumed. `ChunkedUploadStore` (filesystem only) keeps chunks in `storage/app/mineme-chunks/{id}/`, normalizes the target path with `ModpackPath` when the upload starts, verifies chunk SHA1s and the total size, and assembles the file into `storage/app/mineme-staging/uploads/{token}`. The browser then passes the tokens to the component's `attachUploads()`. Uploads are owned by the user who started them. PHP and nginx body limits only need to fit a 5 MB chunk. `app:prune-chunked-uploads` runs daily and removes uploads older than 24 h.
   - `CommitEditor` is a cPanel-style file manager: a folder tree, a file list for the open folder, create/delete folders, rename/move/delete, uploads into the open folder, in-place `.zip` extraction, and a textarea editor for text files (`CommitEditor::TEXT_EXTENSIONS`, up to 1 MB). Every edit changes an in-memory working tree (`$tree`: path => hash/size/staged file), and nothing is persisted until publish. Unchanged or moved files keep pointing at their existing blob. Uploads, extracted entries and edited text are copied into `storage/app/mineme-staging/{uuid}/` right away. On publish the tree is diffed against the head snapshot: blob-backed adds (moves and renames) pass the blob's own file to `CommitService`, which deduplicates it.
   - All user-supplied paths (upload paths, names, move targets, zip entry names) go through `App\Support\ModpackPath::normalize`, which rejects empty paths, absolute paths, drive letters, backslashes, NUL and `..`. Zip entries are streamed into staging, never `extractTo`'d. Unsafe entries are skipped and reported. There is a limit of 5000 entries and 1 GB uncompressed.
2. On publish, the wizard moves the claimed uploads into `storage/app/mineme-staging/{uuid}/<relative path>`. It then creates a `CommitJob` with status pending and dispatches `ProcessModpackCommit`.
3. The job, which runs on the database queue, calls `CommitService` and updates the `CommitJob` row.
4. The UI polls `checkCommitJobStatus()` until the job is done or failed.

Tests run with `QUEUE_CONNECTION=sync`, so the job runs inline.

## Client mods (`minecraft/`)

All mod code lives under `minecraft/`, one Gradle project per (loader, MC range), each building its own jar:

| Folder | Loader / MC | Java | Jar |
|---|---|---|---|
| `forge-mod/` | Forge 1.20.1 | 17 | `mineme-0.1.0.jar` |
| `fabric-mod/` | Fabric 1.20.1 | 17 | `mineme-fabric-0.1.0.jar` |
| `fabric-1.21/` | Fabric 1.21.x | 21 | `mineme-fabric-1.21-0.1.0.jar` |
| `neoforge-1.21/` | NeoForge 1.21.x | 21 | `mineme-neoforge-1.21-0.1.0.jar` |
| `neoforge-1.20/` | NeoForge 1.20.5–1.20.6 (20.6; compiles `neoforge-1.21`'s glue). NeoForge 1.20.1 players use the Forge 1.20.1 jar | 21 | `mineme-neoforge-1.20-0.1.0.jar` |
| `forge-1.21/` | Forge 1.21.x | 21 | `mineme-forge-1.21-0.1.0.jar` |
| `forge-1.19/` | Forge 1.19–1.19.2 (Forge 43) | 17 | `mineme-forge-1.19-0.1.0.jar` |
| `forge-1.18/` | Forge 1.18.2 (Forge 40) | 17 | `mineme-forge-1.18-0.1.0.jar` |
| `forge-1.16/` | Forge 1.16.5 (Forge 36) | 8 | `mineme-forge-1.16-0.1.0.jar` |
| `forge-1.12/` | Forge 1.12.2 (14.23.5.2860, built with Unimined; `GuiScreen` screen, `config/mineme.cfg`, bundles slf4j) | 8 | `mineme-forge-1.12-0.1.0.jar` |
| `fabric-1.19/` | Fabric 1.19–1.19.2 (reuses `fabric-mod` glue + `forge-1.19` screen) | 17 | `mineme-fabric-1.19-0.1.0.jar` |
| `fabric-1.18/` | Fabric 1.18.2 (reuses `fabric-mod` glue + `forge-1.18` screen) | 17 | `mineme-fabric-1.18-0.1.0.jar` |
| `fabric-1.17/` | Fabric 1.17.1 (reuses `fabric-mod` glue, own screen) | 16 | `mineme-fabric-1.17-0.1.0.jar` |
| `fabric-1.16/` | Fabric 1.16.5 (reuses `fabric-mod` glue, own screen, bundles slf4j) | 8 | `mineme-fabric-1.16-0.1.0.jar` |

Shared source folders (no build of their own): `mod-core/` (sync engine) and `gui-1.20.2/` (the 1.20.2+ `ModpackSyncScreen`, used by every 1.21 target). The 1.21 projects need Gradle itself to run on Java 21.

- **`minecraft/mod-core/`** holds `com.mineme.sync.core`: `ModpackSyncEngine`, `ModpackManifest`, `PackState`, `SyncProgress`, `SyncScreenModel`, `RestartManager`, and `UnknownCommitException`, plus their JUnit tests. It is a plain source folder (no Gradle build of its own): every loader project adds it with `srcDir '../mod-core/src/main/java'`, and `minecraft/forge-mod` runs its tests. It **must not import Forge or Minecraft classes** (slf4j and Gson are the only exceptions) and **must compile for Java 8**, because the same sources ship to MC 1.12.2 through latest. `minecraft/forge-mod`'s `./gradlew check` runs `compileCoreJava8` to enforce that.
  - `SyncLauncher` starts every sync on one daemon thread. `SyncSettings.resolve` picks the server: system properties, then the pack link saved in game (`SavedServer`, `config/mineme/server.json`), then the loader config (blank by default). With none, `SyncProgress` enters `NEEDS_LINK`; an unreachable server or unknown slug ends in `UNREACHABLE`. Both show the "Connect to a modpack" form (`Buttons.LINK_FORM`), whose Save calls `SyncLauncher.submitLink`; `PackLink` parses `https://host/modpacks/{slug}` (or the API URL) into base URL + slug. The website's pack page shows this link under "Share with players".
  - `SyncScreenModel` turns a `SyncProgress` snapshot into draw operations (rectangles, text) and a button state. Each Minecraft version only needs a small renderer that maps those onto its GUI API.
  - The engine downloads in parallel (4 threads), verifies each file's SHA1, deletes removed files, and saves the current commit to `config/mineme/pack-state.json`.
  - `resolveSafe()` resolves every relative path under the game directory and rejects path traversal.
  - Sync is offline-first: any network failure is logged and startup continues.
- **`com.mineme.sync`** (`MineMeMod`, `Config`) is the Forge/NeoForge glue (NeoForge uses `ModConfigSpec`; Fabric uses `com.mineme.sync.fabric`): `FMLCommonSetupEvent` and `ForgeConfigSpec` (`apiBaseUrl`, `modpackSlug`).
- **`com.mineme.sync.client`** is client-only. `ClientEvents` swaps the title screen for `ModpackSyncScreen` once per session. That screen is the 1.20+ (`GuiGraphics`) renderer of `SyncScreenModel`: overall and per-file progress bars, a scrolling file list, and a summary with Restart/Continue/Change server buttons, and the pack link form.
