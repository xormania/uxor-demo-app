# UXor demo app

A Symfony application that shows [UXor](https://github.com/xormania/uxor)'s components and page layouts working
together. UXor is installed here the way any application installs it.

## Run it

With Docker, from a fresh clone:

```sh
docker compose up --wait
```

Then open https://localhost and accept the certificate of Caddy's local authority. The app answers on this machine's
loopback only. `docker compose down` stops it.

To use other ports, set all three: `HTTP_PORT`, `HTTPS_PORT` and `HTTP3_PORT` (Compose publishes 443 for HTTPS
and HTTP/3 unless told otherwise). For plain HTTP, for a browser in a container that reaches this machine through
its loopback:

```sh
SERVER_NAME=:80 HTTP_PORT=8080 HTTPS_PORT=8443 HTTP3_PORT=8443 DEFAULT_URI=http://localhost:8080 docker compose up --wait
```

and open http://localhost:8080.

## UXor in this app

UXor is installed the way its guides at tag 0.3.5 describe, with no path into a UXor checkout: the Composer
development package `xormania/uxor` 0.3.5 in `require-dev`, and 42 recipes, each by
`php bin/console ux:install <recipe> --kit=https://github.com/xormania/uxor:0.3.5`. `uxor-install.json` records the
kit's commit (`fee660e9f9ef67b88a30fb850c8f6fd344d9b6b0`), every recipe in install order and every file the package
writes, and `bin/check-install` proves the committed recipe files equal a fresh install. Every file an install
generates is generated in the app's runtime container:

```sh
docker compose run --rm --no-deps --entrypoint php php bin/check-install
```

Resolved versions: Symfony 8.1.12, Symfony UX 3.8.0 (Twig components, Turbo, Chart.js, StimulusBundle, Toolkit) and
UX Icons 3.8.1, Twig 3.31.1, TailwindBundle 1.0.0 with Tailwind v4.3.5, `twig-tailwind-extra` 1.5.0, Symfony AI
Mate 1.0.0-BETA1, the Flowbite stylesheet 4.0.2 and chart.js 4.5.1. The runtime runs PHP 8.5; the lock resolves for
PHP 8.4 (`config.platform.php` 8.4.1). The profiler toolbar is off; `PROFILER_COLLECT=1` in `.env.dev.local` collects
profiles.
