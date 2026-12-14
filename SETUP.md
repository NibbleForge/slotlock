# Tooling Setup — Git, Docker, Docker Compose & Infisical CLI

Step-by-step installation guide for collaborators on **Windows**, **Ubuntu**, and **Fedora**.
You only need to follow *one* OS section (plus the common verification at the end).

## Reference versions (captured from the maintainer's machine)

Captured on **Fedora Linux 45 (Workstation Edition), x86_64** — the machine this project is
developed on. Install these versions where your OS/package manager offers them.

| Tool | Reference version | How it is installed on the reference machine |
| --- | --- | --- |
| Git | `2.56.1` (`git version 2.56.1`) | Fedora package `git-2.56.1-1.fc45.x86_64` |
| Docker Engine | `29.10.1`, build `c48360f` (`docker-ce` / `docker-ce-cli` `29.10.1-1.fc45`) | Docker's official Fedora repo (`docker-ce-stable`) |
| Docker Compose | `v5.8.1` — the **Compose plugin**, run as `docker compose` (no standalone `docker-compose` v1 binary) | Fedora package `docker-compose-plugin-5.8.1-1.fc45.x86_64` |
| Docker Buildx (bundled with the above) | `0.39.1` | Fedora package `docker-buildx-plugin-0.39.1-1.fc45.x86_64` |
| Infisical CLI | `0.43.98` (`infisical version 0.43.98`) | Manual binary at `/usr/local/bin/infisical` (not owned by any RPM package) |

> **Reading the "exact version" column honestly:** a pinned install is given wherever a
> package manager actually offers that exact release. Two exceptions, flagged again in their
> sections:
>
> - **Windows:** Docker and Compose come bundled inside Docker Desktop, and Git comes from
>   Git for Windows. Their version numbers are not the Linux ones (Desktop bundles its own
>   Engine; Git for Windows adds a `.windows.N` suffix). There, install the current release
>   and verify the *Engine/Compose/Git* numbers it reports — see the Windows section.
> - **Ubuntu's Git** comes from Ubuntu's repos and will be older than 2.56.1. That is fine
>   for this project (see the minimums below); building Git from source is only needed if you
>   must reproduce 2.56.1 exactly.

### Minimum acceptable versions

| Tool | Minimum | Reference (preferred) |
| --- | --- | --- |
| Git | `>= 2.43` | `2.56.1` |
| Docker Engine / Docker Desktop's bundled Engine | `>= 29.10.1` line, or the latest stable if your Desktop bundles newer | `29.10.1` |
| Docker Compose plugin (`docker compose`) | `>= v5.8.1` line, or latest stable bundled with Docker Desktop | `v5.8.1` |
| Infisical CLI | `0.43.98` (pin it — see below) | `0.43.98` |

### Verify (any OS, after installing)

```bash
git --version          # expect: git version 2.56.1  (Windows/Ubuntu: your OS's 2.x, >= 2.43)
docker --version       # expect: Docker version 29.10.1, build c48360f
docker compose version # expect: Docker Compose version v5.8.1   (note: space, not a hyphen)
infisical --version    # expect: infisical version 0.43.98
```

If `docker compose` reports "unknown command" you have Compose v1 (`docker-compose`) or the
plugin is missing — install the plugin as shown in your OS section; **do not** use v1.

---

## Windows (10 22H2+ / 11, PowerShell)

Docker on Windows means **Docker Desktop with the WSL 2 backend**. Everything below is run in
PowerShell. Run the few steps marked **(Admin)** from "Windows PowerShell (Administrator)".

### Prerequisites

- 64-bit Windows 10 Enterprise/Pro/Education **22H2 (build 19045) or newer**, or Windows 11.
- Hardware virtualization enabled in BIOS/UEFI (usually on by default).
- `winget` available (built into current Windows 11 / up-to-date Windows 10). Check:

```powershell
winget --version
```

### Step 1 — Install WSL 2 **(Admin, one time)**

```powershell
wsl --install            # installs WSL + Ubuntu; reboot when prompted
```

