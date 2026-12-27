# Poseidon Apache / Z-Push staging image

Stand-alone Debian 13 (Trixie) test image for linux/amd64. It uses distro Apache, mod_php 8.4 and OpenSSL 3.5, and Z-Push 2.8.0's bundled php-imap2 with no native ext-imap. The vhost is only for testing the ActiveSync endpoint; it is not a copy of Poseidon's production Compose, other sites, credentials, certificates or volumes.

From the checkout root:

```sh
docker build --platform linux/amd64 -f staging/Dockerfile -t poseidon-apache-zpush:2.8.0-php8.4-test .
docker build -f staging/Dockerfile.dovecot -t poseidon-dovecot-fixture:local .
PATH="/opt/homebrew/bin:$PATH" staging/smoke.sh
```

Use an OpenSSL client supporting X25519MLKEM768. The smoke test publishes HTTPS on a random loopback port, supplies a one-day local certificate, and uses a disposable Dovecot mailbox on a separate Docker network. No live configuration or credentials are read. The containers, network and test certificate are removed afterward. The test image has the same Apache mod_php arrangement as the staging recipe; HTTP/2 is not enabled.

Before considering a production cutover, compare the actual Compose/Dockerfile and mounted configuration, run on a separate listener with nonproduction state and a test account, and verify real phone sync, long Ping, attachment transfer, outbound SMTP, and any configured DAV backends. Do not share the live state volume between versions.

## Poseidon production-compatible image

The production recipe uses the checked-out source instead of cloning a moving branch.
Build from a clean, committed checkout (or a `git archive` of the selected commit):

```sh
docker build --platform linux/amd64 --build-arg VCS_REF="$(git rev-parse HEAD)" \
  -f staging/Dockerfile.production -t apache-php:2.8-php8.4 .
```

The existing `/etc/config`, `/var/www`, `/var/log` and `/var/lib/z-push` mounts remain compatible. Remove the legacy host bind mounts for `/usr/local/z-push-dev/src/backend` and its individual IMAP configuration file; the entrypoint copies the existing Z-Push configuration into `/etc/z-push`. Those old bind mounts would otherwise mask the code baked into the image. Test with a separate container and state directory before switching; preserve both current and pre-upgrade sync state before reverting. Never run two writers against the same state directory.

The Debian 13 candidate preserves Z-Push 2.8 code and the existing tests. Rebuild with --pull --no-cache to refresh distro security packages. Do not switch production before validating the Compose configuration, migration of the separate legacy backend mount, and isolated state.
