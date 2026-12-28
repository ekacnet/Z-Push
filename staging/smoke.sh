#!/usr/bin/env bash
set -euo pipefail
cd "$(dirname "$0")/.."
image=${1:-poseidon-apache-zpush:2.8.0-php8.5-test}
id="zpush-smoke-$$"
tmp=$(mktemp -d /tmp/zpush-smoke.XXXXXXXX)
cleanup() {
    docker rm -f "$id-web" "$id-imap" >/dev/null 2>&1 || true
    docker network rm "$id" >/dev/null 2>&1 || true
    rm -rf "$tmp"
}
trap cleanup EXIT
openssl req -x509 -nodes -newkey rsa:2048 -days 1 -subj /CN=localhost -addext 'subjectAltName=DNS:localhost' -addext 'basicConstraints=critical,CA:FALSE' \
    -keyout "$tmp/key.pem" -out "$tmp/cert.pem" >/dev/null 2>&1
sed -e "s/'IMAP_SERVER', 'localhost'/'IMAP_SERVER', 'fixture-imap'/" -e "s/'IMAP_FOLDER_CONFIGURED', false/'IMAP_FOLDER_CONFIGURED', true/" src/backend/imap/config.php > "$tmp/imap.php"
echo "define('IMAP_INLINE_MATCHING_IMAGES', ['fixture' => ['androidtest']]);" >> "$tmp/imap.php"
docker network create "$id" >/dev/null
docker run -d --name "$id-imap" --network "$id" --network-alias fixture-imap poseidon-dovecot-fixture:local >/dev/null
docker run -d --platform linux/amd64 --name "$id-web" --network "$id" --publish 127.0.0.1::443 \
    --mount "type=bind,source=$tmp,target=/run/zpush-tls,readonly" \
    --mount "type=bind,source=$tmp/imap.php,target=/opt/z-push/backend/imap/config.php,readonly" "$image" >/dev/null
port=$(docker port "$id-web" 443/tcp | cut -d: -f2)
url="https://localhost:$port/Microsoft-Server-ActiveSync"
status=
for i in {1..20}; do
    status=$(curl -s --cacert "$tmp/cert.pem" -o /dev/null -w '%{http_code}' -X OPTIONS "$url" || true)
    [[ "$status" == 401 ]] && break
    sleep 1
done
if [[ "$status" != 401 ]]; then
    docker logs --tail 30 "$id-web"
    docker exec "$id-web" sh -c 'tail -n 25 /var/log/apache2/error.log /var/log/z-push/z-push-error.log' || true
    echo "Expected unauthenticated HTTP 401, got $status" >&2; exit 1
fi
status=$(curl -sS --cacert "$tmp/cert.pem" -D "$tmp/headers" -o /dev/null -w '%{http_code}' -X OPTIONS -u fixture:fixture-test-only "$url")
if [[ "$status" != 200 ]]; then
    docker exec "$id-web" sh -c 'tail -n 25 /var/log/apache2/error.log /var/log/z-push/z-push-error.log' || true
    docker logs --tail 30 "$id-imap"
    echo "Expected authenticated HTTP 200, got $status" >&2; exit 1
fi
grep -Ei '^MS-ASProtocol(Versions|Commands):' "$tmp/headers"
grep -Ei '^MS-ASProtocolVersions:.*16\.1' "$tmp/headers"
openssl s_client -connect "localhost:$port" -servername localhost -CAfile "$tmp/cert.pem" -verify_return_error -verify_hostname localhost \
    -tls1_3 -groups X25519MLKEM768 -brief </dev/null >"$tmp/tls.log" 2>&1
grep -E 'X25519MLKEM768|Verification: OK' "$tmp/tls.log"
grep -q 'X25519MLKEM768' "$tmp/tls.log"
openssl s_client -connect "localhost:$port" -servername localhost -CAfile "$tmp/cert.pem" -verify_return_error -verify_hostname localhost \
    -tls1_3 -groups X25519 -brief </dev/null >"$tmp/tls.log" 2>&1
grep -E 'X25519|Verification: OK' "$tmp/tls.log"
docker exec "$id-web" apache2ctl -v
docker exec "$id-web" php -v
docker exec "$id-web" openssl version
docker exec "$id-web" php -r 'if (extension_loaded("imap")) exit(1); require "/opt/z-push/backend/imap/php-imap2/php-imap2.php"; exit(function_exists("imap_open") ? 0 : 1);'
docker exec -i "$id-web" php < staging/patch-tests.php
docker exec -i "$id-web" php < staging/inline-image-test.php