After rebooting, finish the Ubuntu first-run setup (create its user), then update WSL itself:

```powershell
wsl --update
wsl --set-default-version 2
wsl --list --verbose     # your distro should show VERSION 2
```

> Docker Desktop needs WSL `>= 2.1.5`. `wsl --update` covers this.

### Step 2 — Install Git

```powershell
winget install --id Git.Git -e
```

Close and reopen PowerShell (so `PATH` refreshes), then:

```powershell
git --version
```

Git for Windows versions look like `2.56.1.windows.1` — the `.windows.N` suffix is normal and
not a mismatch. If winget offers a newer 2.x than the reference, that is acceptable.
(Alternative: download the installer from <https://git-scm.com/download/win>.)

### Step 3 — Install Docker Desktop

```powershell
winget install --id Docker.DockerDesktop -e
```

Or download `Docker Desktop Installer.exe` from
<https://docs.docker.com/desktop/setup/install/windows-install/> and double-click it
(per-user install needs no admin rights; "all users" does).

Then:

1. Start **Docker Desktop** from the Start menu and accept the license/service terms.
2. Keep the **WSL 2 backend** (the default on systems that support it). If prompted to enable
   WSL 2 integration for your distro, accept.
3. Wait until the whale icon reports **"Engine running"**.
4. (Optional, recommended) Docker Desktop ▸ Settings ▸ Resources ▸ WSL Integration:
   enable integration for your distro **and** for your project folder's distro if you run the
   project inside WSL.

> **Where to run commands:** with the WSL 2 backend, `docker` / `docker compose` work from
> PowerShell, CMD, Windows Terminal, and inside WSL alike — they all talk to the same engine.
> For this project, run the commands in **PowerShell** (or WSL Ubuntu) from the repo folder;
> don't mix the two in one session.

### Step 4 — Install the Infisical CLI (pinned to 0.43.98)

Package managers (`winget install infisical`, Scoop) install the *latest* CLI, not 0.43.98.
To pin the reference version, use the official binary release:

1. Download the archive for your architecture from the v0.43.98 GitHub release:
   - Intel/AMD (x86_64): <https://github.com/Infisical/cli/releases/tag/v0.43.98> →
     `cli_0.43.98_windows_amd64.zip`
   - ARM64: `cli_0.43.98_windows_arm64.zip`
   - Unsure which? In PowerShell: `$env:PROCESSOR_ARCHITECTURE` — `AMD64` or `ARM64`.
2. Extract it. You get a single `infisical.exe`.
3. Put it somewhere stable and add that folder to your user `PATH`, e.g.:

```powershell
New-Item -ItemType Directory -Force "$env:USERPROFILE\.local\bin" | Out-Null
Expand-Archive .\cli_0.43.98_windows_amd64.zip -DestinationPath "$env:USERPROFILE\.local\bin" -Force
# if the exe ended up in a subfolder, move it up:
# Move-Item "$env:USERPROFILE\.local\bin\*\infisical.exe" "$env:USERPROFILE\.local\bin\" -Force
[Environment]::SetEnvironmentVariable("Path", [Environment]::GetEnvironmentVariable("Path","User") + ";$env:USERPROFILE\.local\bin", "User")
```

4. Close and reopen PowerShell, then verify (see Step 5).

> Simpler but unpinned alternative: `winget install infisical`, or with Scoop:
> `scoop bucket add org https://github.com/Infisical/scoop-infisical.git` then
> `scoop install infisical`. If you do this, `infisical --version` will show a newer release
> than 0.43.98 — note it when you report your setup (see "Report your versions").

### Step 5 — Verify on Windows

Reopen PowerShell first (PATH changes need a new terminal):

```powershell
git --version
docker --version
docker compose version
infisical --version
docker run --rm hello-world
```

Expected: Git `2.x`, Docker `29.x` (Docker Desktop bundles its own Engine build, so the build
hash suffix may differ from the Linux reference — check the number, not the hash), Compose
`v5.x`, Infisical `0.43.98`, and `hello-world` prints "Hello from Docker!".

### Step 6 — Configure Git identity (once)

```powershell
git config --global user.name "Your Name"
git config --global user.email "you@example.com"
git config --global core.autocrlf true   # Windows: let Git handle CRLF on checkout/commit
```

---

## Linux — Ubuntu (22.04 / 24.04 LTS, Debian-based)

You install **Docker Engine + the Compose plugin** from Docker's official apt repo (not
Ubuntu's `docker.io`), Git from Ubuntu, and Infisical from its pinned binary or its apt repo.

### Step 1 — Install Git and prerequisites

```bash
sudo apt-get update
sudo apt-get install -y ca-certificates curl git
git --version    # Ubuntu 24.04 ships Git 2.43.x — older than the 2.56.1 reference, but >= the 2.43 minimum
```

### Step 2 — Remove conflicting distro Docker packages (if any)

Docker CE conflicts with Ubuntu-packaged Docker. If you've installed any of these before,
remove them first:

```bash
sudo apt-get remove -y docker.io docker-doc docker-compose docker-compose-v2 podman-docker containerd runc 2>/dev/null || true
```

### Step 3 — Add Docker's official apt repository

```bash
sudo install -m 0755 -d /etc/apt/keyrings
sudo curl -fsSL https://download.docker.com/linux/ubuntu/gpg -o /etc/apt/keyrings/docker.asc
sudo chmod a+r /etc/apt/keyrings/docker.asc
echo "deb [arch=$(dpkg --print-architecture) signed-by=/etc/apt/keyrings/docker.asc] https://download.docker.com/linux/ubuntu $(. /etc/os-release && echo "$VERSION_CODENAME") stable" | sudo tee /etc/apt/sources.list.d/docker.list > /dev/null
sudo apt-get update
```

### Step 4 — Install Docker Engine 29.10.1 + Compose plugin v5.8.1 (pinned)

Check the exact version strings your repo offers (the suffix contains your Ubuntu codename,
e.g. `noble` for 24.04, `jammy` for 22.04):

```bash
apt-cache policy docker-ce docker-ce-cli docker-compose-plugin
```

Then install the reference versions — adjust the codename suffix to match what `apt-cache
policy` lists:

```bash
# Example for Ubuntu 24.04 (noble):
sudo apt-get install -y docker-ce=5:29.10.1-1~ubuntu.24.04~noble \
                        docker-ce-cli=5:29.10.1-1~ubuntu.24.04~noble \
                        containerd.io docker-buildx-plugin \
                        docker-compose-plugin
```

> If `5.8.1` is no longer listed for the Compose plugin (it has been superseded), install the
> listed `docker-compose-plugin` package as-is — Compose is backwards compatible for this
> project — and note the version you got. Pinning Docker Engine itself matters more, because
> containers behave the same across engine builds, but surprises there are harder to debug.

### Step 5 — Start Docker and allow running it without `sudo`

```bash
sudo systemctl enable --now docker
sudo systemctl status docker        # should be "active (running)"
sudo usermod -aG docker "$USER"
```

**Log out and back in** (or reboot) so the `docker` group membership takes effect. A new
terminal alone is not always enough.

### Step 6 — Install the Infisical CLI (pinned to 0.43.98)

Option A — pinned official binary (recommended; this is how the reference machine has it):

```bash
ARCH=$(uname -m)                                   # x86_64 or aarch64
case "$ARCH" in
  x86_64)  ASSET=cli_0.43.98_linux_amd64.tar.gz ;;
  aarch64) ASSET=cli_0.43.98_linux_arm64.tar.gz ;;
  *) echo "unsupported arch: $ARCH"; exit 1 ;;
esac
curl -fsSL -o /tmp/infisical.tar.gz "https://github.com/Infisical/cli/releases/download/v0.43.98/$ASSET"
sudo tar -xzf /tmp/infisical.tar.gz -C /usr/local/bin infisical
infisical --version                                # infisical version 0.43.98
```

Option B — Infisical's apt repo (installs the *latest* CLI, not pinned). Note the host moved
off Cloudsmith (`artifacts-cli.infisical.com`):

```bash
curl -1sLf 'https://artifacts-cli.infisical.com/setup.deb.sh' | sudo -E bash
sudo apt-get update && sudo apt-get install -y infisical
```

### Step 7 — Verify on Ubuntu

```bash
git --version
docker --version
docker compose version
infisical --version
docker run --rm hello-world       # works without sudo after Step 5; prints "Hello from Docker!"
```

### Step 8 — Configure Git identity (once)

```bash
git config --global user.name "Your Name"
git config --global user.email "you@example.com"
```

---

## Linux — Fedora (45 reference; same steps for recent Fedora)

This matches the reference machine exactly: Git from Fedora's repos, Docker CE from Docker's
Fedora repo, Infisical from the pinned binary.

### Step 1 — Install Git

```bash
sudo dnf install -y git
git --version    # Fedora 45: git version 2.56.1
```

### Step 2 — Add Docker's official Fedora repository

```bash
sudo dnf config-manager addrepo --from-repofile https://download.docker.com/linux/fedora/docker-ce.repo
```

> Older Fedora releases used `sudo dnf config-manager --add-repo
> https://download.docker.com/linux/fedora/docker-ce.repo` (or `dnf-plugins-core` first).
> On Fedora 41+ use the command above.

### Step 3 — Install Docker Engine 29.10.1 + Compose plugin v5.8.1 (pinned)

Latest (what `dnf install` resolves to — the reference packages):

```bash
sudo dnf install -y docker-ce docker-ce-cli containerd.io docker-buildx-plugin docker-compose-plugin
```

Pinned install of the reference builds (use this if you want them byte-for-byte):

```bash
sudo dnf install -y docker-ce-3:29.10.1-1.fc45 docker-ce-cli-1:29.10.1-1.fc45 \
                    docker-compose-plugin-5.8.1-1.fc45 \
                    containerd.io docker-buildx-plugin
dnf list --installed | grep -E 'docker|git'   # confirm: docker-ce 29.10.1, compose-plugin 5.8.1, git 2.56.1
```

If a pin fails because that build has rolled out of the repo, fall back to the unpinned
`dnf install` line above and record the versions you got.

### Step 4 — Start Docker and allow running it without `sudo`

```bash
sudo systemctl enable --now docker
sudo systemctl status docker        # should be "active (running)"
sudo usermod -aG docker "$USER"
```

**Log out and back in** (or reboot) so the `docker` group membership takes effect.

> Fedora ships Podman and can coexist with it, but do not install Fedora's own `docker`
> package or `podman-docker` alongside Docker CE — they conflict. Check with
> `rpm -q docker podman-docker` if `docker` behaves oddly, and remove distro packages if present.

### Step 5 — Install the Infisical CLI (pinned to 0.43.98)

Option A — pinned official binary (the reference machine's install in `/usr/local/bin` is not
RPM-owned, i.e. it was installed exactly like this):

```bash
ARCH=$(uname -m)                                   # x86_64 or aarch64
case "$ARCH" in
  x86_64)  ASSET=cli_0.43.98_linux_amd64.tar.gz ;;
  aarch64) ASSET=cli_0.43.98_linux_arm64.tar.gz ;;
  *) echo "unsupported arch: $ARCH"; exit 1 ;;
esac
curl -fsSL -o /tmp/infisical.tar.gz "https://github.com/Infisical/cli/releases/download/v0.43.98/$ASSET"
sudo tar -xzf /tmp/infisical.tar.gz -C /usr/local/bin infisical
infisical --version                                # infisical version 0.43.98
```

Option B — Infisical's RPM repo (installs the *latest* CLI; `yum` works too, it's `dnf`):

