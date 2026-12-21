# Running the tests

The Profile Builder tests (`tests/Feature/Profile`, `tests/Feature/ProfileM2`, `tests/Unit/ProfileM2`) need **PostgreSQL** (partial unique
indexes, `ON CONFLICT`, jsonb). SQLite/MySQL will not work. `.env.testing` points at `localhost:9061`, which only exists on the original dev box;
override the connection with environment variables (they win over `.env.testing`):

```sh
# once: an empty database owned by your PG user
createdb ngb_pb_m2_test          # or: psql -d postgres -c 'create database ngb_pb_m2_test'

# every run (macOS Homebrew PG on 5432, trust auth, user = your login)
DB_CONNECTION=pgsql DB_HOST=localhost DB_PORT=5432 DB_DATABASE=ngb_pb_m2_test DB_USERNAME="$(whoami)" DB_PASSWORD= \
  php -d memory_limit=1G vendor/bin/phpunit tests/Feature/Profile tests/Feature/ProfileM2 tests/Unit/ProfileM2
```

- `memory_limit=1G` is needed for the whole suite (the default 128M runs out). Migrations run per test through `RefreshDatabase`.
- Needs `vendor/` (copy it, do not symlink: Composer resolves the app path from the real location) and a `.env` with an `APP_KEY`.
- Queue is `sync`, cache/session `array`, AI driver `fake` (no network, no cost). `pdftotext`/`pdfinfo` (poppler) are used by one PDF test and
  skipped when missing; `tesseract` is not needed (OCR is tested with a fake runner).
- The remaining failures in the full suite (about 26: Marketplace, Content, ExampleTest, ...) belong to the main site and fail identically on
  `feat/profile-builder-m1`.
