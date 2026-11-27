# Knowledge: Two folders with the same Compose project name replace each other's containers

- Date/time: 2026-11-27 18:53 Africa/Johannesburg
- Author: Charl (recorded with Claude Code)
- Validation status: Observed

## Context
Taskora's `docker-compose.yml` was copied from the posbiz project and kept `name: posbiz`. Both repositories sit under `~/apps`, and both define `app` and `web` services.

## Finding
Docker Compose identifies containers by project name and service name, not by folder. The running containers `posbiz-web-1` (port 8083) and `posbiz-app-1` had the label `com.docker.compose.project.working_dir` pointing to the Taskora folder. Running `docker compose up` in either folder recreates `posbiz-app-1` and `posbiz-web-1` from that folder's files, which removes the other project's containers.

## Resolution or guidance
- Taskora's Compose project is now named `taskora` (commit c83bd3e).
- To move the running stack to the new name, remove the old containers once from the Taskora folder: `docker compose -p posbiz down` (without `-v`), then `docker compose up -d`. Then start posbiz again from its own folder.
- When copying `docker-compose.yml` from another project, change `name:` first.

## Applicability and limitations
This applies to any two Compose files with the same `name:` (or the same folder name, when `name:` is not set). External networks such as `posbizcore_default` are shared on purpose and are not affected.

## References
- `docker-compose.yml` line 1
- `docs/developer-setup.md` section 5
- `docker inspect posbiz-web-1 --format '{{index .Config.Labels "com.docker.compose.project.working_dir"}}'`
