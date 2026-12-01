#!/bin/bash
# Smoke test of a deployed site + API (read-only, no bookings created).
#   bash api/tests/smoke.sh https://horseandmind.ch
#   CURL_EXTRA="--resolve horseandmind.test:443:127.0.0.1 -k" bash api/tests/smoke.sh https://horseandmind.test   (local Apache)
set -u
BASE=${1:?base URL, e.g. https://horseandmind.ch}
HOST=${BASE#https://}
fail=0
c() { curl -s --noproxy '*' --path-as-is ${CURL_EXTRA:-} "$@"; }
expect() { # url expected-code [expected-redirect]
  local got; got=$(c -o /dev/null -w '%{http_code} %{redirect_url}' "$1")
  if [[ "$got" == "$2 ${3:-}"* ]]; then echo "  ok   $1 → $got"; else echo "  FAIL $1 → $got (expected $2 ${3:-})"; fail=1; fi
}
echo "API"
expect "$BASE/api/offers" 200
expect "http://$HOST/api/offers" 301 "$BASE/api/offers"
expect "$BASE/api/admin/data" 401
expect "$BASE/api/nope" 404
c -D - -o /dev/null "$BASE/api/offers" | grep -qi '^content-type: application/json' && echo "  ok   JSON content type" || { echo "  FAIL content type"; fail=1; }
c -D - -o /dev/null "$BASE/api/offers" | grep -qi '^cache-control: no-store' && echo "  ok   no-store" || { echo "  FAIL cache-control"; fail=1; }
echo "Not reachable from the web"
for u in /api/ /api/.htaccess /app/config.php /api/../app/config.php /api/x/../../app/config.php /data/horseand/app/config.php; do
  code=$(c -o /dev/null -w '%{http_code}' "$BASE$u")
  if [[ "$code" == 404 || "$code" == 403 ]]; then echo "  ok   $u → $code"; else echo "  FAIL $u → $code"; fail=1; fi
done
echo "Site and old URLs"
expect "$BASE/" 200
expect "$BASE/kids-mini-camp/" 301 "$BASE/kids/land-der-gefuehle/"
expect "$BASE/kids/workshop/" 301 "$BASE/kids/"
expect "$BASE/gibtsnicht/" 404
exit $fail
