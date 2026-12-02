# Architect

[![PHP](https://img.shields.io/badge/PHP-8.3%2B-blue)](https://php.net)
[![Laravel](https://img.shields.io/badge/Laravel-13-red)](https://laravel.com)
[![License](https://img.shields.io/badge/license-MIT-green)](LICENSE)

A Laravel package for building data-rich admin interfaces with tables, forms, navigation, dashboards, stats, supersearch, and notifications — powered by Livewire 4.

## Requirements

- PHP 8.3+
- Laravel 13
- Livewire 4.3+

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

Install `laravel/mcp:^0.8.2` in the host Laravel application (for example
`composer require --dev "laravel/mcp:^0.8.2"`). Enable the local stdio server
with `ARCHITECT_MCP_ENABLED=true php artisan mcp:start architect`; clear any
cached Laravel configuration first. PHP's DOM extension is needed for searching
the packaged documentation snapshot.

The server exposes feature and API discovery, registered controls, components,
application definition inspection, documentation search, diagnostics and
non-writing form/table scaffolds, plus an overview resource and implementation
prompt. See [the MCP guide](resources/mcp/docs/architect-mcp.html) for setup,
client configuration, tool details and limitations. Only connect trusted clients:
application discovery autoloads host classes and explicitly evaluating a
definition executes its factory. The server does not register a web endpoint.

## License

MIT. See [LICENSE](LICENSE).
