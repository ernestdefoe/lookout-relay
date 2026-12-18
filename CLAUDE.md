# Lookout Relay (ernestdefoe/lookout-relay)

Flarum 2 extension, id `ernestdefoe-lookout-relay`, namespace `ErnestDefoe\LookoutRelay\`.
Keep that exact case (capital D) in every psr-4 prefix and `namespace` line: listeners, container bindings and
Composer prefixes match class names letter for letter, and the CI's standards job fails `Ernestdefoe\`.

## What this extension is

Lookout's community checks (plan: CC notes `uptime-monitor/COMMUNITY-CHECKS.md`). A volunteer forum, once its
admin switches it on and pastes a relay key from Lookout, answers signed jobs at `POST /api/lookout-relay`:
`hello` (version + its country) and `check` (fetch one URL once). Lookout only asks while a site looks down.

- Never weaken `Net\Guard` (same rules as lookout-checker's TargetGuard) or the checks in `Http\RelayController`
  (signature over the raw body, relay id, 60 s expiry, nonce, per-minute cap). Each has a test.
- No forum JS/CSS, no tables, no models: nothing may be added to normal page loads.
- Signing on Lookout's side: lookout-checker `src/Health/RelayConfirmer.php` (same body bytes, HMAC-SHA256).

It was generated from `ernestdefoe/flarum-extension-template`. The example **Item** (model, JSON:API
resource `lookout-relay-items`, policy, migration, `/items` page, admin setting, permission,
notification and tests) shows every piece wired the Floxum-100 way: replace it with the real feature,
keeping the shape.

## First steps after generating

1. Check the names: `extra.flarum-extension.title` in composer.json and the README heading come from the
   repo name (a hyphenated name gives "Lookout-Relay"); fix the wording, description, icon and category.
2. `bin/kit prune`: the repo arrives with every UI kit piece; this keeps only the ones the code imports
   (README, "UI kit"). Add a piece later by importing it and running `bin/kit sync <template checkout>`.
3. `composer install`
4. `cd js && npm ci && npm run build`, then commit `js/dist`. The template's dist was built under the
   template's own id, so CI's "committed js/dist must equal a fresh build" check fails until you do.
5. Push. CI runs on git.ernestdefoe.online: `fj status`, `fj wait`, `fj log <repo> "<job name>"`.

## Workflow

- Work on a branch, push to Forgejo (origin); CI runs every lane (style, standards, PHPStan 8.3-8.5,
  MySQL, MariaDB, PostgreSQL, SQLite with and without a prefix, the JS build). Never open a PR; commit
  subjects `feat:` / `fix:`.
- Run the checks locally first: `composer test:unit`, `DB_DRIVER=sqlite composer test:setup && composer test:integration`
  (confirm the driver in `vendor/flarum/testing/src/integration/tmp/config.php`), `composer analyse:phpstan`,
  and in `js/`: `npm run check-typings && npm run format-check && npm run build`.
- Every new list endpoint gets a query-count test (`ErnestDefoe\FlarumDevKit\AssertsQueryCount`, see
  `tests/integration/api/ItemsQueryCountTest.php`): 1 vs 20 items, guest and admin.
- UI: use the kit (README, "UI kit") before writing a card, pill, list row, tabs, toolbar, empty state,
  composer chip or sticky bar of your own. Never edit kit files here; `bin/kit check` before a release.
- `screens.json` lists the pages the screenshot matrix captures; add every new page.
- Before the first release: the `ship-check` skill (N+1 pass, lean pass, security audit, the
  all-enabled dev check) and `pre-floxum`.
- Rules and traps: `~/claude-memory/rules.md` (UI checklist, server traps, shipping steps).
