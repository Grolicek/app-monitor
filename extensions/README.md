# Extensions

Each extension lives in its own folder and connects one platform to the server.

| Folder | Platform | Sends through |
|---|---|---|
| [`laravel/`](laravel/README.md) | Laravel 12 and 13 with PHP 8.3 or newer | The local agent |
| [`node/`](node/README.md) | Node 20 or newer | HTTPS, directly to the server |

A service on any other platform needs no extension. It can offer a health report, which the agent reads, or send events and heartbeats as plain JSON. `docs/api.md` lists the endpoints.

The packages are not in a public registry. `docs/install.md` shows how to install them from this repository.

Extensions are ordinary folders of this repository, so one commit can change the server and an extension together. They use the MIT licence in `LICENSE`.
