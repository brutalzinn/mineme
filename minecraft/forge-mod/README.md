# MineMe Forge Mod (client-side modpack auto-sync, vertical slice)

Minimal, playable-today client mod for Minecraft Forge **1.20.1**. On startup it
calls the MineMe Laravel backend's diff endpoint, downloads any new/changed
files and deletes any removed files.

As of this revision there **is** an in-game progress overlay and a restart
button (replacing the earlier console-only pass): the title screen is
replaced by a sync-progress screen on first launch, and if anything changed
you get a "Restart Game" / "Continue Without Restarting" choice. See section
5 for exactly what to expect on screen at each phase.

## 1. Forge version this targets

- Minecraft: `1.20.1`
- Forge: `47.4.28` (a Fabric build of the same mod lives in `../fabric-mod/`) (the `1.20.1-recommended` build at the time this was built,
  per `https://files.minecraftforge.net/net/minecraftforge/forge/promotions_slim.json`)

Before using the built mod jar, make sure your TLauncher profile has a
**Forge 1.20.1 - 47.4.28** profile installed (run the Forge installer for that
exact version against your TLauncher-managed `.minecraft` directory, or let
TLauncher install it from its Forge version list if it offers that exact
build). Plain Forge only - no other mod loader (Fabric/NeoForge/Quilt) is
needed or supported by this mod.

## 2. Installing the built jar

The build produces:

```
minecraft/forge-mod/build/libs/mineme-0.1.0.jar
```

Copy that jar into your real Windows `.minecraft/mods` folder. On this machine
that path was confirmed to exist at:

```
/mnt/c/Users/rober/AppData/Roaming/.minecraft/mods
```

(from WSL) which is the same folder as the Windows path
`C:\Users\rober\AppData\Roaming\.minecraft\mods` that TLauncher uses. If you
ever switch Windows accounts or TLauncher data directories, re-check that path
first - don't assume the username is always `rober`.

Example copy command (run from WSL):

```bash
cp minecraft/forge-mod/build/libs/mineme-0.1.0.jar "/mnt/c/Users/rober/AppData/Roaming/.minecraft/mods/"
```

Launch Minecraft through TLauncher using the Forge 1.20.1 / 47.4.28 profile.
The mod loads alongside any other mods already in that `mods/` folder (plus
whatever mods/configs this mod itself downloads into that same folder).

## 3. Configuring the backend URL and modpack slug

On first launch the mod writes a config file to:

```
C:\Users\rober\AppData\Roaming\.minecraft\config\mineme-common.toml
```

(i.e. `FMLPaths.CONFIGDIR.get()` on the Windows client - this is a different
directory from the `mods/` folder above). It contains two settings:

```toml
apiBaseUrl = "http://localhost:8000"
modpackSlug = "test-pack"
```

Edit both values, then restart Minecraft:

- **`modpackSlug`**: replace `"test-pack"` with the real slug the backend
  team reports for the seeded test modpack. Until you do, the mod logs a
  warning and skips syncing (it refuses to call the API with a blank slug,
  but a wrong placeholder slug will just get a 404-ish diff from the backend -
  check `logs/latest.log` if nothing seems to happen).
- **`apiBaseUrl`**: the default `http://localhost:8000` assumes the Laravel
  `php artisan serve` (or equivalent) is reachable at `localhost` *from the
  Windows side*. Because the backend actually runs inside WSL2 and the game
  client runs on native Windows, **`localhost` may or may not be reachable
  from Windows depending on your WSL2 networking mode**:
  - Newer WSL2 "mirrored" networking mode: `localhost` from Windows generally
    reaches WSL2 services directly - try the default first.
  - Older/NAT WSL2 networking mode: `localhost` from Windows will **not**
    reach the WSL2 VM. Use the WSL2 VM's IP instead. Get it by running this
    inside WSL:
    ```bash
    ip addr show eth0
    ```
    and using the `inet` address shown (e.g. `172.25.149.169` was this
    machine's address at the time this was written - it can change across
    WSL restarts, so re-check it if sync stops working). Set:
    ```toml
    apiBaseUrl = "http://172.25.149.169:8000"
    ```

## 4. The sync progress screen and restart button

The very first time the title screen would normally appear, this mod swaps
it out for a **sync progress screen** instead. What you should see, in order:

1. **"Syncing Modpack..."** title, with a status line under it. While the
   backend is being checked, the status line reads "Checking for
   updates..." and there is no progress bar yet (checking is a single quick
   HTTP call, so this may only flash briefly).
2. Once the diff arrives, every file of the pass is listed in a scrolling
   **file list** below the bars. Each row is tagged `+` (new file
   downloaded), `~` (existing file replaced) or `-` (obsolete file deleted)
   and shows its state: grey while pending, yellow with a percentage while in
   progress (the current file is highlighted and kept in view), green `ok`
   when done (orange for deletions), red `FAILED` on errors.
