# Architect

[![PHP](https://img.shields.io/badge/PHP-8.3%2B-blue)](https://php.net)
[![Laravel](https://img.shields.io/badge/Laravel-13-red)](https://laravel.com)
[![License](https://img.shields.io/badge/license-MIT-green)](LICENSE)

A Laravel package for building data-rich admin interfaces with tables, forms, navigation, dashboards, stats, supersearch, and notifications — powered by Livewire 4.

## Requirements

- PHP 8.3+
- Laravel 13
- Livewire 4.3+
- PHP Intl extension (`ext-intl`) for locale-aware display numbers

## Localization

Package UI messages use Laravel JSON translation keys and the namespaced
`architect::architect.*` catalogue. Set the application's locale and fallback
locale, then add literal-message translations or overrides to
`lang/{locale}.json`; namespaced overrides belong in
`lang/vendor/architect/{locale}/architect.php`. Package-owned display numbers
use ICU through `ext-intl`, and Carbon date/time labels use the active
application locale. Machine-readable values and storage formats are unchanged.

Architect currently ships English source copy, not independently reviewed
non-English locale packs. Applications supporting other locales must provide
and review those translations, including host-defined labels and content.

## Installation

```bash
composer require entelechy/architect
```

For local path-repository development, you can point Composer at either the
repository root or the `package/` subdirectory. The repository root now ships a
Composer manifest specifically so Laravel package discovery still registers the
`architect:*` Artisan commands when the whole repo is required locally.

Publish package views only if you want to override the shipped Blade templates.

For package development, regenerate isolated picker locales with
`npm run generate:picker-locales` after updating Flatpickr or Vite, then run
`npm run build:architect:js`. The JavaScript tests check that the generated
module matches the installed dependencies.

Browser tests (`npm run test:e2e`) use Playwright against a small host app in
`workbench/`, which `composer serve` (or `vendor/bin/testbench serve`) runs on a
seeded SQLite database. Run `npx playwright install chromium` once first. They
cover the Alpine behaviour PHPUnit cannot reach, accessibility (axe-core) and
layout geometry; screenshot baselines are compared on Linux only and are made in
CI (download the `e2e-baselines` artifact into `tests/e2e/__screenshots__`).

Initialize the project setup and install hooks:

```bash
php artisan architect:init
```

`architect:init` now acts as the installation wizard:

- publishes `architect-config` automatically if it is missing,
- publishes `architect-assets` automatically if they are missing,
- locks Architect's foundational setup choices into `config/architect.php`,
- optionally wires a Blade layout with `@architectStyles`, `@architectScripts`, and `<livewire:architect-toast-manager />`,
- supports non-interactive layout wiring via `--layout=resources/views/layouts/app.blade.php`,
- supports preview mode via `--dry-run`,
- is also available as `php artisan architect:install`.

The install wizard prints an Architect banner in the terminal and mirrors Laravel's first-run feel, while still keeping layout changes explicit and reversible.

Examples:

```bash
# Interactive install
php artisan architect:install

# Wire a specific layout non-interactively
php artisan architect:init --layout=resources/views/layouts/app.blade.php

# Preview all changes without writing files
php artisan architect:init --dry-run --layout=resources/views/layouts/app.blade.php
```

If you want to override package Blade views directly, publish them separately:

```bash
php artisan vendor:publish --tag=architect-views
```

Run the migrations:

```bash
php artisan migrate
```

When upgrading, update the package and migrations, then refresh published files
that you intentionally maintain:

```bash
composer update entelechy/architect
php artisan migrate
php artisan vendor:publish --tag=architect-assets --force
php artisan architect:doctor
```

Do not force-publish `architect-config` during a normal upgrade: that can replace
locked setup choices. If the host maintains published views or translations,
first copy or commit those overrides, then publish `architect-views` or
`architect-lang` into a temporary branch and perform a three-way review/merge.
Do not treat either forced publish as an automatic replacement of host work.

This interactive command asks five questions and permanently locks the answers into `config/architect.php`:

| # | Option | Lock class |
|---|--------|------------|
| 1 | Persistence backend mode (`localStorage` or `database`) | Hard |
| 2 | Tenancy mode (`single` or `multi`) | Hard |
| 3 | State table name | Hard |
| 4 | State storage DB connection | Soft |
| 5 | Architect auth guard | Soft |

- **Hard-locked** options cannot be changed on a re-run unless you pass `--break-glass` (which also requires a second explicit confirmation, since it can orphan existing persisted state).
- **Soft-locked** options can be changed with `--force-reconfigure`. Use `--only=state_connection,auth_guard` to restrict a reconfigure run to specific soft-locked keys, guarding against accidentally drifting others.
- Choosing `database` persistence mode generates a migration for the state table (skip with `--no-migration` if you want to hand-write it).
- Inspect the current locked state at any time with:

```bash
php artisan architect:setup:status
```

`database` persistence mode is what backs server-side storage of remembered/bookmarked table filters and hidden columns (see Tables below) instead of the browser's `localStorage`.

## Quick start

### A table

```php
use Entelechy\Architect\Facades\Architect;
use Entelechy\Architect\Table\Columns\TextColumn;

public function definition(): array
{
    return Architect::table()
        ->model(User::class)
        ->columns([
            TextColumn::make('name')->sortable()->searchable(),
            TextColumn::make('email')->sortable(),
        ])
        ->build();
}
```

### A form

```php
use Entelechy\Architect\Facades\Architect;
use Entelechy\Architect\Forms\Fields\TextField;
use Entelechy\Architect\Forms\Fields\SelectField;

public function definition(): array
{
    return Architect::form()
        ->fields([
            TextField::make('name')->required(),
            SelectField::make('role')->options(['admin' => 'Admin', 'user' => 'User']),
        ])
        ->build();
}
```

## Features

### Text after an input

`suffix()` puts text after the input, inside the same bordered control: a unit, a domain or a period. It is display only and is not part of the submitted value; screen readers hear it as part of the field's description.

```php
TextField::make('subdomain')->suffix('.example.com'),
IntegerField::make('weight')->min(0)->suffix('kg'),
CurrencyField::make('fee')->currency('GBP')->suffix('per month'),
```

It is available on `TextField`, `IntegerField`, `DecimalField`, `CurrencyField`, `SelectField`, `DateField`, `DateTimeField` and `DateTimePicker`.

`append()` (or its alias `appendText()`) bolts plain text on after the control instead: outside its border, on the same line, so it reads as part of a sentence. It works with `suffix()` too, and is also available on `PercentageField`.

```php
IntegerField::make('visits')->append('times a week'),
IntegerField::make('weight')->suffix('kg')->append('per box'),
```

### Date ranges and timezones

`DateRangeField` and `DateTimeRangeField` use calendar pickers and store arrays with `start` and `end` keys, formatted as `d/m/Y` or `d/m/Y H:i`, respectively. Both endpoints must be valid and ordered. `DateRangeField::minDate()` and `maxDate()` take inclusive `Y-m-d` bounds. `TimezoneField` offers a searchable IANA timezone list and validates selections on the server.

- **Tables** — sortable, filterable, searchable, exportable, bulk actions, permissions, row actions
- **Forms** — registered controls, conditional logic, autosave, wizard builder, repeaters
- **Navigation** — tab-based SPA navigation with dynamic tabs
- **Dashboards** — stat cards, charts, embedded tables, quick-form panels
- **Supersearch** — global cross-resource search with keyboard shortcut
- **Notifications** — toast, alert, inbox, and announcement delivery via rule engine
- **MCP server** — optional local AI-assistant integration via Laravel MCP
- **Actions** — slide-over create/edit/view panels driven by a fluent API

## Documentation

Full documentation is available at the [Architect website](https://github.com/entelechy-software/architect).

## Local MCP server

For offline discovery without Laravel MCP, `php artisan architect:discover components --filter=navigator`
outputs JSON. The `features`, `fields`, `class`, `docs`, `tokens`, `hooks`, `examples`, `metadata`, and
`doctor` kinds are also available; run `php artisan architect:discover --help`
for options. Token results are all source `--arch-*` declarations, including
scoped overrides, not computed theme values; hooks are a selected, non-exhaustive
catalogue. Docs search needs PHP
DOM. The doctor may inspect the host database.
Use `php artisan architect:discover metadata --filter=date` for versioned control
options, Livewire mount and Blade constructor metadata, lexical defaults, source
hashes and style metadata. Anonymous Blade components expose props declared
with `@props`; inferred attributes are not guessed. `architect_metadata`
exposes the same read-only inventory over MCP. Option defaults are source
expressions, not evaluated values.
Use `php artisan architect:discover docs --all` to export the exact bundled HTML
pages and their SHA-256 hashes as JSON. This snapshot can lag installed source
and does not include published overrides or host documentation.

Find runnable Blade samples with `php artisan architect:discover examples --filter=feedback`
and retrieve one with `php artisan architect:discover examples --example=feedback-callout`.
The catalogue is curated, not exhaustive; adapt names, translations, validation and
persistence to the host. Discovery returns source without executing it.
The [agent workflow](resources/mcp/docs/architect-mcp.html#agent-workflow)
and [design-language overview](resources/mcp/docs/architect-styling.html#design-language)
explain how to use this information and its limitations.

For a read-only upgrade inventory, capture the same selected class names before
and after an upgrade with `php artisan architect:api-snapshot --class='Entelechy\Architect\Table\TableBuilder'`,
save the JSON output yourself, and compare the files using
`php artisan architect:api-compare before.json after.json`. The default schema 2
compares reflected parameter and return types, parameter names and flags, and
the declaring class, but not default values or constructors. Opt in to schema 3
with `--schema=3` (MCP: `schema_version: 3`) on both captures to compare
source default expressions and package constructor signatures and visibility.
Expressions are compared lexically, without evaluation: formatting or comments
may cause differences, while changed constant values may go undetected. External
constructors report their declaring class and visibility, not their signatures.
For an older schema 1 baseline, capture the current snapshot with `--schema=1`;
different schemas cannot be compared.
The comparison includes review guidance and current docblock-deprecated methods,
but does not infer replacements or inspect host usage. It is not a compatibility
guarantee. Classes are autoloaded, and unavailable classes remain explicitly
unknown.
Class discovery reads default expressions from source without evaluating them;
internal defaults without source are marked unavailable. Autoloading can still
execute host autoloaders.

To inspect selected host PHP files locally against a saved snapshot, run
`php artisan architect:api-usage after.json app/Example.php`. It detects literal
construction, `::class` references and static calls, resolving namespaces and
class imports; it does not detect instance calls, dynamic names, Blade or
unselected files. Reports include file paths, hashes and symbol names, but not
source text; treat them as potentially sensitive. Files must be inside the
application root. Review results manually; these commands do not modify files.

To correlate API changes with literal references in explicitly selected host
files, run `php artisan architect:api-migration before.json after.json
app/Example.php`. This local, review-only report includes changed methods and
constructors with matching selected references; missing matches are not proof
of no usage. It does not inspect instance or dynamic calls, Blade or unselected
files, infer replacements, transmit host source, or rewrite application code.

Install `laravel/mcp:^0.8.2` in the host Laravel application (for example
`composer require --dev "laravel/mcp:^0.8.2"`). Enable the local stdio server
with `ARCHITECT_MCP_ENABLED=true php artisan mcp:start architect`; clear any
cached Laravel configuration first. PHP's DOM extension is needed for searching
the packaged documentation snapshot.

The server exposes feature, API, style and example discovery, registered controls, components,
application definition inspection, documentation search, diagnostics and
non-writing form/table scaffolds, plus an overview resource and implementation
prompt. See [the MCP guide](resources/mcp/docs/architect-mcp.html) for setup,
client configuration, tool details and limitations. Only connect trusted clients:
application discovery autoloads host classes and explicitly evaluating a
definition executes its factory. The server does not register a web endpoint.

## License

MIT. See [LICENSE](LICENSE).
