# Changelog

All notable changes to this project will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/).

## [v5.3-r3] - Unreleased

Moodle 5.3 branch (`MOODLE_503_STABLE`): version `2026100507`, release `v5.3-r3`. Bounds on
the input that the search and the CSV import process, a predefined service that starts
closed, and code keys that no longer outgrow their column.

### Fixed
- On a phone, the "Existing domains" table of the management page scrolls inside its own box instead of running past the
  right edge of the screen and widening the whole page.
- A CSV import that fails after some of its groups of 5000 rows were saved says how many items were inserted and
  updated before the error, beside the error itself: the page showed the error alone, as if nothing had been
  imported. `manager::upsert_items_chunked()` throws the new `local\partial_import_exception`, which keeps the
  original error code and message and carries the counts.
- Two writers of items no longer cross. `manager::upsert_items()`, `upsert_items_chunked()` and `rekey_items()` take
  one core lock over their checks and their writes, so two requests can no longer store a parent cycle between them,
  and a code both of them add is updated by the second one instead of being refused as a collision. A write that
  still waits after ten seconds is refused with the new error `errorbusy`, with nothing saved: a web service
  integration should try the call again.
- The read paths (`resolver` and `api`) no longer read the list of every table of the database on each request. They
  look at the plugin's recorded version, which core serves from its configuration cache, and still answer nothing
  when a table turns out to be missing.
- `resolver::resolve_bulk()` stores the labels it read in one cache call instead of one per label, which on Redis cost
  two commands each.
- Domain names, descriptions and item labels are plain text on a site that has switched off "Remove HTML tags
  from all activity names" (`formatstringstriptags`), where `format_string()` returns HTML even with escaping off and
  "R&D" was drawn as "R&amp;D". They are formatted by the new `local\plaintext` helper, held by a test that scans the
  plugin; a raw web service request still gets the stored label. Nothing changes with the setting on. No database
  changes (version `2026100505`).
- A code in a script whose canonical decomposition is not only combining marks got a lookup key
  longer than the code: a Hangul syllable became two or three jamo, so a code of 86 syllables
  had a 258-character key and its write failed with a database error instead of the plugin's
  own one. `keys::code_key()` now recomposes the key to NFC after dropping the accents, so a
  Hangul or Tamil code keeps its length, and the item upsert and the CSV import refuse a code
  whose key is still over 255 characters (`errorcodetoolong`, `csvrejectcodetoolong`): a few
  characters, such as the musical symbol U+1D15E, never recompose.
- The upgrade to `2026100503` rewrites the keys stored under the old derivation
  (`manager::rekey_items()`) and bumps the revision of each domain it touches. Without it, an
  item stored with the old key would stop resolving by its own code, and the next write of that
  code would add a second item.

### Upgrade notes
- The predefined service "Reference dictionaries API" (`local_dictionaries_api`) is now limited
  to authorised users. Core applies that to existing sites on upgrade, so a token whose user is
  not on the service's "Authorised users" list stops working: add the integration accounts there
  (Site administration > Server > Web services > External services) right after upgrading; the
  list only appears once the service is restricted. On a new site the service is also installed disabled; an existing site keeps the
  enabled state it had, because core never rewrites it.

### Changed
- The management page's "Edit" link text and the CSV import report's "more rejected rows" line are now built
  from the plain shortname and the plain count by the page and printed escaped once, not handed to the
  `{{#str}}` helper (D200, K41). No visible change; a new test scans every template for a string helper that
  takes a variable, and another renders both sentences.
- `api::lookup()`, `resolver::resolve_bulk()` and `resolver::resolve()` (and so the
  `local_dictionaries_get_reference_labels` web service) leave out a code longer than
  `keys::MAX_INPUT_LENGTH` (1020 characters) and derive no key from it, the bound the search
  already had. All three now derive caller keys through `keys::lookup_key()`.
- The predefined service is installed disabled (`enabled` 0) and restricted to authorised users
  (`restrictedusers` 1). The plugin's pages call the functions through AJAX, which does not use
  the service.
