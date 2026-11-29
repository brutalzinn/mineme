# MineMe Fabric Mod

Fabric 1.20.1 client mod with the same modpack auto-sync as `forge-mod/`.
It is not a port: the build compiles the shared core (`../mod-core`) and the
Forge project's `client/ModpackSyncScreen` renderer directly, so
both loaders share the sync engine, progress tracking and progress screen.
Only the glue in `com.mineme.sync.fabric` is Fabric-specific:

- `MineMeFabric` - client entrypoint; runs the sync on a background thread.
- `FabricConfig` - reads/writes `config/mineme.properties`.
- `mixin/MinecraftMixin` - replaces the first title screen with the sync
  screen (once per session), like Forge's `ClientEvents`.

## Requirements

- Minecraft 1.20.1 with **Fabric Loader 0.14.21 or newer**.
- Fabric API is **not** required.

## Build and install

```bash
cd minecraft/fabric-mod
./gradlew build
cp build/libs/mineme-fabric-0.1.0.jar "/mnt/c/Users/rober/AppData/Roaming/.minecraft/mods/"
```

The first build downloads Loom and Minecraft and takes several minutes.
Use a Fabric profile in TLauncher; don't put the Forge and Fabric jars in the
same `mods/` folder.

## Config

Players don't edit anything: on first launch the game asks for the pack link
and saves it to `config/mineme/server.json` (see `forge-mod/README.md`
section 3). `config/mineme.properties` (`apiBaseUrl`, `modpackSlug`) is
created blank and is only a fallback when no link was saved. See section 4 for what the progress
screen shows - it behaves the same here. Sync state is stored in
`config/mineme/pack-state.json`, as on Forge.

## Keeping both loaders working

`mod-core/src/main/java`, and anything under `forge-mod/src/main/java` except
`MineMeMod`, `Config` and `client/ClientEvents`, is compiled into this mod too, so it must only use
plain Java and vanilla Minecraft classes (Mojang names). After changing
shared code, build both projects.
