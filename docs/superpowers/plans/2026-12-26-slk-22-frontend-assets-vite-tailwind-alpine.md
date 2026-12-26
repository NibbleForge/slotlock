# SLK-22 Frontend Assets (Vite, Tailwind, Alpine) Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Make the scaffolded Vite/Tailwind setup actually ship: add Alpine.js, a sample page proving both work, a container-reachable Vite dev server, and an asset build in the Docker image.

**Architecture:** Reuse the Laravel Vite plugin already in `vite.config.js`. Add Alpine as an npm dependency and start it in `resources/js/app.js`. Add a minimal Blade sample page at `/sample` with Tailwind classes and an Alpine toggle, plus a feature test. Configure Vite to bind `0.0.0.0:5173` with HMR pointed at the host. Extend the Dockerfile to install Node and run `npm ci && npm run build` before dropping privileges. Publish port 5173 in Compose and document host/port.

**Tech Stack:** Laravel 13, Vite 8, Tailwind CSS 4, Alpine.js 3, laravel-vite-plugin 3, Node 22, Docker.

**Spec:** SLK-22 ticket (acceptance criteria in request). ONBOARDING.md "Supporting setup > Frontend assets". README tech stack (Blade + Alpine.js + Tailwind). SLK-18 (scaffold, container).

## Global Constraints

- PHP 8.4, Laravel 13, Node.js 22 LTS, Tailwind 4, Vite 8 (README approved versions; scaffold pins).
- Container runs as non-root `app` user (uid 1000); asset build must happen before `USER app`.
- Dev server binds to `0.0.0.0` inside the container and is published on `127.0.0.1:5173` only.
- No real secrets committed; `.env.ci` stays non-secret.
- CI Docker-build wiring is SLK-19's job; this plan only makes the Dockerfile build assets.
- Alpine is bundled via Vite, not loaded from a CDN.

## Pushback (ponytail ultra)

- Most of "Phase 2" already shipped in SLK-18 (Vite, Tailwind, laravel-vite-plugin, `resources/css/app.css`). This plan adds only what is missing: Alpine, the dev-server port, the sample page, the container build, and docs.
- No separate Vite dev service or nginx; dev runs inside the app container via `npm run dev` (ONBOARDING).
- No change to the default `welcome.blade.php`; a tiny dedicated sample view keeps the diff small and testable.
- No HMR-over-HTTPS or proxy; localhost:5173 is enough for local dev.
- No CI workflow edits; SLK-19 owns the Docker build job and will point at the Dockerfile changed here.

## Review Focus

- Vite dev server binds to `127.0.0.1` inside the container, so the host browser cannot reach it. (Task 2)
- HMR client URL resolves to the container hostname, breaking hot reload in the browser. (Task 2)
- Alpine directives are inert because `app.js` never calls `Alpine.start()`. (Task 1)
- `npm ci`/`npm run build` run after `USER app`, or node is absent, so the image build fails. (Task 5)
- Sample page test passes against a view that never loads the bundle, hiding a broken build. (Task 3/4)

---

### Task 1: Add Alpine.js and start it in the JS entry

**Files:**
- Modify: `package.json`
- Modify: `resources/js/app.js`
- Modify: `.gitignore`

**Interfaces:**
- Produces: `resources/js/app.js` registers `window.Alpine` and calls `Alpine.start()`; `package.json` lists `alpinejs`.

- [ ] **Step 1: Add the dependency**

In `package.json`, add a `dependencies` block (create it if absent):

```json
"dependencies": {
    "alpinejs": "^3.14.0"
}
```

Run `npm install` to update `package-lock.json`.

- [ ] **Step 2: Wire Alpine in the entry**

Replace the contents of `resources/js/app.js` with:

```js
import Alpine from 'alpinejs';

window.Alpine = Alpine;
Alpine.start();
```

- [ ] **Step 3: Ignore the local build output**

Append this line to `.gitignore`:

```text
/public/build
```

- [ ] **Step 4: Verify the bundle builds**

Run: `npm run build`
Expected: exit 0 and `public/build/manifest.json` exists.

- [ ] **Step 5: Commit**

```bash
git add package.json package-lock.json resources/js/app.js .gitignore
git commit -m "SLK-22: add Alpine.js and start it in the JS entry"
```

---

### Task 2: Configure Vite dev server for container reachability

**Files:**
- Modify: `vite.config.js`

**Interfaces:**
- Consumes: existing `server.watch.ignored`.
- Produces: dev server on `0.0.0.0:5173`, HMR client pointed at `localhost`.

- [ ] **Step 1: Add host/port/HMR to the server block**

Update `vite.config.js` so the `server` block reads:

```js
server: {
    host: '0.0.0.0',
    port: 5173,
    strictPort: true,
    hmr: { host: 'localhost' },
    watch: {
        ignored: ['**/storage/framework/views/**'],
    },
},
```

- [ ] **Step 2: Verify dev config parses**

Run: `node -e "import('./vite.config.js').then(()=>console.log('ok'))"`
Expected: prints `ok`.

- [ ] **Step 3: Commit**

```bash
git add vite.config.js
git commit -m "SLK-22: bind Vite dev server to container host"
```

---

### Task 3: Add a sample page proving Tailwind and Alpine

**Files:**
- Create: `resources/views/sample.blade.php`
- Modify: `routes/web.php`