- `api::search()` (and the `local_dictionaries_search_items` web service) returns no items for a
  query or parent code longer than `api::MAX_QUERY_LENGTH` (1020 characters) and derives no key
  from it. The transliteration behind the search key grows faster than the text: before this, a
  logged-in user could hold a web server process for over a minute with one 2 MB query.
- The CSV import refuses a file or pasted text larger than `manager::MAX_CSV_BYTES` (10 MB),
  checked in the form's validation as well as by the file picker, and runs with a one-hour time
  limit and the extra memory limit, so a large import does not stop between committed chunks.
- Release zips and GitHub downloads now carry `lang/pt_br`, with every other language in the
  repository: many sites install straight from GitHub. The package for the Moodle plugins
  directory stays English-only and is built apart.

## [v5.3-r2] - 2026-10-23

Moodle 5.3 branch (`MOODLE_503_STABLE`): version `2026100501`, release `v5.3-r2`. The plugin
brought to the Moodle plugins directory's submission guidelines.

### Added
- `LICENSE`, a copy of `COPYING.txt` (the GPL v3 text), shipped in the package: the plugins
  directory requires a licence file there.
- `tests/marketplace_readiness_test.php`, the fleet's file-reading test of the directory rules
  (licence files, English-only package, data-only lang files, a README naming every table and
  capability, setting names, scoped CSS, boilerplate, stamped core rows), and its mutation spec
  `mutations/marketplace.conf`.
- README sections "Settings", "Data stored" (both tables, what they keep, how long, what the
  privacy provider exports and deletes) and "Translations".

### Changed
- `lang/pt_br` leaves the release package (`export-ignore`): the plugins directory accepts only
  English strings, and the Brazilian Portuguese translation reaches sites through AMOS. It is
  still maintained in the repository.

### Fixed
- The English placeholder of the domain shortname field read `diretoria`, a Portuguese word; it
  now reads `regional_boards`, matching the name placeholder "Regional boards". The manage
  template's example context follows.

## [v5.3-r1] - 2026-10-13

Moodle 5.3 branch (`MOODLE_503_STABLE`): version `2026100500`, release `v5.3-r1`,
`MATURITY_STABLE`, `$plugin->supported = [503, 503]`, CI against core `MOODLE_503_STABLE`.

First release on the one-branch-per-Moodle-version layout and the first `MATURITY_STABLE` one:
`MOODLE_405_STABLE` (`v4.5-r1`), `MOODLE_501_STABLE` (`v5.1-r1`), `MOODLE_502_STABLE`
(`v5.2-r1`, also `main`) and `MOODLE_503_STABLE` (`v5.3-r1`). Each branch numbers itself in its
Moodle version's namespace (4.5 `20241007XX`, 5.1 `20251006XX`, 5.2 `20260420XX`, 5.3
`20261005XX`), declares `$plugin->supported` for that version only, and runs CI against its own
core branch with the full PHP x database matrix, installing `profilefield_repeatable` from its
matching branch.

### Removed
- The pre-release upgrade step (2026042001, from the 0.4.1 rename), `db/upgradelib.php`, its tests
  (`tests/upgrade_test.php`, `tests/upgradelib_test.php` and the 0.4.1 `install.xml` fixture) and
  its mutation gate (U1). Its savepoint is above the 4.5, 5.1 and 5.2 branches' versions, so it
  could never run there, and no 0.4.x install exists to need it on 5.3: the branches start fresh
  in their version namespaces. A 0.5.0 install is numbered above the 4.5, 5.1 and 5.2 branches and
  must be uninstalled first. `install.xml` carries `VERSION="2024100700"` on every branch.

### Added
- `\local_dictionaries\api::lookup()`: looks up many codes of one domain for server-side
  validation (stored code, raw label, active flag, parent code and parent domain), matching like
  `resolve_bulk()`. It runs no capability check and returns inactive items too.
- `\local_dictionaries\api::list_domains()`: a public listing of the domains (shortname, raw name
  and description, visibility, active item count, parent domain) for consumer plugins' definition
  forms. It runs no capability check.

### Fixed
- The manage page applies `format_string()` to the domain name and description, so multilang
  spans resolve (the template still escapes once).
- The `code` parameter of `local_dictionaries_upsert_reference_items` and the CSV help now say
  that codes are matched ignoring case and accents.
