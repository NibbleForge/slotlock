# SLK-21 fresh-clone verification

**Date** · 2026-12-29, Asia/Manila

**Scope** · Fresh Git clone and fresh Compose project on an existing machine. Installation on a completely clean machine remains unverified.

## Tested source and environment

- Source revision `5d19271ed4574d72fa6f3ac4171e806863b4e59d0b51d3c7ff3f717818af563d` on `brian/SLK-21/docs-clean-machine-promote`, with the uncommitted changes to `ONBOARDING.md`, `README.md`, `docs/local-setup.md`, and `docs/configuration.md` applied to the clone. The final run's patch object ID from `git hash-object` on the guide patch was `cdb5b7cf79e16e457163f2eafa31e5b9d7ee0143098753e79fc42b31d25fb52d`.
- Ubuntu 22.04, x86_64, WSL2 kernel `6.18.58.1-microsoft-standard-WSL2`. The Docker Desktop daemon was reachable at the local Unix socket. Docker client and daemon 29.10.1, Compose v5.8.1, Git 2.56.1, Bash 5.1.16, and curl 7.81.0.
- The Linux-only shell exposed system Node 12.22.9 and npm 8.5.1 to preflight. The image uses PHP 8.4 and Node 22. Host PHP and Node were outside the image build and application verification.
- Configuration used `SECRETS_SOURCE=env`, local-only exports, and a disposable application key captured in the verification shell. Public image pulls used a temporary Docker client directory without stored credentials. The only database targets were the isolated Compose MongoDB instance and its local databases. Shared Infisical configuration stayed untouched.

A later editorial revision restored the original guide structure and retained the tested fresh-clone commands. The shell command blocks and YAML fixture matched the tested patch, the configuration contract test passed, and the documented `.env` sample passed `docker compose config --quiet`. The sample check only validated interpolation. The runtime results below still refer to the patch identified above.

## Issues and resolutions

- The first fresh clone stopped at `./scripts/preflight.sh` with exit 1 and `could not inspect TCP ports`. The Linux listener and Docker metadata probes succeeded independently. WSL found `powershell.exe`, but its Windows listener query failed with `accept4 failed 110` both in the regular shell and with the WSL interop environment retained. No services had started. The updated procedure uses a Linux-only shell for Linux-side verification, and the rerun passed preflight in a new clone.
- An earlier full run completed successfully. After review tightened the project and cleanup checks, a replay using the existing Docker client settings stopped at `compose build --pull --no-cache` with a Docker credential-helper error during public image metadata lookup. The same WSL interop error appeared in the build log. The final procedure uses an empty temporary Docker client directory with the built-in local `default` context for public pulls.
- Preflight checks host port `27017` for MongoDB and omits `27018`, `8000`, and `5173`. The guide adds an explicit Linux listener check for all six published ports. A minimal script follow-up would replace `27017` with `27018`, add `8000` and `5173`, and update the existing preflight tests. A distinct error for WSL PowerShell failures would expose the cause directly.
- The previous key-generation instructions depended on an in-container write to the host `.env`. The guide instead captures Artisan's `--show` output and exports the result to the local Compose session.
- The isolation and cleanup instructions check the disposable clone, project, context, and daemon and stop when resource queries fail or a project already exists. Shell probes with stubbed Docker responses confirmed rejection of an initial lookup error, an occupied project, a changed cleanup project, and an inconclusive cleanup lookup.

## Command results

