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
