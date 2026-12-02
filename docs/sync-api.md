# Sync API

The Forge mod and the backend both depend on this contract. If you change it, update `ModpackDiffController` and `ModpackDiffService`, `ModpackSyncEngine` and `ModpackManifest` in the mod, and `tests/Feature/Api/ModpackDiffApiTest.php`.

## Pack link

Players paste one link into the game: the pack page URL `{base}/modpacks/{slug}` (shown under "Share with players"). The mod (`PackLink`) takes everything before `/modpacks/` (dropping a trailing `/api`) as the API base URL and the next path segment as the slug; query strings, fragments and further path segments are ignored. A 404 from the diff endpoint tells the player the pack wasn't found and shows the link form again.

## `GET /api/modpacks/{slug}/diff?current_commit={id}`

`current_commit` is optional and must match `^[a-f0-9]{12}$`. Leave it out for a fresh install.

### 200 OK

```json
{
  "modpack": { "slug": "demo-pack", "mc_version": "1.20.1", "loader_type": "forge" },
  "from_commit": "abc123def456",
  "to_commit": "0f1e2d3c4b5a",
  "add":    [{ "path": "mods/foo.jar", "hash": "<sha1>", "size": 1234, "url": "http://.../storage/blobs/.." }],
  "modify": [{ "path": "config/foo.toml", "hash": "<sha1>", "size": 99, "url": "..." }],
  "delete": [{ "path": "mods/old.jar" }]
}
```

- **Fresh install** (no `current_commit`): `from_commit` is `null` and every file appears in `add`.
- **Already at HEAD:** the three lists are empty and `from_commit` equals `to_commit`.
- **Modpack has no commits yet:** both commit fields are `null` and the lists are empty.
- `path` is relative to the game directory and can be **any** path, not only `mods/`.
- `url` is a public-disk URL for the blob. The client must check the downloaded bytes against `hash`.

### 409 Conflict: unknown commit

```json
{ "error": "unknown_commit", "action": "reset" }
```

The backend returns this when `current_commit` does not belong to this modpack, for example after the database was reset. The mod responds by discarding `pack-state.json` and retrying **once** with no `current_commit`.

### Deletes on the client

`pack-state.json` also records `files` (every path the pack installed) and `pendingDeletes`. A full install (no `current_commit`, including the 409 retry) returns an empty `delete` list, so the mod deletes any previously managed path that is missing from the new `add` list. It never touches files it did not install. After a delete, folders left empty are removed up to (not including) the game directory, so deleting a folder in MineMe removes it on the client; folders that still hold other files stay. A delete that fails (on Windows, a mod jar the running game has loaded is locked) stays in `pendingDeletes`. The commit pointer still advances. On Windows a detached `cmd` deletes the file a few seconds after Minecraft closes, and every launch retries pending deletes before syncing.

### Other errors

An unknown slug returns 404. Invalid `current_commit` returns 422. Every `api/*` route returns errors as JSON (`bootstrap/app.php`).
