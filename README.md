# App Monitor

A self hosted monitor for many applications. It shows what is broken in their queues, scheduled tasks, requests and services, tells the right person and opens an issue in GitLab or GitHub.

The project is under construction. The name is a working title.

## Layout

| Path | Content |
|---|---|
| `server/` | The Laravel application with the web, worker and scheduler roles |
| `agent/` | The Rust agent that runs beside monitored applications |
| `extensions/` | One folder per monitored platform |
| `docs/plan.md` | Design, defaults and build order |
| `docs/naming.md` | How the product name stays out of the code |
| `product.json` | The product name and slug |

## Licence

The server and everything outside `extensions/` use the GNU Affero General Public License 3.0 in `LICENSE`. The extensions use the MIT licence in `extensions/LICENSE`.
