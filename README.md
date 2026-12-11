# SANTAP+ GitHub Pages

Static, public-facing SANTAP+ website for GitHub Pages. The catalog uses example data; account registration, login, reservations, and the PHP/MySQL application are not included in this deployment.

Project source code and scripts are available at <https://github.com/alfiannnn21/githubwoke>.

## PHP/MySQL projects

- [`SANTAPPLUS/`](SANTAPPLUS/): the latest PHP project from `SANTAPPLUS12.zip`.
- [`SANTAPPLUS-60/`](SANTAPPLUS-60/): the separate project from folder `60`.

The SQL dump and local editor settings from folder `60` are not included. The SQL dump contains account email data.

The GitHub Actions workflow deploys `docs/` to GitHub Pages whenever changes are pushed to `main`. To publish the site, set **Settings → Pages → Build and deployment → Source** to **GitHub Actions**. The published website is <https://alfiannnn21.github.io/githubwoke/>.

GitHub Pages deploys only the static website in `docs/`; it does not run either PHP application.
