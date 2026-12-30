# Naming

The product name is a working title. It appears in `product.json` and `README.md` only, so a new name is a small change.

## Rules

| Place | Neutral form |
|---|---|
| Server namespace | `App\` |
| Extension namespace in PHP | `Monitor\Laravel\` |
| Interfaces shared by modules | `Monitor\Contracts\` |
| Env keys and config file | `MONITOR_` and `config/monitor.php` |
| HTTP headers | `X-Monitor-` |
| Database tables | named after their content, with no product prefix |
| Local images | `localhost/monitor-server` with the tags `current`, `previous` and `candidate` |
| Published images | the lower case path of the repository with `-server` and `-agent`, written as `ghcr.io/OWNER/REPOSITORY` in the docs |
| Container roles | `web`, `worker`, `scheduler`, `probe` |
| Name in the interface, mails and issues | read from `product.json` |

Published package names are the one place that needs the slug. They are derived from `product.json` as `<slug>-laravel`, `<slug>-node` and `<slug>-rust`. No package goes to a registry of packages before the final name is chosen, because a published name cannot be taken back from the people who installed it. The container images follow the repository. After a rename, each host needs the new address in `updater.env`.

`scripts/check-name.sh` fails when the name or slug appears in any other tracked file.

## Changing the name

1. Run `scripts/check-name.sh` and make sure it passes.
2. Set the new name and slug in `product.json`.
3. Change the title of `README.md`.
4. Rename the repository on GitHub, which redirects the previous address.

## Changing a neutral namespace

The `Monitor\` prefix does not depend on the product name. Before the first release it can be changed with one search and replace. After a release it is a breaking change for every application that uses the extension.
