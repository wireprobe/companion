# Sourced by scripts/skeleton and scripts/octane: builds one throwaway
# `laravel/laravel` skeleton with this package (from build/export) and the
# fixture overlay in tests/Skeleton/overlay, on the database drivers for
# sessions, cache and queue. Run from the repository root.

# The five laravel/framework advisories that block every 10.x/11.x release
# (four when the lanes were written; PKSA-yxbx-3c9s-cjt9 added 2026-11-19;
# PKSA-b41t-wbzk-9q51 is fixed in 10.50.4 and 11.56.1 and no longer listed),
# and the PHPUnit one Pest 2.34 meets on PHP 8.1.
SKELETON_L10_L11_ADVISORIES='"PKSA-d5tc-s1qs-h781","PKSA-m5cs-t1y6-qpcs","PKSA-3r5d-mb8f-1qw9","PKSA-mdq4-51ck-6kdq","PKSA-yxbx-3c9s-cjt9"'

export_package() {
  rm -rf build/export && mkdir -p build/export && cp -r composer.json config src build/export/
}

# make_skeleton <laravel-major> <livewire-version> <php> <dir> [extra composer packages…]
make_skeleton() {
  local laravel="$1" livewire="$2" php="$3" dir="$4"
  shift 4
  rm -rf "$dir"; mkdir -p "$dir"

  scripts/run "$php" sh -c "cd $dir && composer create-project 'laravel/laravel:^${laravel}.0' . --no-install --no-scripts --no-interaction -q"
  if [[ "$laravel" == 10 || "$laravel" == 11 ]]; then
    scripts/run "$php" sh -c "cd $dir && composer config --json policy.advisories.ignore-id '[$SKELETON_L10_L11_ADVISORIES]'"
  fi
  # The path repository is relative to the skeleton, inside the mounted repository.
  local up; up="$(echo "$dir" | sed 's#[^/]*#..#g')"
  scripts/run "$php" sh -c "cd $dir \
    && composer config repositories.companion '{\"type\": \"path\", \"url\": \"$up/build/export\", \"options\": {\"symlink\": false}}' \
    && composer require 'livewire/livewire:$livewire' 'wireprobe/companion:*@dev' $* --no-interaction --no-progress -q"

  cp -r tests/Skeleton/overlay/. "$dir/"
  echo "Route::get('/lane', fn () => view('lane-page'));" >> "$dir/routes/web.php"
  scripts/run "$php" sh -c "cd $dir && cp -n .env.example .env \
    && sed -i -E 's/^DB_CONNECTION=.*/DB_CONNECTION=sqlite/; /^DB_(HOST|PORT|DATABASE|USERNAME|PASSWORD)=/d; s/^SESSION_DRIVER=.*/SESSION_DRIVER=database/; s/^(CACHE_DRIVER|CACHE_STORE)=.*/\\1=database/; s/^QUEUE_CONNECTION=.*/QUEUE_CONNECTION=database/; s/^APP_ENV=.*/APP_ENV=local/' .env \
    && echo \"DB_DATABASE=\$PWD/database/database.sqlite\" >> .env \
    && touch database/database.sqlite && php artisan key:generate -q \
    && (grep -rqs \"create('sessions'\" database/migrations || php artisan session:table -q) \
    && (grep -rqs \"create('cache'\" database/migrations || php artisan cache:table -q) \
    && (grep -rqs \"create('jobs'\" database/migrations || php artisan queue:table -q) \
    && php artisan migrate --force -q"
}
