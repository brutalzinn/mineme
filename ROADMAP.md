# MineMe — Roadmap
> Updated 2026-11-17. Focus: a Minecraft-feeling web UI that makes publishing a modpack trivial. Terse; `git log` holds detail.

## What is MineMe
Minecraft modpack sync: a Laravel 13 + Livewire 3 backend stores modpacks as git-style commits over content-addressable blobs, and a Forge 1.20.1 client mod syncs the player's game folder on launch.
House rules: `CommitService` is the only commit creator; no Redis (database queue/cache/session); original blocky styling with no Minecraft game assets; Blobs are static files on the public disk.

## Focus — the web UI should feel like Minecraft and never confuse a creator
Every page (shell, auth, profile, creator flow) uses the `mc-*` design system in `resources/css/app.css`; async actions show progress and disabled states; nothing needs a manual or a wiki to publish a pack.

## 🎯 Now
All planned tasks are done. Next: verify the Docker stack end to end (SFTP smoke test + wizard) before deciding whether to un-park the VPS deploy.
> **Sync rule (WIP=1):** exactly one task is 🟡 at a time (mirrors the single timer, if configured). On finish: mark ✅, log under Done (dated), promote next to 🟡, update this block. Never two 🟡; never lag.

## Plan — 3 days (deploy at end of each day)
**📅 Day 1 — 2026-11-17 · design system and shared components**
1. ✅ **Minecraft design system.** `resources/css/app.css` (panels, slots, badges, alerts, toast, empty state, dropzone, progress, table, button sizes, disabled/focus states).
2. ✅ **Restyle shared Breeze components.** `resources/views/components/*` — logo, inputs, labels, errors, buttons, nav links, dropdown, modal.

**📅 Day 2 — 2026-11-18 · shell, auth, profile, creator pages**
3. ✅ **Shell + landing + auth.** `layouts/app`, `layouts/guest`, `welcome`, `livewire/pages/auth/*`.
4. ✅ **Profile + dashboard.** `profile.blade.php`, `livewire/profile/*`, `dashboard.blade.php`.
5. ✅ **Creator pages polish.** list/show/settings/wizard/editor, drop-zone, `x-flash`, loading + mobile fixes.
> 🚀 **Deploy (end of Day 2)** — `npm run build` + `php artisan test --compact` + `php artisan dusk`; smoke the wizard on the Docker stack.

**📅 Day 3 — 2026-11-19 · large uploads**
6. ✅ **FTP/SFTP access per modpack.** SFTPGo container (SFTP only), per-pack account in `ftp_accounts`, `mineme:ingest-ftp` every minute reusing `ProcessModpackCommit`, settings panel with rotate/revoke + "publish now".
> 🚀 **Deploy (end of Day 3)** — `docker compose up -d --build`; smoke: upload over SFTP, confirm a new commit appears.

## Done
- 2026-11-17 — **FTP/SFTP access per modpack** (`a948db4`): SFTPGo service (SFTP only, atomic uploads via temp path), `ftp_accounts` + encrypted password, `SftpgoClient`/`FtpAccountService`/`FtpIngestService`, `mineme:ingest-ftp` every minute on a new `scheduler` service, settings panel (create/rotate/revoke/publish now), staging cleanup in `ProcessModpackCommit`, docs. Verified: `npm run build`, `docker compose config`, 133 Pest tests green.
- 2026-11-17 — **Creator pages polish** (`f43d6ac`): themed wizard, file manager/commit editor, modpack list, show page, settings (new `mc-panel-danger`), shared `x-flash`; mobile grids, disabled/loading states. Verified: `npm run build`, 117 Pest tests green.
- 2026-11-17 — **Profile + dashboard** (`2c6802d`): themed profile page + 3 forms, danger zone test hook, dashboard shell.
- 2026-11-17 — **Shell + landing + auth** (`0acc0c6`): hotbar nav (`data-testid="mc-nav"`), guest layout card, new MineMe landing, 6 auth pages, ThemeTest.
- 2026-11-17 — **Shared Breeze components** (`c550c3b`): original isometric grass-block logo, mc inputs/buttons/nav links/dropdown/modal.
- 2026-11-17 — **Minecraft design system** (`0cb757f`): `mc-panel-dark|flat`, `mc-slot`, `mc-badge-*`, `mc-alert-*`, `mc-toast`, `mc-empty`, `mc-dropzone`, `mc-progress`, `mc-table`, `mc-checkbox`, `mc-btn-sm|lg|amber`, real `:disabled`/`:focus-visible`, `prefers-reduced-motion`. Verified: `npm run build`, 108 Pest tests green.
- 2026-11-17 — Chunked uploads, cPanel-style file manager, commit-history ordering, Fabric mod, Dusk e2e (from the earlier autopilot runs).

## Parked (post-PoC — not now)
Deploy to a VPS (ignored for now), Fabric polish, per-user modpack ownership checks, hybrid/no-Redis scaling work.

---
## Reference
- Dev: `composer dev` (serve + queue + vite) on port 8000. Docker: `docker compose up -d --build`.
- Gates: `npm run build`, `php artisan test --compact`, `vendor/bin/pint --dirty --format agent`, `php artisan dusk`.
- Tracker: tasks.roblab.app project 29 (mineme). Docs: `docs/README.md`.