```bash
curl -1sLf 'https://artifacts-cli.infisical.com/setup.rpm.sh' | sudo -E bash
sudo dnf install -y infisical
```

### Step 6 — Verify on Fedora

```bash
git --version
docker --version
docker compose version
infisical --version
docker run --rm hello-world       # works without sudo after Step 4; prints "Hello from Docker!"
```

### Step 7 — Configure Git identity (once)

```bash
git config --global user.name "Your Name"
git config --global user.email "you@example.com"
```

---

## After installing: connect Infisical (all OSes)

Installing the tools is not the same as having project secrets. You also need an Infisical
invite (ask the team lead). Then, from a clone of this repo:

```bash
infisical login                 # opens a browser; sign in with your invited account
infisical init                  # select the SlotLock project (writes .infisical.json)
infisical secrets --env=dev     # sanity check: you can read the dev secrets
pre-commit install              # once per clone: blocks commits that contain secrets (Gitleaks v8.30.1)
```

`infisical run --env=dev -- docker compose up -d` then injects secrets when starting the
stack — full details, fallback `.env` flow, and secrets rules are in `ONBOARDING.md`.

## Report your versions

Paste the outputs of the four verification commands into your first PR description (or the
onboarding thread), e.g.:

```text
git --version          -> git version 2.56.1.windows.1
docker --version       -> Docker version 29.10.1, build ...
docker compose version -> Docker Compose version v5.8.1
infisical --version    -> infisical version 0.43.98
OS                     -> Windows 11 / Ubuntu 24.04 / Fedora 45
```

