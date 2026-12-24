# Sprint 1: Foundation

| Part | Done when | Proof |
|---|---|---|
| 1a Repository and deploys | A change reaches the test server by itself and can be undone | `deploy/prove.sh` in every check run. The real server still needs its address and key |
| 1b Design system | Header, footer and property card match the current site | `/admin/design-guide` |
| 1c Modules, events, switches | A module can be added, switched off and removed without touching another | `web/prove-module.sh` |
| 1d Integrations, health, backups | Keys change without a developer, and a backup restores | `IntegrationsTest`, `BackupsTest`, `deploy/prove.sh` |