**Interfaces:**
- Produces: `GET /sample` returns 200 with a Tailwind utility class and an `x-data` Alpine directive in the HTML.

- [ ] **Step 1: Create the sample view**

`resources/views/sample.blade.php`:

```blade
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Asset sample</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="bg-slate-100 text-slate-900">
    <main class="mx-auto max-w-md p-8">
        <h1 class="text-2xl font-bold text-indigo-600">Tailwind works</h1>
        <div x-data="{ open: false }" class="mt-4">
            <button @click="open = !open" class="rounded bg-indigo-600 px-3 py-1 text-white">Toggle</button>
            <p x-show="open" class="mt-2">Alpine works</p>
        </div>
    </main>
</body>
</html>
```

- [ ] **Step 2: Register the route**

In `routes/web.php`, add:

```php
Route::get('/sample', fn () => view('sample'));
```

- [ ] **Step 3: Verify manually**

Run: `php artisan serve --host=127.0.0.1 --port=8000` then open `http://127.0.0.1:8000/sample` after `npm run dev`.
Expected: styled heading and a working toggle.

- [ ] **Step 4: Commit**

```bash
git add resources/views/sample.blade.php routes/web.php
git commit -m "SLK-22: add sample page proving Tailwind and Alpine"
```

---

### Task 4: Feature test for the sample page

**Files:**
- Create: `tests/Feature/SampleAssetsTest.php`

**Interfaces:**
- Consumes: `GET /sample`.
- Produces: test fails unless the page contains the Tailwind marker and the Alpine directive.

- [ ] **Step 1: Write the failing test**

```php
it('renders the asset sample page', function () {
    $this->get('/sample')
        ->assertOk()
        ->assertSee('Tailwind works')
        ->assertSee('x-data');
});
```

- [ ] **Step 2: Run the test**

Run: `php artisan test --filter="renders the asset sample page"`
Expected: PASS.

- [ ] **Step 3: Commit**

```bash
git add tests/Feature/SampleAssetsTest.php
git commit -m "SLK-22: add feature test for asset sample page"
```

---

### Task 5: Build production assets in the Docker image

**Files:**
- Modify: `Dockerfile`
- Modify: `.dockerignore`

**Interfaces:**
- Consumes: `package.json`, `package-lock.json`, Vite config.
- Produces: image contains `public/build/manifest.json`.

- [ ] **Step 1: Ignore local build output in the Docker context**

Add this line to `.dockerignore`, next to the existing `node_modules/` and `vendor/` entries:

```text
public/build/
```

- [ ] **Step 2: Copy Node tooling into the PHP image**

Add after the composer COPY line:

```dockerfile
COPY --from=node:22-bookworm-slim /usr/local/bin/node /usr/local/bin/node
COPY --from=node:22-bookworm-slim /usr/local/bin/npm /usr/local/bin/npm
COPY --from=node:22-bookworm-slim /usr/local/lib/node_modules /usr/local/lib/node_modules
```

- [ ] **Step 3: Install and build before dropping privileges**

After `RUN composer install --no-interaction --optimize-autoloader --no-scripts`, add:

```dockerfile
RUN npm ci && npm run build
```

Keep `RUN useradd ...` and `USER app` after this step so the build runs as root.

- [ ] **Step 4: Verify the image builds**

Run: `docker compose build app`
Expected: exit 0.

- [ ] **Step 5: Verify the bundle exists in the image**

Run: `docker compose run --rm app sh -c 'test -f public/build/manifest.json && echo OK'`
Expected: prints `OK`.

- [ ] **Step 6: Commit**

```bash
git add Dockerfile .dockerignore
git commit -m "SLK-22: build production assets in the Docker image"
```

---

### Task 6: Publish the dev port and document it

**Files:**
- Modify: `docker-compose.yml`
- Modify: `README.md`

**Interfaces:**
- Produces: host browser can open `http://127.0.0.1:5173` while `npm run dev` runs in the container.

- [ ] **Step 1: Publish port 5173 in Compose**

In the `app` service, add to `ports`:

```yaml
- "127.0.0.1:5173:5173"
```

- [ ] **Step 2: Document the dev server**

Add a short subsection to `README.md` (under application setup) stating:

- Dev server: `docker compose exec app npm run dev`
- Host URL: `http://127.0.0.1:5173`
- Production build: `docker compose exec app npm run build` (also runs in the Docker build)
- Sample page: `http://127.0.0.1:8000/sample`

- [ ] **Step 3: Verify Compose config**

Run: `docker compose --env-file .env.ci config --quiet && echo OK`
Expected: prints `OK`.

- [ ] **Step 4: Commit**

```bash
git add docker-compose.yml README.md
git commit -m "SLK-22: publish and document Vite dev server port"
```

---

## Self-review notes

- Spec coverage: all four acceptance criteria mapped (Task 5 for build-in-container, Task 3/4 for sample page, Task 2/6 for dev server host/port, Task 5 keeps Dockerfile ready for SLK-19).
- Step scan: each step is one action; code blocks only where exact values are pinned (config, view, Dockerfile, Compose).
- Type consistency: route `/sample`, view `sample`, test filter string match.
- Review Focus: all five items have a owning task and a verification step.
- Proportion: plan stays short; no full file transcripts beyond pinned snippets.