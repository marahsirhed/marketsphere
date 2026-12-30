# Phase 6 - Final Delivery

## Deliverable

Create `MarketSphere-Frontend-Final.zip` at:

`C:\Users\Msys\Desktop\MarketSphere-Frontend-Final.zip`

The archive contains the complete frontend source package:

- `src/`
- `public/`
- `tests/`
- `docs/`
- `package.json`
- `package-lock.json`
- `vite.config.js`
- `.env.example`
- `.gitignore`
- `README.md`
- `API_INTEGRATION.md`
- `index.html`

## Excluded

- `node_modules/`
- `dist/`
- `dist-demo/`
- `coverage/`
- `.env`, `.env.local` and `.env.*.local`
- `.env.demo`
- browser-local synthetic demo source and demo fixtures
- Laravel vendor files and backend source
- database dumps and credentials
- PDF, ZIP or unrelated project archives

## Verification before delivery

From the frontend directory:

```sh
npm ci
npm test
npm run build
npm audit --omit=dev
```

Phase 5 verification is recorded in `docs/PHASE_5.md`.

## Git integration commands

Run these commands from the existing repository root. Replace the remote URL only
if the repository already uses a different GitHub remote. Do not push until you
have reviewed the staged frontend files.

```sh
git switch main
git pull --ff-only origin main
git switch -c marah/frontend
```

Copy the packaged frontend directory into the repository location selected by the
team. If the repository expects it at `frontend/`:

```powershell
Copy-Item `
  -Path "C:\Users\Msys\Desktop\MarketSphere-Phase3-Step1-Checkpoint\frontend\*" `
  -Destination ".\frontend\" `
  -Recurse `
  -Force
```

Then review, stage and commit only the frontend:

```sh
git status
git diff --stat
git add frontend
git diff --cached --stat
git diff --cached --name-only
git commit -m "Add MarketSphere frontend"
git push -u origin marah/frontend
```

After verifying the branch on GitHub, open a pull request from
`marah/frontend` into `main`.

Do not merge or push to `main` directly from this process.

## Delivery verification

- Final archive: `C:\Users\Msys\Desktop\MarketSphere-Frontend-Final.zip`
- Final staged package passed clean `npm ci`.
- Final staged package passed 19 automated tests.
- Final staged package passed production build.
- Final staged package reported 0 runtime vulnerabilities.
- Synthetic demo source and demo behavior scripts were excluded.
- Generated dependencies and build output were excluded.
