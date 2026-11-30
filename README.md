# UXor demo app

A small Symfony application built from [UXor](https://github.com/xormania/uxor)'s components and page layouts: a
dashboard, sign-in pages, settings pages and a revenue assistant. It is a port of the example application that UXor
0.3.5 carried, and it installs UXor the way any application does: with Composer and `ux:install` from the tagged kit,
and with no path into a UXor checkout. UXor's recipe gallery is at <https://xormania.github.io/uxor/>.

| Page | Address |
|---|---|
| Dashboard | `/` |
| Sign in, sign up, forgot password | `/login`, `/signup`, `/forgot-password` |
| Settings: profile, notifications, billing | `/settings/profile`, `/settings/notifications`, `/settings/billing` |
| Not found (answers 404) | `/not-found` |
| Blank page | `/blank` |
| Revenue assistant | `/revenue-assistant` |

The revenue assistant takes a request such as "Show weekly revenue", "Show yearly revenue" or "Show all-time revenue",
and opens the dashboard on that period. With JavaScript it answers as a stream of events; without, it redirects.
Signing out is a POST to `/logout`, from the navbar's button. The navbar's *Showcase* menu links to UXor's public
site.

## Run it

You need git, Docker Engine with Compose v2 and a browser: no PHP, Composer or Node.js on the machine. The first start
needs the network, for the images, the Composer packages and the importmap packages.

```sh
git clone https://github.com/xormania/uxor-demo-app.git
cd uxor-demo-app
docker compose up --build --wait
```

`--build` is there because every clone on a machine shares the image's name. Without it, Compose would reuse an
image that another clone or an older version of this one built, which can serve an unstyled page.

With one clone on the machine, nothing more is needed. A second clone shares the first one's names. Compose names the
project after the directory, so a second directory also called `uxor-demo-app` takes over the first one's container,
and `--build` gives the image's name to the second clone's build. To keep the first clone as it is, start the second
under names of its own, and use them on every `docker compose` command in that clone:

```sh
COMPOSE_PROJECT_NAME=uxor-demo-app-2 IMAGES_PREFIX=uxor-demo-app-2- docker compose up --build --wait
```

In a fresh clone, the container then installs the locked Composer dependencies (`composer install`). Composer's scripts
clear the cache, install the bundles' assets and download the importmap packages. `--wait` returns once the server
answers its health check.

Open <https://localhost>. The browser warns about the certificate, and accepting it is expected here. Caddy, in the
container, issued it from a local authority of its own, "Caddy Local Authority", which it keeps in its data volume and
which nothing on your machine trusts. `curl` refuses the certificate for the same reason unless given `-k`. The app
runs in development and answers on this machine's loopback only. `docker compose down` stops it.

`docker compose down` keeps the named volumes, among them Caddy's data, which holds its local authority.
`docker compose down -v` removes those volumes too, and the next start makes a new authority, whose certificate you
accept again.

On a Linux host the container runs as root and writes untracked files into the clone: `vendor/`, `assets/vendor/` and
the files the package's install adds.
- Git checkouts and pulls still work.
- Deleting the clone, `git clean -fdx`, and editing those files fail for your own user until you take the files back.
  A `git clean` that fails halfway leaves a partial `vendor/`. The next start then skips `composer install`, the
  stylesheet build fails, and the container never becomes healthy.

This is the command from the upstream template (Symfony Docker). Run it with the same `COMPOSE_PROJECT_NAME` and
`IMAGES_PREFIX` as the start, if you set them:

```sh
docker compose run --rm php chown -R $(id -u):$(id -g) .
```

If 80 or 443 is taken on your machine, choose other ports: set all three, `HTTP_PORT`, `HTTPS_PORT` and `HTTP3_PORT`.
Compose publishes 443 for HTTPS and HTTP/3 unless told otherwise. For HTTPS on 8443:

```sh
HTTP_PORT=8080 HTTPS_PORT=8443 HTTP3_PORT=8443 docker compose up --build --wait
```

- Open <https://localhost:8443> (`https://localhost:<HTTPS_PORT>`), and add that port to every address below.
- The HTTP port then redirects to `https://localhost/`, without a port, which is 443 and so whatever else answers
  there.

For plain HTTP, with no redirect, choose free ports, such as 8080 and 8443 here. That also suits a browser in a
container that reaches this machine through its loopback:

```sh
SERVER_NAME=:80 HTTP_PORT=8080 HTTPS_PORT=8443 HTTP3_PORT=8443 DEFAULT_URI=http://localhost:8080 docker compose up --build --wait
```

and open <http://localhost:8080>.

Every page is open without signing in; the dashboard at `/` too. To sign in, open `/login` at the address you started:
- <https://localhost/login> on the default ports, 80 and 443;
- `https://localhost:<HTTPS_PORT>/login` with HTTPS on another port, such as <https://localhost:8443/login>;
- `http://localhost:<HTTP_PORT>/login` for plain HTTP, such as <http://localhost:8080/login>.

Use the demo account, which the sign-in page shows: `demo@example.com`, password `demo`. The dashboard follows.
Signing in adds a *Sign out* button to the navbar of the dashboard and the revenue assistant. It sits beside the avatar
and the name "xormania", which those two pages show either way. The settings pages' navbar has none of the three, as in
UXor 0.3.5's demo, so sign out from the dashboard. *Sign out* brings you back to the sign-in page.

Each time the container starts the server, it first builds the stylesheet (`tailwind:build`), so the first page is
styled. Other commands run in the container skip that build.
- On the first start in a fresh volume, the build downloads the pinned Tailwind binary, v4.3.5, from its GitHub
  release into `var/tailwind/`. That start needs the network. Later starts in the same volume reuse the binary.
- The build checks the binary against the release's `sha256sums.txt`. If that file, or the binary's line in it, cannot
  be fetched, TailwindBundle skips the check without a word. It held for v4.3.5.
- If the build fails, or takes more than 300 seconds, the start stops with "The stylesheet build failed".
- Compose's `restart: unless-stopped` then starts the container again, until the build succeeds or you stop it with
  `docker compose down`.

Nothing rebuilds the stylesheet after that start. The server runs with FrankenPHP's `--watch`, which restarts its PHP
workers when files change, but no Tailwind watcher runs. To rebuild the stylesheet while you edit templates:

```sh
docker compose exec php php bin/console tailwind:build --watch
```

Xdebug is off. Set `XDEBUG_MODE=debug` (or `develop`) on `docker compose up` to use it. The profiler toolbar is off;
`PROFILER_COLLECT=1` in `.env.dev.local` collects profiles.

The app is a development app with a published demo account, and its public copy is the static tour. It refuses to
boot in `prod` unless two things are set in the environment:
- `UXOR_DEMO_ALLOW_PRODUCTION=1` (`.env` sets `0`);
- an `APP_SECRET` of at least 32 characters, which is none of the committed development or test values and none of
  the usual placeholders.

`bin/check-no-dev` checks that the app boots and renders in production without its development packages. In a
temporary clone of `HEAD` it does four things:
- installs with `composer install --no-dev`;
- checks that no package of `require-dev` is installed;
- builds the stylesheet and the assets as production does;
- requests every route that takes GET and has no parameter. Each must answer 200, or 404 for the not-found page,
  with its stylesheets and scripts. A GET route with a parameter fails the check, which has no value to give it.
  A route that takes no GET, such as the sign-out, is not requested, and the output says so.

CI runs it in every run, as *Production boot check*. To run it by hand, in the runtime:

```sh
docker compose run --rm --no-deps --entrypoint php php bin/check-no-dev
```

### Icons

Every icon the pages render is a committed SVG under `assets/icons/`. Iconify is not asked at run time
(`ux_icons.iconify.on_demand: false`), and a missing icon is an error (`ignore_not_found: false`). So an icon that you
add to a template answers 500 until it is imported. Import it in the runtime, which needs the network, then commit the
SVG:

```sh
docker compose exec php php bin/console ux:icons:import flowbite:<name>
```

Icons get no default size (`config/packages/ux_icons.yaml`), as in UXor's own test host. Some recipes size theirs
through their container; `Avatar:Fallback` is one.

## UXor in this app

UXor is installed the way its guides at tag 0.3.5 describe:
- the Composer development package `xormania/uxor` 0.3.5, in `require-dev`;
- 42 recipes, each by `php bin/console ux:install <recipe> --kit=https://github.com/xormania/uxor:0.3.5`.

`uxor-install.json` is the install record. It holds:
- the kit's address, tag and commit (`fee660e9f9ef67b88a30fb850c8f6fd344d9b6b0`);
- the package and its version;
- every recipe, in install order;
- every file the package writes, committed or ignored, and the edits made to them;
- every local change made since the install. There are none yet.

`bin/check-install` proves that the app holds UXor as the record says: a fresh clone of `HEAD`, installed with Composer,
leaves every committed file unchanged, and the committed recipe files equal a fresh `ux:install` of the recorded
recipes at the recorded revision. It runs in the app's runtime container and needs the network (GitHub for the kit,
Packagist for the packages):