If anything is a newer release than the reference, that's fine — just say so, so drift gets
noticed deliberately rather than by accident.

## Troubleshooting

| Symptom | Fix |
| --- | --- |
| `docker: command not found` (Windows) | Docker Desktop isn't running — start it and wait for "Engine running". Then reopen the terminal. |
| `docker compose` → "unknown command" / only `docker-compose` works | You're on Compose v1 or the plugin is missing. Install `docker-compose-plugin` (Linux) / update Docker Desktop (Windows) and use `docker compose` with a space. |
| `permission denied` on the Docker socket (Linux) | You're not in the `docker` group yet, or haven't logged out/back in since adding yourself. Re-run Step 5/4 (`usermod -aG docker "$USER"`), log out and back in. Don't just `sudo` everything forever. |
| Docker Desktop says WSL version too old / won't start (Windows) | Run `wsl --update` in an Admin PowerShell, reboot, and make sure `wsl --list --verbose` shows `VERSION 2`. Also confirm virtualization is enabled in BIOS. |
| `git` / `infisical` not found after installing (Windows) | The install updated `PATH` for *new* terminals only. Close and reopen PowerShell. For the pinned Infisical binary, double-check the folder you added to `PATH` actually contains `infisical.exe`. |
| `sudo apt-get update` fails mentioning Cloudsmith (Ubuntu) | Your apt source still points at the retired Cloudsmith host. Remove the old Infisical source and re-run Option B in the Ubuntu section (new host: `artifacts-cli.infisical.com`). |
| Pinned apt/dnf install says version not found | That exact build rolled out of the repo. Run `apt-cache policy <pkg>` / `dnf list --available <pkg>`, install the listed replacement, and note the version you got in "Report your versions". |
| `infisical --version` shows a newer release than 0.43.98 | You used a package manager (winget/Scoop/apt/yum latest) instead of the pinned binary. Acceptable, but note it when reporting. To pin exactly 0.43.98, reinstall from the GitHub release binary as shown. |
| Line-ending churn in Git diffs (Windows) | Re-run `git config --global core.autocrlf true` (already in the Windows Git step). |

## References

- Infisical CLI install (official): <https://infisical.com/docs/cli/install>
- Infisical CLI releases (pinned binaries, incl. v0.43.98): <https://github.com/Infisical/cli/releases>
- Docker Desktop for Windows: <https://docs.docker.com/desktop/setup/install/windows-install/>
- Docker Engine on Ubuntu: <https://docs.docker.com/engine/install/ubuntu>
- Docker Engine on Fedora: <https://docs.docker.com/engine/install/fedora>
- Git for Windows: <https://git-scm.com/download/win>
- Microsoft WSL install: <https://learn.microsoft.com/windows/wsl/install>
