# Troubleshooting

> **Windows + WSL2:** Docker Desktop and WSL2 interop issues are covered in the [last section](#wsl2-and-docker). macOS users can skip that section entirely.

---

## Conflict with LocalWP

Lando's Traefik proxy binds ports 80 and 443, which prevents LocalWP from starting its own Nginx.

- To work in LocalWP: run `lando poweroff` first
- To return to this project: stop all LocalWP sites and quit the app, then `lando start`

> **Important:** Before running `lando start` or `lando rebuild`, stop all sites in LocalWP and quit the app. If LocalWP is running during startup, the port conflict can interfere with Lando's initialization.

---

## Site 404, CORS errors, or can't log in (dotted project name)

Symptom: project name contains a dot (e.g. `local.mysite`), the README says `https://local.mysite.lndo.site`, but:

- the login page returns **404**, or
- the site loads but the browser console shows **CORS** errors loading CSS/JS from a different hostname (often with dots stripped: `localmysite.lndo.site` vs `local.mysite.lndo.site`)

**Cause:** Lando's default recipe proxy strips dots from the app name. The app is installed with the documented URL, but the proxy may only route the sanitized hostname unless the site hostname is set explicitly under `proxy:` (current Lenv templates do this).

**Fix:**

```bash
lenv rebuild
lando rebuild -y
```

Confirm `lando info` lists `https://{your-name}.lndo.site` under appserver URLs. Always browse the **documented** URL from `.lando/README.md`.

---

## Browser says "not secure" on `https://*.lndo.site`

Symptom: opening the site shows a **red "not secure"** warning, because the site uses Lando's development certificate signed by its own CA (`~/.lando/certs/LandoCA.crt`), and your browser does not trust it yet.

**Fix: trust the Lando CA on the host.**

```bash
lenv cert
```

This installs the CA into your system trust store (prompts for the `sudo` password) so the browser validates `https://*.lndo.site`. Check with `lenv cert status`, then **restart your browser**.

On Linux, `lenv cert status` compares the certificate the system trusts with the one Lando uses now. Lando makes a new CA when `~/.lando/certs` is lost or Lando is reinstalled. The old one then stays in the trust store, the browser warns again, and `lenv cert status` says "another certificate": run `lenv cert` once more.

- **Debian / Ubuntu / Mint:** `lenv cert` uses `update-ca-certificates`. It also detects **Arch / Manjaro**, **Fedora / RHEL** and **openSUSE**, and runs their commands. On Linux, Chromium and Edge read the browser NSS database (`~/.pki/nssdb`), which `lenv cert` updates too. Then **restart the browser**.
- **Firefox** uses its own certificate store. Import `LandoCA.crt` manually under Settings → Privacy & Security → Certificates → View Certificates → Authorities.
- **Windows + WSL2:** browsers read the Windows certificate store, where Lando normally installs its CA by itself. If the warning persists, open `LandoCA.crt` via the `\\wsl$` share and install it into **Current User → Trusted Root Certificate Authorities**.

---

## `lando start` lists an address as `ENOTFOUND`

Symptom: at the end of `lando start`, one group of URLs has a warning, and one address fails while
the others answer:

```text
⚠ APPSERVER NGINX URLS
  ✖ getaddrinfo ENOTFOUND give-gateway.local.test
  ✔ https://myapp.lndo.site/ [200]
```

**Cause:** after starting the app, Lando opens every address of its proxy from your machine. Every
`*.lndo.site` name points to `127.0.0.1` in public DNS, so those always resolve. A name outside
`lndo.site`, such as `give-gateway.local.test`, resolves only with a line in `/etc/hosts`. Without
that line, the request never reaches the webserver.

**The app works.** Open it at the addresses marked `✔`.

**Fix, only when you need that address** (for example, an OAuth callback address registered with a
payment provider). Point the name at Lando's proxy, which already routes it, with a certificate
from the Lando CA:

```bash
echo '127.0.0.1 give-gateway.local.test' | sudo tee -a /etc/hosts
```

In an app with its own `.lando.yml`, the name usually comes from that file. Lenv's
`.lando.local.yml` cannot take it away: Lando concatenates the lists of the two files
([`legacy-merge.js`](https://github.com/lando/core/blob/main/utils/legacy-merge.js)).

---

## `Xdebug:` lines on every command

Every PHP command prints `Xdebug: [Log Files] File '/tmp/xdebug.log' could not be opened` and
`Xdebug: [Step Debug] Time-out connecting to debugging client`. The command worked. The Xdebug
guide explains why and how to stop them:
[Xdebug lines on every command](xdebug.md#xdebug-lines-on-every-command).

---

## WSL2 and Docker

> **Windows + WSL2 only.** These problems come from running Lando inside WSL2, with Docker Desktop on Windows. [Lando supports this setup](https://docs.lando.dev/install/wsl.html), but WSL2 ↔ Windows interop breaks easily, especially after a Docker Desktop or Windows update.

### Diagnose and recover

Start here when **any** of these happen on WSL2:

| Symptom | Typical check |
|---|---|
| Site loads and `docker ps` shows containers, but `lando rebuild` hangs on *It seems Docker is not running* | `docker info` ✔, `lenv doctor` → ✖ PowerShell |
| `Could not automatically start Docker` but Docker Desktop is running | `docker info` works; `lando start` still fails |
| `WSL ERROR: UtilAcceptVsock: accept4 failed 110` | `lenv doctor` → ✖ PowerShell |
| `setup-build-engine FAILED` | Orphan `.exe` files (~500 MB) in the project root |
| `failed to connect to the docker API at unix:///var/run/docker.sock` | `lenv doctor` → ✖ Docker |
| Docker Desktop **WSL integration error** in the GUI | Often paired with both doctor failures above |
| `network <id> not found` after a WSL crash | Interop failure **plus** stale Docker networks |

These often share the same root cause: a stale WSL ↔ Windows bridge (vsock). Docker Desktop may look healthy while Lando setup cannot reach Windows.

**Site still works?** The containers that are already up keep running: you can open the site and run `docker exec`. The **Lando CLI**, though, cannot finish its setup phase until interop is back. Fix PowerShell first; do not assume Docker is the problem.

#### Diagnose first

```bash
lenv doctor
powershell.exe -NoProfile -Command "Write-Output ok"   # should print: ok
```

> **Do not run `lenv fix` or `lando start` while interop is broken.** Lando downloads a Windows build-engine `.exe` of about 500 MB into the project, and fails anyway. `lenv fix` blocks in this state; bare `lando start` does not.

#### Why this happens (three-layer stack)

| Layer | What it does | Symptom when broken |
|---|---|---|
| Ubuntu (WSL distro) | Your terminal, `lando`, `docker` CLI | Commands run, but cannot reach Windows |
| WSL ↔ Windows bridge (vsock) | Lets Linux call Windows (`powershell.exe`, etc.) | `UtilAcceptVsock: accept4 failed 110` |
| Docker Desktop (Windows) | Runs the engine; mounts `docker.sock` into WSL | `/var/run/docker.sock` does not exist |

After a Docker Desktop restart or update, it tries to reconnect to distros that are **already running**. If the vsock bridge is stale (common after sleep or hibernate, a crashed `lando start`, or a partial recovery), Docker cannot inject `docker.sock` **and** PowerShell calls from WSL time out.

Docker Desktop's **Restart WSL integration** button only retries Docker's side; it does **not** reset vsock state inside your running Ubuntu distro.

#### Why Lando says Docker is not running

`lando start` runs two phases:

1. **Lando internal setup:** build engine, development CA, Landonet. On WSL2 this needs WSL ↔ Windows interop (vsock).
2. **Start app containers:** runs only when phase 1 succeeds.

When phase 1 fails, Lando reports Docker is not running even though `docker info` works. **Docker is OK; Lando setup failed.**

Lando on WSL is a **hybrid**: your terminal is Linux, but the setup calls Windows binaries through vsock:

| What you run | Where it runs |
|---|---|
| `lando` CLI, `docker` CLI | Ubuntu (WSL) |
| Docker engine | Docker Desktop (Windows) |
| Lando build engine, CA install | Windows (`.exe` + PowerShell via interop) |

**Lenv cannot disable this:** neither `.lando.yml` nor the project templates control it.

#### Recovery ladder

Work through these levels **in order**. Re-run `lenv doctor` after Level 2 and Level 4 before starting Lando.

**Level 1: Project cleanup** (WSL, from the project directory)

```bash
lenv doctor
lenv fix                 # removes orphan .exe, runs lando update, then lando start
```

Or manually:

```bash
find . -maxdepth 1 -name '*.exe' -delete   # not rm -f *.exe: a name can start with -
lando update
lando start
```

**Level 2: Reset WSL** (Windows PowerShell or CMD, not inside Ubuntu)

```powershell
wsl --shutdown
```

Wait 5 to 10 seconds, reopen WSL, then check:

```bash
lenv doctor             # Docker and PowerShell should both be ✔
docker info             # optional
lando start             # or lenv fix for cleanup + lando update on WSL2
```

**Level 3: Docker Desktop WSL integration**

Only if `lenv doctor` still shows ✖ Docker after Level 2.

Docker Desktop → **Settings** → **Resources** → **WSL Integration** → enable **Ubuntu** → **Apply & Restart**

Then from WSL:

```bash
lenv doctor
docker info
lando start
```

**Level 4: Deep recovery script**

Only if `lenv doctor` still shows ✖ PowerShell after Level 2 (e.g. `powershell.exe` hangs or times out).

A normal `wsl --shutdown` stops distros but does not restart the `LxssManager` service, update the WSL kernel, or re-apply `/etc/wsl.conf`.

Copy **both** scripts from the Lenv repo to the same Windows folder (the Desktop, for example). Keep them together:

- `fix-wsl-interop.bat`: **double-click** it and accept UAC (Administrator)
- `fix-wsl-interop.ps1`: the `.bat` runs it

```
\\wsl$\Ubuntu\home\<you>\Dev\tools\lenv\scripts\windows\
```

If your distro is not named `Ubuntu`, run from **Command Prompt as Administrator**:

```cmd
cd C:\Users\<you>\Desktop
fix-wsl-interop.bat -Distro Ubuntu
```

The script: shuts down WSL and Docker → restarts `LxssManager` → `wsl --update` → writes `/etc/wsl.conf` with interop enabled → shuts down WSL again → starts Docker Desktop.

Wait ~60 seconds for Docker Desktop, then in WSL:

```bash
powershell.exe -NoProfile -Command "Write-Output ok"
lenv doctor
lenv fix                # or lando start if everything is healthy
```

**Level 5: Stale Docker networks**

Only after `lenv doctor` passes and errors mention `network not found` or a disconnected proxy.

```bash
docker rm -f landoproxyhyperion5000gandalfedition_proxy_1
docker network prune -f
lando start
```

If a WSL crash left many orphan containers:

```bash
docker rm -f $(docker ps -aq) 2>/dev/null || true   # removes ALL containers
docker network prune -f
find . -maxdepth 1 -name '*.exe' -delete
lando update
lando start
```

> To keep containers from other projects, remove only the specific ones instead of `docker ps -aq`.

**Level 6: Debug**

```bash
lando setup -vvv
```

See [Lando logs docs](https://docs.lando.dev/help/logs.html).

#### Keep Lando in sync after Docker Desktop updates

After every Docker Desktop update, run `lando update` before `lando start`. A version mismatch can trigger build-engine reinstall failures even when interop is healthy.

#### References

- [Lando on WSL: the official install guide](https://docs.lando.dev/install/wsl.html)
- [Lando build engine on WSL (lando/core#308)](https://github.com/lando/core/issues/308)
- [Could not automatically start Docker on WSL2 (lando/lando#3604)](https://github.com/lando/lando/issues/3604)
- [UtilAcceptVsock / WSL interop failures (lando/core#315)](https://github.com/lando/core/issues/315)

### Random `.exe` files in the project directory

Symptom: after a failed `lando start`, random `.exe` files (~500 MB each) appear in the project root:

```
hDR32oQ_MSGxN4nlYtsHe.exe
K58YAZfWBRjnr_zB_06NR.exe
```

**What they are:** partial downloads of Lando's Windows build engine, left by a failed `setup-build-engine` step. Broken WSL interop is the usual cause (see [Recovery ladder](#recovery-ladder) above). Each failed attempt can leave another copy. They are harmless and not malware. Do not commit them to git (add `*.exe` to your own `.gitignore` if needed).

**`lenv doctor`:** lists them as a **warning** (⚠), not an error. Its exit code stays 0 when Docker, Lando and PowerShell are healthy.

**Clean up:** `find . -maxdepth 1 -name '*.exe' -delete` or run `lenv fix`.

### `lando start` hangs after starting the proxy

Symptom: output stops at `✔ Container landoproxyhyperion5000gandalfedition_proxy_1 Started` for a long time.

Common on the first start after reboot or a Docker Desktop update while integration is still initializing. **Wait 1 to 2 minutes.**

If it does not recover:

1. `Ctrl+C`
2. `lando update`
3. `lando start`

If interop may be broken, run `lenv doctor` and follow the [Recovery ladder](#recovery-ladder).

### Proxy fails to start on `lando start`

Symptom: `Lando was not able to start the proxy`, `network not found`, or `container is not connected to network`.

Stale Lando proxy container referencing a deleted network. After `lenv doctor` passes, run **Level 5: Stale Docker networks** in the [Recovery ladder](#recovery-ladder).

### WSL2 resource limits (`.wslconfig` on Windows)

Optional **one-time setup** on Windows. It is not part of the recovery ladder above, and **not** a fix for broken interop.

By default, WSL2 can grow to use most of your RAM. With Docker Desktop and several Lando containers, that can make Windows sluggish or contribute to failed starts. Setting limits in `.wslconfig` defines **maximums** for the WSL2 VM so Windows and Docker Desktop keep headroom.

**Do not confuse it with `/etc/wsl.conf`** inside Ubuntu. That file holds the interop and distro settings (see the Level 4 recovery script). **`.wslconfig` lives on Windows** and applies to the WSL2 virtual machine globally.

**File:** `C:\Users\<you>\.wslconfig` (create it if missing)

#### Ceilings, not fixed reservations

| Setting | What it means |
|---|---|
| `memory` | **Maximum** RAM the WSL2 VM may grow to. WSL allocates on demand and can give idle memory back to Windows; it does not reserve the full amount at startup. |
| `processors` | **Maximum** logical CPUs available to WSL2. Cores are used when workloads need them, not pegged at 100% constantly. |
| `swap` | Maximum swap space **inside** the WSL2 VM if RAM fills up. |

Under load (`lando rebuild`, database imports, Composer), WSL can approach these limits and compete with Windows and Docker Desktop. The limits keep WSL from taking the whole machine, but they do not guarantee that Windows has enough. Pick values that fit your **host RAM**.

#### Suggested values by host RAM

Check host RAM in Windows: Task Manager → **Performance** → **Memory**, or Settings → System → About.

| Host RAM (Windows) | Suggested `.wslconfig` | Notes |
|---|---|---|
| **8 GB** | `memory=4GB`, `processors=2`, `swap=4GB` | Tight machine: Windows and Docker Desktop come first. |
| **12 GB** | `memory=6GB`, `processors=3`, `swap=4GB` | Balanced middle ground. |
| **16 GB+** | `memory=8GB`, `processors=4`, `swap=4GB` | Comfortable for Lando with several containers. |
| **32 GB+** | `memory=8GB` to `12GB`, `processors=4` to `6`, `swap=4GB` | Raise `memory` only if `lando rebuild` hits OOM and Windows still has spare RAM. |

**Rule of thumb:** host RAM ≈ Windows (about 4 GB) + Docker Desktop (2 to 4 GB) + WSL (the `memory` ceiling). If the total exceeds what you have, lower `memory` or `processors`.

Copy-paste templates in the Lenv repo:

- `scripts/windows/wslconfig.example`: hosts with 16 GB or more (8 / 4 / 4)
- `scripts/windows/wslconfig.example-small`: hosts with 8 to 12 GB (4 / 2 / 4)

Example for a **16 GB+** machine:

```ini
[wsl2]
memory=8GB
processors=4
swap=4GB
```

Example for a machine with **8 to 12 GB**:

```ini
[wsl2]
memory=4GB
processors=2
swap=4GB
```

#### Apply

1. Save the file on Windows (Notepad is fine).
2. From **PowerShell or CMD on Windows**:
   ```powershell
   wsl --shutdown
   ```
3. Reopen WSL. Verify **ceilings** from Ubuntu (`free -h` shows current use, not necessarily the max):
   ```bash
   free -h
   nproc
   ```

**When to change:** lower `memory` if Docker Desktop or Windows itself runs out of RAM. Raise it only if containers are OOM-killed during `lando rebuild` and the host still has spare RAM. Lower `processors` if builds make Windows unusable; raise it if compiles are CPU-bound and the host has cores to spare.
