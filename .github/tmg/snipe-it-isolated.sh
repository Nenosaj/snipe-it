#!/usr/bin/env bash
set -euo pipefail

work=$(mktemp -d)
network="snipe-ci-${work##*.}"
app="$network-app"
db="$network-db"
restore_db="$network-restore"
trap 'docker rm -fv "$app" "$db" "$restore_db" >/dev/null 2>&1 || true; docker network rm "$network" >/dev/null 2>&1 || true; sudo rm -rf -- "$work"' EXIT
mkdir -p "$work/storage/data/"{uploads,private_uploads}
sudo chown 950:950 "$work/storage/data"
sudo chmod 700 "$work/storage/data"
docker network create --internal "$network" >/dev/null
export MARIADB_PASSWORD=$(openssl rand -hex 24)
export DB_PASSWORD=$MARIADB_PASSWORD
export APP_KEY="base64:$(openssl rand -base64 32)"
password="Ci-$(openssl rand -hex 20)"
start_database() {
  local name=$1
  docker run -d --name "$name" --network "$network" \
    -e MARIADB_RANDOM_ROOT_PASSWORD=1 -e MARIADB_DATABASE=snipe_ci -e MARIADB_USER=snipe_ci \
    -e MARIADB_PASSWORD mariadb:11.4.7@sha256:39596f079862334be04f4231664862e55d4febe54309cc62f750f2297de85b06 >/dev/null
  for attempt in {1..45}; do
    if docker exec "$name" healthcheck.sh --connect --innodb_initialized >/dev/null 2>&1; then return; fi
    test "$attempt" -lt 45
    sleep 1
  done
}

start_app() {
  local database=$1 directory=$2 image=${3:-tmg-candidate:ci}
  docker run -d --name "$app" --network "$network" -e APP_KEY \
    -e APP_ENV=production -e APP_URL=http://127.0.0.1 -e SECURE_COOKIES=false \
    -e DB_HOST="$database" -e DB_PORT=3306 -e DB_DATABASE=snipe_ci -e DB_USERNAME=snipe_ci -e DB_PASSWORD \
    -e MAIL_MAILER=log -e APP_DEBUG=false \
    --mount "type=bind,source=$directory,target=/var/lib/snipeit" "$image" >/dev/null
}

start_database "$db"

