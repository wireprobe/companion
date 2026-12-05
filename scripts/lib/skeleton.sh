# Sourced by scripts/skeleton and scripts/octane: builds one throwaway
# `laravel/laravel` skeleton with this package (from build/export) and the
# fixture overlay in tests/Skeleton/overlay, on the database drivers for
# sessions, cache and queue. Run from the repository root.

# The 27 laravel/framework advisories that block every 10.x/11.x release
# (four when the lanes were written; PKSA-yxbx-3c9s-cjt9 added 2026-11-19;
# PKSA-b41t-wbzk-9q51 is fixed in 10.50.4 and 11.56.1 and no longer listed;
# 22 more added 2026-12-05, all published on 2026-12-03 and 2026-12-04),
# and the PHPUnit one Pest 2.34 meets on PHP 8.1.
SKELETON_L10_L11_ADVISORIES='"PKSA-d5tc-s1qs-h781","PKSA-m5cs-t1y6-qpcs","PKSA-3r5d-mb8f-1qw9","PKSA-mdq4-51ck-6kdq","PKSA-yxbx-3c9s-cjt9",
"PKSA-16fm-tg19-kz9f","PKSA-273f-gxck-7gpy","PKSA-2jm5-zg8t-gmsk","PKSA-3x2y-3rbt-8qtd","PKSA-4wqj-2k6d-zyg3",
"PKSA-4zx3-v5y3-4kd2","PKSA-6gnv-zb3x-x4nv","PKSA-7567-ypy7-f3yn","PKSA-7fhc-d1t3-wccc","PKSA-c3qv-pyjx-rn63",
"PKSA-ckqv-7yzv-gvdp","PKSA-gzfy-jkc7-87gz","PKSA-nbbk-znnv-3y2b","PKSA-nrwf-drgv-dtyn","PKSA-qvhs-ry2j-51w5",
"PKSA-sgm8-1xcp-bj7c","PKSA-sr9t-nhyt-2gqs","PKSA-ttj4-387d-f4dg","PKSA-xggw-63vc-6cjz","PKSA-z7tc-rpn4-1cc2",
"PKSA-zqv1-wb2k-m778","PKSA-zz6c-99qn-3hnd"'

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