```sh
docker compose run --rm --no-deps --entrypoint php php bin/check-install
```

It also runs the package's own tools in the clone, each of which must write nothing that is not ignored:
- `uxor setup`, as a preview, must change no committed file;
- `uxor environment`'s report must show each capability the record lists. The exception is a capability the record's
  `unverified` names with its reason, which becomes a note; today that is `browser`, because the package's ownership
  receipt does not record `.uxor/browser.mjs`. No probe is run, so nothing is executed to prove that a capability
  works.
- Mago runs natively, through the steps of CI's Mago check: the formatter's check, the lint and the analysis.

It exits 0 when every phase passes, 1 when one fails, and 2 when a phase could not run, which is neither a pass nor a
failure.

The files copied from UXor carry the attribution in `NOTICE`.

### Resolved versions

From `composer.lock`, `importmap.php`, `config/packages/symfonycasts_tailwind.yaml` and the `Dockerfile`:

| What | Version |
|---|---|
| PHP | The lock resolves for PHP 8.4 (`config.platform.php` 8.4.1). The runtime runs PHP 8.5: `dunglas/frankenphp:1-php8.5`, pinned by digest. |
| Symfony | The 8.1 line: `symfony/framework-bundle` 8.1.12, and the other components between 8.1.0 and 8.1.13 |
| Symfony UX | StimulusBundle, Twig components, Turbo and Chart.js 3.8.0; UX Icons 3.8.1; the UX Toolkit 3.8.0 (development) |
| Twig | `twig/twig` 3.31.1, `twig/html-extra` 3.31.1, `twig/extra-bundle` and `twig/intl-extra` 3.31.0 |
| Tailwind | TailwindBundle 1.0.0, with the Tailwind binary v4.3.5 |
| `tales-from-a-dev/twig-tailwind-extra` | 1.5.0 |
| UXor | `xormania/uxor` 0.3.5 (development) |
| Symfony AI Mate | 1.0.0-BETA1 (development). The package needs it, so `minimum-stability` is `beta` with `prefer-stable`. |
| Importmap packages | the Flowbite stylesheet 4.0.2; `chart.js` 4.5.1, with its color library 0.3.4; Hotwired Stimulus 3.2.2 and Turbo 8.0.23 (`importmap.php` names each package) |

