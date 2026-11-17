# MineMe docs

Context for anyone working on this repo, human or AI agent (Claude, Codex, Cursor, and others). Read this before making changes.

MineMe is a proof-of-concept Minecraft modpack sync system. Creators publish modpack versions to a Laravel backend as git-style commits. A Forge client mod brings a player's game folder up to date with the latest commit on every launch.

| Doc | What's in it |
|---|---|
| [architecture.md](architecture.md) | Data model, backend services, the publish flow, and the layout of the Forge mod |
| [sync-api.md](sync-api.md) | The contract for the diff endpoint that the mod calls |
| [decisions.md](decisions.md) | Product and infrastructure decisions, and what is in or out of scope |
| [development.md](development.md) | Commands, environment (WSL2 and Windows), testing, Docker |

The Forge mod has its own player-facing guide in [`../forge-mod/README.md`](../forge-mod/README.md), covering install, config, and what appears on screen.

When you change behavior these docs describe, update the doc in the same change.