request() {
  docker exec "$app" curl --silent --show-error --max-time 8 \
    --cookie /tmp/validation-cookies --cookie-jar /tmp/validation-cookies "$@"
}
page() {
  local path=$1 output=$2
  shift 2
  local response
  response=$(request --output /tmp/validation-body --write-out '%{http_code}' "$@" "http://127.0.0.1$path")
  if [[ "$response" != 200 && ( "$response" != 302 || $# == 0 ) ]]; then
    printf 'Unexpected status %s on %s\n' "$response" "$path" >&2
    return 1
  fi
  docker exec "$app" cat /tmp/validation-body > "$output"
}
csrf() {
  python3 - "$1" <<'PY'
from html.parser import HTMLParser
from pathlib import Path
import sys

class Forms(HTMLParser):
    token = None
    def handle_starttag(self, tag, attributes):
        data = dict(attributes)
        if tag == 'input' and data.get('name') == '_token':
            self.token = data.get('value')
page = Forms()
page.feed(Path(sys.argv[1]).read_text())
assert page.token, 'CSRF form field missing'
print(page.token)
PY
}
artisan() {
  docker exec --user 10000:50 "$app" php artisan "$@"
}
ready() {
  for attempt in {1..90}; do
    if page /health "$work/health" 2>/dev/null; then return; fi
    test "$attempt" -lt 90
    sleep 1
  done
}
sudo chmod 755 "$work/storage/data"
start_app "$db" "$work/storage" \
  'snipe/snipe-it@sha256:463b302a398e840693c6dc52c2abd913290eb3bf9151b540efcbf52a9ec8ea89'
ready
artisan snipeit:create-admin --first_name CI --last_name Fixture --email fixture@example.invalid \
  --username ci-fixture "--password=$password" | grep -q 'New user created'
user_id=$(artisan tinker --execute='echo App\Models\User::where("username","ci-fixture")->value("id");')
[[ "$user_id" =~ ^[0-9]+$ ]]
location_id=$(artisan tinker --execute='echo DB::table("locations")->insertGetId(["name"=>"CI-VALIDATION-LOCATION"]);')
[[ "$location_id" =~ ^[0-9]+$ ]]
asset_id=$(artisan tinker --execute='
  DB::table("settings")->insert(["site_name"=>"CI Snipe-IT","locale"=>"en-US","default_currency"=>"USD","per_page"=>20,"brand"=>1]);
  $category = DB::table("categories")->insertGetId(["name"=>"CI Category","category_type"=>"asset"]);
  $model = DB::table("models")->insertGetId(["name"=>"CI Model","category_id"=>$category]);
  $status = DB::table("status_labels")->insertGetId(["name"=>"CI Deployable","deployable"=>1,"pending"=>0,"archived"=>0]);
  $location = DB::table("locations")->where("name","CI-VALIDATION-LOCATION")->value("id");
  echo DB::table("assets")->insertGetId(["name"=>"CI Asset","asset_tag"=>"CI-VALIDATION-ASSET","model_id"=>$model,"status_id"=>$status,"location_id"=>$location,"rtd_location_id"=>$location]);
')
[[ "$asset_id" =~ ^[0-9]+$ ]]
docker rm -fv "$app" >/dev/null
sudo chown 950:950 "$work/storage/data"
sudo chmod 700 "$work/storage/data"
start_app "$db" "$work/storage"
ready
docker exec -i --user 10000:50 "$app" php < .github/tmg/snipe-dependency-smoke.php
test "$(docker exec "$app" stat -c '%u:%g:%a' /var/lib/snipeit/data)" = 950:50:710
docker exec "$app" /bin/sh /var/www/html/docker/tmg-storage-parent.sh
test "$(docker exec "$app" stat -c '%u:%g:%a' /var/lib/snipeit/data)" = 950:50:710
artisan migrate:status --no-ansi > "$work/migrations"
if grep -Eq '[[:space:]]Pending([[:space:]]|$)' "$work/migrations"; then
  echo 'The Snipe-IT upgrade left pending migrations.' >&2
  exit 1
fi
echo 'Snipe-IT migrated the populated 8.7.2 fixture and preserved its storage guard.'
page /login "$work/login.html"
page /login "$work/login-response" --data-urlencode "_token=$(csrf "$work/login.html")" \
  --data-urlencode 'username=ci-fixture' --data-urlencode "password=$password"
page / "$work/dashboard.html"
grep -qi 'dashboard' "$work/dashboard.html"
page "/hardware/$asset_id" "$work/detail.html"
grep -q 'CI-VALIDATION-ASSET' "$work/detail.html"
page "/locations/$location_id/printassigned" "$work/location-print.html"
grep -q 'CI-VALIDATION-LOCATION' "$work/location-print.html"
grep -q 'CI-VALIDATION-ASSET' "$work/location-print.html"
page "/users/$user_id/checkout-assets" "$work/checkout.html"
grep -q 'CI-VALIDATION-ASSET' "$work/checkout.html"
page "/users/$user_id/checkout-assets" "$work/checkout-response" \
  --data-urlencode "_token=$(csrf "$work/checkout.html")" --data-urlencode "asset_ids[]=$asset_id"
page "/users/$user_id/print" "$work/print.html"
grep -q 'CI-VALIDATION-ASSET' "$work/print.html"

artisan tinker --execute='
  foreach (["local_public" => "assets/ci-fixture.txt", "local" => "private_uploads/assets/ci-fixture.txt"] as $name => $file) {
    $disk = Storage::disk($name);
    if (!$disk->put($file, "validation-marker") || $disk->get($file) !== "validation-marker" || !$disk->delete($file)) {
      throw new RuntimeException("Storage round trip failed");
    }
  }
  echo "Storage round trip passed";
' | grep -q 'Storage round trip passed'
echo 'Isolated Snipe-IT login, dashboard, asset detail, bulk checkout, print and storage checks passed.'

artisan tinker --execute='
  if (!Storage::disk("local_public")->put("assets/recovery-fixture.txt", "public-fixture")
      || !Storage::disk("local")->put("private_uploads/assets/recovery-fixture.txt", "private-fixture")) {
    throw new RuntimeException("Could not write backup fixture");
  }
  echo "Backup fixtures saved";
' | grep -q 'Backup fixtures saved'
docker stop "$app" >/dev/null
docker exec -e MYSQL_PWD="$MARIADB_PASSWORD" "$db" mariadb-dump \
  --single-transaction --skip-lock-tables --user=snipe_ci snipe_ci > "$work/db.sql"
test -s "$work/db.sql"
sudo tar --acls --xattrs --numeric-owner -cpf "$work/storage.tar" -C "$work/storage" .
(cd "$work"; sha256sum db.sql storage.tar > recovery.sha256; sha256sum -c recovery.sha256)
docker rm -fv "$app" >/dev/null
start_database "$restore_db"
docker exec -i -e MYSQL_PWD="$MARIADB_PASSWORD" "$restore_db" mariadb --user=snipe_ci snipe_ci < "$work/db.sql"
mkdir "$work/restored-storage"
sudo tar --acls --xattrs --numeric-owner -xpf "$work/storage.tar" -C "$work/restored-storage"
start_app "$restore_db" "$work/restored-storage"
ready
page /login "$work/login.html"
page /login "$work/login-response" --data-urlencode "_token=$(csrf "$work/login.html")" \
  --data-urlencode 'username=ci-fixture' --data-urlencode "password=$password"
page "/users/$user_id/print" "$work/print-restored.html"
grep -q 'CI-VALIDATION-ASSET' "$work/print-restored.html"
page "/users/$user_id/checkout-assets" "$work/restored-checkout.html"
page "/users/$user_id/checkin-assets" "$work/restored-checkin-response" \
  --data-urlencode "_token=$(csrf "$work/restored-checkout.html")" --data-urlencode "checkin_asset_ids[]=$asset_id"
artisan tinker --execute='
  $asset = App\Models\Asset::where("asset_tag","CI-VALIDATION-ASSET")->firstOrFail();
  if ($asset->assigned_to !== null) {
    throw new RuntimeException("Bulk check-in did not clear the assignment");
  }
  echo "Bulk check-in verified";
' | grep -q 'Bulk check-in verified'
artisan tinker --execute='
  if (Storage::disk("local_public")->get("assets/recovery-fixture.txt") !== "public-fixture"
      || Storage::disk("local")->get("private_uploads/assets/recovery-fixture.txt") !== "private-fixture") {
    throw new RuntimeException("Restored storage contents differ");
  }
  echo "Restored storage verified";
' | grep -q 'Restored storage verified'
echo 'Isolated MariaDB and storage restore passed with authenticated readback.'