Every locked package, with no installed dependencies needed:

```sh
docker compose run --rm --no-deps --entrypoint composer php show --locked
```

## The static tour

The static tour is a read-only copy of the app's pages on GitHub Pages, at <https://xormania.github.io/uxor-demo-app/>.
That address answers only once GitHub Pages is enabled for this repository, with GitHub Actions as its source.

**How it is built.** The `Pages` workflow (`.github/workflows/pages.yml`) builds the tour on every push to `master`,
and when started by hand. A run started by hand from another branch builds and checks the tour but does not deploy it.
The build runs in the app's own runtime image, in the development environment with debug off (`APP_DEBUG=0`):

1. It compiles the stylesheet and the assets.
2. It exports the pages under the base path `/uxor-demo-app`.
3. It checks that every page, link and asset of the export resolves.
4. It deploys, then checks that each of the nine deployed pages answers 200 with the tour's notice, and that each
   stylesheet the index names answers 200 as CSS. Pages can take a moment to serve a new deployment, so the check is
   tried again for about two minutes.

To build the same tour locally, into `../tour/site`, outside the app:

```sh
mkdir -p ../tour
docker compose run --build --rm --no-deps -e APP_DEBUG=0 -v "$PWD/../tour:/tour" --entrypoint sh php -euc '
    composer install --no-interaction --no-progress
    php bin/console tailwind:build --minify
    php bin/console asset-map:compile
    php bin/console app:export-static /tour/site --base-path=/uxor-demo-app
    php bin/check-export --base-path=/uxor-demo-app /tour/site
'
```

`--build` is there for the same reason as in the start command.

The export refuses a directory inside the app, and one that is not empty, so no earlier export is mixed in. The
compile leaves `public/assets/`, which the running app then serves in place of the sources. Delete that folder to see
changes to the JavaScript or CSS again.

**How the tour differs from the running app:**
- No form submits: not sign-in, sign-up, forgot password, profile or notifications. Each form is still on its page,
  but the export makes it send nothing and takes out its CSRF field. There is no sign-in, no session and no CSRF check,
  so no page has a *Sign out* button.
- A query string changes nothing, because each address is one saved file.
- Every page carries one line, "A static copy of the demo application: its forms do not submit", with a link back to
  UXor's gallery. It sits at the top of the column beside the sidebar on the dashboard and the settings pages, and at
  the top of the page elsewhere.
- Nine pages are exported: the dashboard, sign-in, sign-up, forgot password, the three settings pages, the blank page
  and the not-found page. The revenue assistant answers on the server and is left out, and so is sign-out.