3. Deletions run first (status line `Deleting <path>`), then downloads. While
   downloading you see:
   - an **overall bar** with `N of M files - 12.3 MB / 40.0 MB (31%)`. Bytes
     are counted from the download stream; the expected size comes from the
     manifest's `size` or, if larger/known, the response's `Content-Length`.
     If any file's size is unknown, the bar falls back to finished-file count.
   - a **per-file bar** for the file currently downloading, with its bytes
     and percentage. Downloads run 4 at a time, so the current file can jump
     between entries - that's expected.
4. **If nothing changed** (already up to date) **or sync failed before any
   file was touched** (offline, bad response): the screen closes itself
   immediately and the real title screen appears. If a sync fails *after*
   files were processed (e.g. a hash mismatch), the screen stays with the
   summary and a **Continue** button so you can see which file failed.
5. **If anything was added/modified/deleted**: the screen switches to
   "Modpack updated! Restart to apply changes.", the overall line becomes a
   summary (e.g. `3 added, 1 replaced, 2 deleted - 40.0 MB downloaded`), the
   file list stays visible, and two buttons appear:
   - **Restart Game** - relaunches Minecraft with the exact same command line
     the current process was started with (via `ProcessHandle`, so it
     preserves the real TLauncher launch arguments/access token), then closes
     the current instance. If automatic restart isn't supported on this
     system, you'll see "Automatic restart isn't available on this system;
     please restart Minecraft manually" instead of a crash or a hang.
   - **Continue Without Restarting** - dismisses the screen and shows the
     normal title screen without relaunching.

This interception only ever happens once per game session (a static flag
latches after the first title-screen open attempt), so leaving a world and
returning to the title screen later will show the normal title screen, not
the sync overlay again.

All of the same `[MineMe]`-prefixed log lines from before are still written
to the normal Forge/Minecraft log file (the GUI is additive, not a
replacement for logging):

```
C:\Users\rober\AppData\Roaming\.minecraft\logs\latest.log
```

```
[MineMe] Checking for modpack updates: http://172.25.149.169:8000/api/modpacks/test-pack/diff
[MineMe] Syncing modpack: downloading 1 of 1 (mods/hello-mod.txt)
[MineMe] Sync complete, commit def456...
[MineMe] Restart Minecraft to apply changes.
```

If the backend is unreachable, you'll see a warning (not a crash), and the
progress screen will close itself and show the normal title screen since
there's nothing to report:

```
[MineMe] Could not reach modpack sync server (http://...); continuing offline. Cause: ...
```

The mod never blocks or crashes game startup because of network issues - sync
runs on a background thread and all failures are caught and logged.

Local sync state (which commit you're on) is stored at:

```
C:\Users\rober\AppData\Roaming\.minecraft\config\mineme\pack-state.json
```

Delete that file to force a full resync from scratch (equivalent to omitting
`current_commit` on the next diff call).

## Project layout (for future work)

- `../mod-core/src/main/java/com/mineme/sync/core/` - pure Java 8 sync engine
  and shared state, compiled into every loader: `ModpackSyncEngine`,
  `ModpackManifest`, `PackState`, `SyncProgress` (thread-safe snapshot the GUI
  polls), `SyncScreenModel` (version-free screen layout), `RestartManager`
  (process relaunch via `ProcessHandle` when available). No Forge/Minecraft
  imports, so it is unit-tested in isolation (tests in `../mod-core/src/test`,
  run by `./gradlew test` here).
- `src/main/java/com/mineme/sync/` - thin Forge loader glue (`MineMeMod`,
  `Config`) that wires the engine into `FMLCommonSetupEvent` and
  `ForgeConfigSpec`.
- `src/main/java/com/mineme/sync/client/` - client-only GUI: `ModpackSyncScreen`
  (the progress/restart screen) and `ClientEvents` (the `ScreenEvent.Opening`
  subscriber that swaps it in for the title screen exactly once per session).
  Kept in its own package/dist so none of it is ever loaded on a dedicated
  server.

## Building from source

```bash
cd minecraft/forge-mod
./gradlew build
```

Output jar: `build/libs/mineme-0.1.0.jar`. First run downloads the Gradle
wrapper, the Forge userdev toolchain, and decompiles vanilla Minecraft - this
takes several minutes and a lot of network I/O; subsequent builds are fast.

This project has no way to launch the actual Minecraft client from this build
environment (no display, and the real client runs on Windows via TLauncher) -
`./gradlew runClient` / `runData` are left as-is from the standard Forge MDK
template but are not expected to be run here.
