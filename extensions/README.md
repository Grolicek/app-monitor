# Extensions

Each extension lives in its own folder and connects one platform to the server.

| Folder | Platform | State |
|---|---|---|
| `laravel/` | Laravel applications | Planned first |
| `node/` | Node services | Planned |
| `rust/` | Rust services | Planned |

Extensions are ordinary folders of this repository, so one commit can change the server and an extension together. A platform whose registry expects one repository per package receives a read only copy made by CI. An extension maintained by other people can be linked as a Git submodule.
