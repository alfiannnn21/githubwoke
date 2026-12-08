# SANTAP+ GitHub Pages

Static, public-facing SANTAP+ website for GitHub Pages. The catalog uses example data; account registration, login, reservations, and the PHP/MySQL application are not included in this deployment.

Project source code and scripts are available at <https://github.com/alfiannnn21/githubwoke>.
The PHP/MySQL backend source is in [`SANTAPPLUS/`](SANTAPPLUS/).

The GitHub Actions workflow deploys `docs/` to GitHub Pages whenever changes are pushed to `main`. To publish the site, set **Settings → Pages → Build and deployment → Source** to **GitHub Actions**. The published website is <https://alfiannnn21.github.io/githubwoke/>.

The ignore rules intentionally keep the PHP application and database dump out of this public repository.