The commands follow [local setup](local-setup.md) and its [isolated fresh-clone check](local-setup.md#isolated-fresh-clone-check). In this report, `compose` is the Bash function that calls `sh scripts/compose.sh`. The table records the final replay's results and exit zero unless noted.

| Check | Command or procedure | Observed result |
| --- | --- | --- |
| Clone and isolation | `git clone --no-local`, `git apply`, `git rev-parse HEAD`, `git hash-object`, and the [project and dependency checks](local-setup.md#isolated-fresh-clone-check) | Pass. Project `slk21-kpgjlwvo` had no containers, network, or volumes before startup. The clone had no `.env`, `vendor`, `node_modules`, or `public/build`. |
| Prerequisites | `git --version`, `docker --version`, `docker compose version`, `docker info` with formatted output, and `curl --version` | Pass. The local Docker daemon was reachable. |
| Preflight and configuration | `./scripts/preflight.sh`, `compose config --quiet`, and the documented `ss` check | Pass on the rerun. Preflight emitted the expected warning about the absent `.env` file. All six published ports were free on the Linux side. |
| Images and application key | `compose build --pull --no-cache`, then `compose run --rm --no-deps -T app php artisan key:generate --show --no-interaction` with captured output | Pass. Composer installed Laravel v13.49.0, npm installed dependencies, Vite v8.4.6 built the assets, and the shell captured a nonempty key. |
| Services and application | `compose up -d --wait`, `compose ps`, `curl -fsS` to `/health`, `/sample`, and the Mailpit UI, and `compose exec -T redis redis-cli ping` | Pass. All five services were up. Health returned `{"app":"ok","mongodb":"ok","redis":"ok"}`, the sample and Mailpit pages responded, and Redis returned `PONG`. |
| Replica set | `compose exec -T mongo mongosh --quiet --eval …` using the [readiness assertion](local-setup.md#verify-the-replica-set-and-transaction-proof) | Pass. `rs0` reported exactly one member, `mongo:27017`, in `PRIMARY` with `writable: true`. |
| Migrations | `compose exec -T app php artisan migrate --no-interaction` | Pass. Artisan reported `Preparing database.`, completed `Creating migration table`, and reported `Nothing to migrate.` There are no tracked application migrations. |
| Indexes and seeds | `compose exec -T app php artisan slotlock:indexes --no-interaction`, `compose exec -T app php artisan db:seed --no-interaction` twice, and the [index and fixture snapshots](local-setup.md#verify-fixtures-and-the-reset-guard) | Pass. Index baseline `v1` installed all nine named definitions. The same IDs were present on both runs for two users, two spaces, two customers, eight bookings, and one blocked period. |
| Queue smoke | `curl -fsS http://127.0.0.1:8000/smoke` and the [Mailpit API poll](local-setup.md#run-the-smoke-test) | Pass. The route returned `{"status":"ok"}` and the worker delivered **SlotLock smoke test** to Mailpit. |
| Fixture reset | `compose exec -T app php artisan slotlock:reset-fixtures --no-interaction` with the documented before-and-after probes | Pass. The unrelated document survived, the fixture was restored, and the fixture IDs and index names remained the same. |
| Fixture guard | `compose exec -T -e MONGODB_DATABASE=slotlock_invalid app php artisan slotlock:reset-fixtures --no-interaction` | Pass with expected command exit 1 and `Fixture operations require the slotlock database.` The probe kept the Compose-local MongoDB connection. |
| Application suite | `compose exec -T -e APP_ENV=testing -e MONGODB_DATABASE=slotlock_test app php artisan test` | Pass. 63 tests and 323 assertions. |
| SLK-28 transaction proof | Same test command with `--filter=MongoTransaction` | Pass. 3 tests and 9 assertions covered commit, rollback, and UTC date storage. |
| Configuration contract | `sh tests/config-contract.test.sh` | Pass. The documented YAML accepted local values and rejected all seven missing and empty variable cases. |
| Cleanup | `compose down --volumes --remove-orphans`, the documented Docker label queries, and the temporary-directory removal check | Pass. The five project containers, its network, and its MongoDB volume were removed. Label queries confirmed no resources remained for that project. The temporary clones from all attempts were removed. Built images and Docker build cache remained on the host. |

Supplementary checks in the feature checkout passed. `sh tests/preflight.test.sh` exercised the existing preflight behavior, and `node --test tests/jira-branch-link.test.cjs` passed. Relative Markdown links and their inbound anchors resolved, and the configuration fixture's environment mapping matched the live Compose mapping.

## Acceptance assessment

| Criterion | Assessment |
| --- | --- |
| Reconcile the four guides with the repository and ticket outcomes | Met. The guides document the existing plan, distinguish pending ADR-008 and booking concurrency work, and name Kristian for the four confirmed contacts. |
| Preserve linked anchors and the configuration contract | Met. Existing inbound fragments for the setup and fixture guides resolve, and the contract test passed. |
| Run the complete documented fresh-clone procedure with local configuration and isolated resources | Met for the Linux shell under WSL. The rerun used fresh volumes and rebuilt application dependencies without build cache. The preflight, startup, database, queue, guard, and cleanup checks above passed. |
| Record actual results and scope | Met. The first preflight failure, correction, migration output, and cleanup are recorded above. |
| Review, PRs, and promotion | Pending approval. The full CI workflow targets `dev` and `main`. The PR base workflow covers `dev`, `staging`, and `main`. At repository review, visible GitHub rules required one approval and `Validate PR base branch` on all three. Review the included changes and refresh branch protection and applicable CI evidence before each promotion. |

## Remaining limitations

- A newly provisioned machine, Windows-side listener verification, macOS, native PowerShell, and alternate Docker contexts were outside the completed verification.
- The file-based `.env` and Infisical paths were outside the completed verification. The local shell-export path was exercised.
- Staging and Render deployment readiness remain pending. The booking lock, ADR-008, and booking concurrency verification remain future work.