- The `codekey` column comment in `install.xml` says what the key is.

## [0.5.0] - 2026-10-12 (ALPHA)

First release under the name `local_dictionaries`. The plugin was born from
`local_profilefield_repeatable` 0.4.0, the reference dictionaries of the
`profilefield_repeatable` user profile field, renamed because nothing in it is tied to profile
fields. It is a new plugin: no site had the old one in production, so nothing is migrated
from it, and the old `local_pfr_*` upgrade step and uninstall cleanup are gone.

A site that already installed the 0.4.1 rename (version 2026042000) is upgraded by
`db/upgrade.php` (version 2026042001): it adds the domain `description`, `visibility` and
`revision` and the item `codekey`, `searchkey`, `sortorder`, `active` and `parentid` columns,
fills both keys from the existing rows, merges items whose codes are equal ignoring case and
accents inside one domain (the most recently modified row survives, the others are deleted and
each merge is printed), then replaces the `(domainid, code)` unique index with
`(domainid, codekey)` and adds the search and parent indexes.

The predefined service is renamed from "Profilefield Repeatable Reference API" to "Reference
dictionaries API". Core matches a plugin's services by name, so the upgrade from 0.4.1 deletes
the old service with its tokens and authorised users: issue the tokens again after upgrading.

### Changed
- Component, namespaces, tables (`local_dictionaries_domain`, `local_dictionaries_item`),
  capabilities (`local/dictionaries:manage`, `local/dictionaries:view`), web services
  (`local_dictionaries_*`, service `local_dictionaries_api`), admin page and URL
  (`/local/dictionaries/manage.php`) and lang files carry the new name.
- Supports Moodle 4.5 to 5.3 (`$plugin->supported = [405, 503]`).
- Codes are case-insensitive on every database: a lowercased `codekey` carries the unique
  index, `code` keeps the spelling of the last write, and `resolve_bulk()` keys its result by
  the caller's spelling. Before, MariaDB collided `ABC` with `abc` and failed the batch while
  PostgreSQL stored two items.
- Codes are also accent-insensitive on every database (`são` and `sao` are one item): the
  `codekey` folds accents by canonical decomposition, so PostgreSQL agrees with MariaDB.
  `errorcodecollision` now covers only the foldings the key does not do (`ß`/`ss`).
- `\local_dictionaries\api::can_read()` and `require_read()` are the public read gate; the web
  services use them. `api::search()` takes `?string $parentdomain` and constrains the parent
  to that domain (default: the searched domain), and `search_items` has a `parentdomain`
  parameter whose domain needs read access too.
- The read web services return labels with multilang resolved and tags stripped
  (`core_external\util::format_string`, no entity escaping); the client still escapes.
- `upsert_items_chunked()` fires one `items_imported` event per committed chunk.
- The admin page is registered for holders of `local/dictionaries:manage` without
  `moodle/site:config`.
- The label cache keys on a per-domain revision bumped by every write, instead of purging the
  whole cache.
- The read web services refuse the guest user and decide on the domain's recorded visibility;
  both read functions use a read-only session.
- The CSV import parses quoted multi-line fields, strips a UTF-8 byte order mark, detects
  comma, semicolon and tab delimiters, and reports rejected rows (invalid UTF-8, too few
  columns, empty or over-long code) with line numbers instead of dropping them; duplicates
  are counted, last row wins.
- Codes longer than 255 characters are refused instead of being cut.

### Added
- Search data model: `searchkey`, `sortorder`, `active` and `parentid` on items;
  `description`, `visibility` and `revision` on domains.
- `\local_dictionaries\api::search()`, the `local_dictionaries_search_items` web service and
  the `local_dictionaries/autocomplete_transport` AMD module for `core/form-autocomplete`.
- `resolver::DOMAIN_PATTERN`, public, for consumers to read instead of copying.
- Events `domain_created`, `domain_updated` and `items_imported` (one per batch, counts in
  `other`).
- Domain list shows item count and visibility, with an edit link; the domain form edits the
  description and visibility; the import form takes an optional parent domain.
- Test data generator (`create_domain`, `create_item`).

### Removed
- Dead lang strings `wsgetlabelsdesc` and `wsupsertdesc`.