- The not-found page is exported at `/uxor-demo-app/not-found/`. Any other missing address gets GitHub Pages' own
  404.
- The stylesheet, scripts and icons are the same compiled files the running app serves, under the base path.
- The navbar's *Showcase* menu is left out of the tour, as it is in UXor's own static copy. The navbar renders it only
  when the request is not an export (`_navbar_nav.html.twig`), and the export marks its requests so
  (`ExportStaticCommand.php`).

## Update UXor

UXor's guides at 0.3.5 give the procedure: the package's README, *Update an existing installation*, and `FOR-AGENTS.md`,
*Updating*. Here it takes these steps, each run in the runtime container:

1. Choose the new tag, and keep it explicit: without one, `ux:install` takes the kit's default branch.
2. Update the package. The constraint `^0.3.5` stays below 0.4.0, so for a later minor version require it instead:

   ```sh
   docker compose run --rm --no-deps --entrypoint composer php update xormania/uxor
   docker compose run --rm --no-deps --entrypoint composer php require --dev "xormania/uxor:^<version>"
   ```

3. Reinstall every recipe that `uxor-install.json` lists, in its order, at the new tag, with `--force`:

   ```sh
   docker compose run --rm --no-deps --entrypoint php php bin/console ux:install <recipe> --kit=https://github.com/xormania/uxor:<version> --force
   ```

4. Review `git diff`. Reconcile any local change the record lists, and add the changes you keep to it.
5. If the templates now use other icons, lock them again with `php bin/console ux:icons:lock`. For that one command,
   turn on Iconify's `on_demand` (`config/packages/ux_icons.yaml`).
6. In `uxor-install.json`, update the kit's tag and commit and the package's version. Then run `bin/check-install`.
7. Run the tests and the page screenshots, as *Tests* below describes. A screenshot that no longer matches is a finding
   about the update; never regenerate a baseline to make it pass.
8. Update the versions in this README.

## Tests

The PHP tests need the built stylesheet: without it, every page answers 500 under PHPUnit. The stylesheet lives in
`var/`, which is each container's own volume, so a file that one `docker compose run` writes there is gone in the
next. Run the tests in the started app, which built the stylesheet as it started:

```sh
docker compose up --build --wait
docker compose exec php bin/phpunit
```

Without a terminal, as in CI, add `-T`: `docker compose exec -T php bin/phpunit`.

The browser tests run in the pinned Playwright image, against the running app.
- Besides Docker, they need Node.js on this machine, for the test runner: install it with `npm ci`, once.
- `bin/browser-tests` starts the image's browser server on the loopback, runs `npx playwright test` with the arguments
  you give, and stops the server afterwards.

```sh
npm ci
SERVER_NAME=:80 HTTP_PORT=8080 HTTPS_PORT=8443 HTTP3_PORT=8443 DEFAULT_URI=http://localhost:8080 docker compose up --build --wait
APP_URL=http://localhost:8080 bin/browser-tests                # every browser test
APP_URL=http://localhost:8080 bin/browser-tests --grep blank   # one page's tests
```

`APP_URL` is required, and it must name its port (`http://localhost:8080`, not `http://localhost`), because an
address without one can reach another server on 80 or 443. The port must also be one that this checkout's Compose
project publishes for its running app.
- If you started the app under another project name (`COMPOSE_PROJECT_NAME` or `docker compose -p`), set the same
  `COMPOSE_PROJECT_NAME` for `bin/browser-tests`.
- For an app run without Compose, set `APP_OUTSIDE_COMPOSE=1`.

In every other case the runner starts nothing and says why.

The page screenshots are compared with the 18 reference baselines in `tests/e2e/screenshots/`, at Playwright's default
tolerance. Those are UXor 0.3.5's own screenshots, unchanged; their SHA-256 digests are in `SHA256SUMS`. A comparison
never writes a screenshot. Screenshots are taken with reduced motion. That is also when the navbar's avatar shows the
still mascot (`mascot-still.png`) instead of the moving one, as it does for any visitor who asks for less motion.

CI (`.github/workflows/ci.yml`) runs on every push and pull request, and when started by hand, in four jobs:
- *Install check*: `bin/check-install`, after its own self-test, with the package's Mago checks;
- *Production boot check*: `bin/check-no-dev`, after its own self-test;
- *PHPUnit*, in the started app;
- *Browser tests (Chromium)*: `bin/browser-tests`, after its own self-test, against the app on plain HTTP at 8080, with
  no retries.

Every job, and every step that waits, has a time limit.

## License

MIT, in `LICENSE`. The files copied from UXor carry their attribution in `NOTICE`.
