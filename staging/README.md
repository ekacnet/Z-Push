# Poseidon Apache / Z-Push staging image

Stand-alone Ubuntu 26.04 test image for linux/amd64. It uses distro Apache, mod_php 8.5 and OpenSSL, and Z-Push 2.8.0's bundled php-imap2 with no native ext-imap. The vhost is only for testing the ActiveSync endpoint; it is not a copy of Poseidon's production Compose, other sites, credentials, certificates or volumes.

From the checkout root:

```sh
docker build --platform linux/amd64 -f staging/Dockerfile -t poseidon-apache-zpush:2.8.0-php8.5-test .
docker build -f staging/Dockerfile.dovecot -t poseidon-dovecot-fixture:local .
PATH="/opt/homebrew/bin:$PATH" staging/smoke.sh
```

Use an OpenSSL client supporting X25519MLKEM768. The smoke test publishes HTTPS on a random loopback port, supplies a one-day local certificate, and uses a disposable Dovecot mailbox on a separate Docker network. No live configuration or credentials are read. The containers, network and test certificate are removed afterward. The test image has the same Apache mod_php arrangement as the staging recipe; HTTP/2 is not enabled.

Before considering a production cutover, compare the actual Compose/Dockerfile and mounted configuration, run on a separate listener with nonproduction state and a test account, and verify real phone sync, long Ping, attachment transfer, outbound SMTP, and any configured DAV backends. Do not share the live state volume between versions.
