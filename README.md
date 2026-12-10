# RedstonePanel

**Live:** [https://mine.zalospace.com](https://mine.zalospace.com)

A small, self-hosted control panel for the private **Minecraft Bedrock** server I run on a VPS to play with friends. It shows the state of the server and who plays, updates it to the latest Bedrock release with one click, switches its worlds, backs them up every day and restores them, and writes to the players in the chat.

It is also a portfolio project: a real (if tiny) production app built with the same stack and standards I use at work — Laravel, Inertia with SSR, Vue 3 + TypeScript and PrimeVue — with tests, static analysis, CI and AI-assisted development conventions.

> Status: in production at [mine.zalospace.com](https://mine.zalospace.com), deployed on every push. See the [roadmap](#roadmap).

**Tutorials** (in Spanish): how to build a smaller version of this panel, step by step, with its own example repository, [bedrock-panel](https://github.com/GonzaloGPF/bedrock-panel):

1. [Panel de Minecraft (1): el estado](https://zalospace.com/tutorials/es/minecraft_panel): the machine, the server as a systemd service, its log and its console, and a page with its status.
2. [Panel de Minecraft (2): copias y actualizaciones](https://zalospace.com/tutorials/es/minecraft_backups): backups while the world is played, and upgrades to the latest release.

## Features

**The server**

- **Public home page**: anybody sees what is not sensitive: whether the server is up, how many have played and are playing, the version and the latest one, the settings of the game, and the worlds (the current one marked). The users of the panel also see who the players are and how long they have played. Everything is deferred and polled.
- **Dashboard** (private): the status and, for the admins, a message to the players, the upgrade of the server, the numbers of this month (hours played, games, size of the current world), the hours each player played in each of the last 30 days and the worlds; at the end, the backups of the worlds.
- **Switch worlds and restore backups** (admins): a queued job stops the server, changes `level-name` (or puts the world of the backup in place, keeping the one it replaces in `bedrock-server.world.bak`), starts it and waits for it to answer; if it does not, everything is put back. Only one upgrade, switch or restore runs at a time, and each one is logged and shown while it runs.
- **World manager** (admins): create a world (a name and an optional seed: the server warns the players, restarts and generates it), import a `.mcworld` exported from Minecraft (added to the worlds without stopping the server), and move the worlds the server does not play to a trash outside its worlds, from where they can be restored for 30 days; every day the older ones are deleted for good.
- **Addons** (admins): upload a `.mcpack` or a `.mcaddon` (its packs are added to the library of the panel, outside the installation of the server, so an upgrade does not lose them) and choose, world by world, the ones it plays, with the ones they need. A world plays a pack with a copy in its own folder, as a `.mcworld` carries them, so its backups have them. Changing the addons of the current world restarts the server after warning the players, and puts everything back if it does not start; the rest of the worlds change without stopping it. Packs with scripts are flagged, as they can need the experiments of the world. A new version of a pack reaches the worlds that play it, and the deleted ones go to a trash for 30 days.
- **Players linked to the accounts of the panel** (admins): each user can have an Xbox gamertag (they can put their own in their profile), the permission they play with (visitor, member or operator) and a block in the game. The panel writes `allowlist.json` and `permissions.json` from them and makes the server read them again live (`allowlist reload`, `permission reload`); a blocked user is kicked out. The players of the log are linked to the user with their gamertag, and the admins can link the rest from the Players page. With **Only panel players** in the settings (`allow-list=true`), nobody else joins.
- **Daily backups**: every day at 04:00 the panel backs up the world the server plays (the others do not change), and keeps the last 3 of each world. While the server plays, it holds its saves (`save hold`), asks until they are ready (`save query`) and copies each file cut to the length the server tells, as Bedrock asks for a consistent backup; then it saves again (`save resume`). The admins can also back up now from the dashboard.
- **Logs** (admins): the last entries of the log of the server (starts, players, errors of packs) and of the panel (errors of the web and of the queue, with their traces), the newest first, with a search and a minimum level in the url, updated every few seconds. Only the end of each file is read.
- **Messages to the players** (admins): a line written from the dashboard reaches the chat of everybody connected (`say`), through the console of the server: handy to warn them before stopping it.
- **Activity chart**: the hours played in each of the last 12 months, by player for the users of the panel and all together for everybody else.
- **Players**: the log of the server is read every minute (only the new lines, surviving rotations) and every connection becomes a session: who has played, who is online and for how long. Players are known by their xuid, so a new gamertag is the same player. The log also gives the full version of the server (the ping only tells three parts).
- **Live status**: online / offline, since when, version, players connected and the name of the server. Bedrock's NetherNet transport no longer answers the classic RakNet ping, so the status comes from the machine itself: the systemd service has to be active and the log has to say the server started. Cached for a few seconds.
- **One-click upgrades**, in the dashboard (admins only; the home page only tells whether there is one): the latest release comes from the same endpoint the download page of minecraft.net uses, so nobody copies links by hand. A queued job downloads and checks it, stops the server, keeps the current installation as a backup, unzips the new one, carries the settings, allowlist, permissions and worlds over, starts it and waits for it to answer. If anything fails after the swap, the previous installation is put back. Every step is logged and shown on the page while it runs.

**Planned**

- **Audit log**: who did what, and when.

**Already in place (from my [Laravel + Inertia SSR + PrimeVue template](https://github.com/GonzaloGPF/laravel-inertia-ssr-primevue))**

- Authentication, profile, roles (admin / user) and users administration with a trash.
- A reusable **Filter System** that powers every listing (search, filters, sort and pagination in the url).
- Dashboard with deferred props, skeletons and accessible charts.
- Light / dark / system theme, English and Spanish.

## Architecture

```
 Browser ── HTTPS ──▶ RedstonePanel (Laravel + Inertia SSR)
                         │  queue / scheduler
                         ├── files ──────▶ log, worlds, server.properties, backups (same user, same machine)
                         ├── systemctl ──▶ is-active bedrock (status), and stop / start with sudo
                         ├── FIFO ───────▶ console of the server  (say)
                         └── HTTPS ──────▶ minecraft.net         (latest release, download)
```

The status comes from the machine of the server: `systemctl is-active` and the end of its log (`Starting Server`, `Version: …`, `Server started.`). `App\Interfaces\MinecraftServerInterface` has two implementations, chosen by `MINECRAFT_DRIVER`:

| Driver | Class | For |
| --- | --- | --- |
| `bedrock` | `BedrockServerService` | The real server, in the same machine as the panel (`MINECRAFT_HOST`:`MINECRAFT_PORT` is only the address shown to the users) |
| `fake` | `FakeServerService` | Tests, local development (Sail has no Bedrock server) and a public demo: believable data |

`ServerStatusService` caches the status for `MINECRAFT_STATUS_TTL` seconds (15), so the pages can poll it without asking the machine every time.

The panel never runs arbitrary shell input: every command is a fixed list of arguments, run without a shell by a queued job, and the only privileged ones (stopping and starting the service) are the two `sudo` allows.

## Stack

| | |
| --- | --- |
| Backend | PHP 8.4, Laravel 13, Sanctum, [EloquentFilter](https://github.com/Tucker-Eric/EloquentFilter), [Ziggy](https://github.com/tighten/ziggy) |
| Frontend | Inertia v3 (SSR), Vue 3, TypeScript, Pinia, [PrimeVue 4](https://primevue.org) (Aura theme), Tailwind CSS 4, [Chart.js](https://www.chartjs.org) (through the PrimeVue `Chart`), Vite 8 |
| i18n | `laravel-vue-i18n`: the Laravel `lang/` files (`es`, `en`) are shared with the frontend |
| Tests | Pest 5, with browser tests (Playwright) |
| Tooling | Laravel Pint, Larastan, ESLint, Prettier, Stylelint, vue-tsc, Husky + lint-staged, GitHub Actions |
| AI | Laravel Boost (guidelines, skills and MCP) and project rules in `.ai/rules` |

## Getting started

Docker is the only requirement.

```bash
# 1. Environment: .env.example uses the MySQL service of Sail
cp .env.example .env

# 2. PHP dependencies, without PHP installed on your machine
docker run --rm -u "$(id -u):$(id -g)" -v "$(pwd):/var/www/html" -w /var/www/html \
    laravelsail/php84-composer:latest composer install --ignore-platform-reqs

# 3. Services (app, MySQL, Redis, Mailpit and Meilisearch, which the app doesn't use yet)
vendor/bin/sail up -d

# 4. Application key, link to the files disk (the avatars are served from it), database and demo data
vendor/bin/sail composer setup

# 5. Frontend dependencies and dev server
vendor/bin/sail yarn install
vendor/bin/sail yarn dev
```

Every command runs through Sail, as the app lives in the containers. The seeders create an admin (`admin@mail.com`), a regular user (`test@mail.com`) and 30 random ones, all with the password `Secret123**`. Most of them get an avatar, picked from the 10 images of `public/images/avatar`; the regular user and about a quarter of the random ones have none, to see how that looks.

> `composer setup` runs `key:generate`, `storage:link` and `migrate --seed`, so run it once: it replaces the application key and `migrate --seed` truncates every table before seeding, and deletes the avatars of the previous seed from the files disk. Don't run it against data you want to keep.

### Dev server or build?

Laravel serves the assets from the Vite dev server when `public/hot` exists, and from `public/build` when it doesn't. The build is a snapshot: it doesn't know about your edits until you run `vendor/bin/sail yarn build` again. If you don't see a change in the browser, check that `yarn dev` is running, and that you are not looking at an old build.

## Commands

| | |
| --- | --- |
| `vendor/bin/sail artisan test --compact` | Whole suite: unit, feature and browser tests |
| `vendor/bin/sail artisan test --compact --parallel` | The same, in parallel processes: about 1.5 minutes instead of 4.5 |
| `vendor/bin/sail artisan test --compact tests/Feature tests/Unit` | Without the browser tests: seconds, for the day to day |
| `vendor/bin/sail bin pint` | PHP code style |
| `vendor/bin/sail composer analyse` | Static analysis of the PHP code (Larastan, level 7: `phpstan.neon`) |
| `vendor/bin/sail yarn eslint resources/js` | JS / TS / Vue lint |
| `vendor/bin/sail yarn prettier --check resources/js` | Frontend formatting |
| `vendor/bin/sail yarn stylelint 'resources/css/**/*'` | CSS lint |
| `vendor/bin/sail yarn vue-tsc --noEmit` | Type check |
| `vendor/bin/sail yarn build` | Type check, and client and SSR production builds |

The architecture tests (`tests/Unit/ArchTest.php`, plus `tests/Feature/ModelConventionsTest.php`, which looks at the schema) keep the conventions of the project: the Pest presets for PHP, security and Laravel, the models with a ulid and `created_by` only with `HasCreatedBy`, the enums backed by strings, the filters and services named as such... A new class that breaks one of them fails there.

The browser tests drive a headless Chromium from PHP and run inside Sail, which already has what Chromium needs. Run them against the production build too (move `public/hot` away and run `yarn build`) when you change frontend code: some failures only show there.

The dev server (`sail yarn dev`) writes `public/hot` and removes it when it stops. If it dies without stopping cleanly (the computer was turned off), the file stays behind, and the pages would ask for their assets to a server that is not there: the application ignores a hot file when nobody answers at its address, so the pages and the tests use the production build (run `yarn build` once to have it).

A Husky pre-commit hook runs lint-staged (Pint, ESLint and Stylelint on the staged files). GitHub Actions run the same checks, the tests with MySQL, and a production build smoke check on every push to `master` and every pull request.

## Project structure

```
app/
  Filters/             Model filters (EloquentFilter): Filter.php is the base one
  Http/Controllers/    Thin controllers, they render Inertia pages
  Policies/            Authorization rules
  Services/            FileService: saves and deletes the files of the models. DashboardService: the numbers of the dashboard
  Traits/IsFilterable  Filtering and pagination for the models
  Traits/HasFiles      Files (avatars...) for the models
lang/{en,es}/          Translations, shared with the frontend
resources/js/
  Pages/               Inertia pages, one folder per section
  Layouts/             Page layouts: BaseLayout, CardLayout and ShowLayout for the show pages
  Components/
    Core/              App* components: AppDataTable, AppFilters, AppModal, AppButtons...
    Inputs/            Form inputs (iText, iSelect, iSearch...), the only ones to use in forms
    Forms/             Forms of the pages, they use AppForm and the inputs
    Info/              Info components: they just display the values of an entity (UserInfo)
  composables/         useCrud, useDataTable, useFilterForm, useForm...
  config/              userColumns.ts, inputs.ts, buttons.ts... and filters/ (one file per entity)
.ai/rules/             Project rules for AI assistants, grouped by area
tests/{Unit,Feature,Browser}
```

## The Filter System

Every listing of entities, such as an admin table or a selector, goes through the **Filter System**. It is more than enough for listing entities: a specific endpoint for a listing is only created in very exceptional cases, when the filters cannot express it.

How a listing is built:

1. **Model.** Use the `IsFilterable` trait.
2. **Filter.** Create `App\Filters\{Model}Filter`, extending `Filter`. The base class already handles ranges (`min_x`, `max_x`), exclusions (`not_x`), enum columns, `sort=attribute|asc`, pagination (`page`, `per_page`), `ids`, `deleted` (just the soft deleted ones), `with` and more. Add model specific filters as methods named after the input, and declare the columns of the global search:

   ```php
   class UserFilter extends Filter
   {
       protected array $searchable = ['name', 'email', 'phone'];

       public function verified($value): Builder { /* ... */ }
   }
   ```

   A filter can also declare `protected array $privateColumns` (as `UserFilter` does with the email, phone, role...): the personal or secret columns that only the admins can filter or sort by. For everyone else the filters of those columns are ignored, however they come (a method named after the column, a range, an exclusion, an enum column, `sort`...), and the global search does not look into them.

3. **Controller.** `index` returns `$this->renderCollection('Users/UserIndex', User::class)`. The filtered and paginated `data` prop is only resolved when the table asks for it with a partial reload.
4. **Page.** Render an `AppDataTable` with its columns and filters:

   ```vue
   <AppDataTable
     ref="table"
     :src="route('users.index')"
     :columns="userColumns"
     :filters-data="userFilters"
     :header-actions="['create']"
     @action="onAction"
   />
   ```

   `useCrud('user')` gives the create / edit / delete flow (modal, confirmation and refresh) that the page connects to the table, and the `view` action, which opens the show page of the row (`Pages/Users/UserShow.vue`). That page keeps the user the backend gives in the `currentUser` of `stores/userStore.ts` and shows it with `UserInfo`, inside a `ShowLayout`: the layout every show page shares, a `CardLayout` with a back button to the list (`index-route`) and the content in its slot. See `resources/js/Pages/Users/UserIndex.vue`.

`AppFilters` shows a global search input (it looks into the `searchable` columns, every word has to match) and an *Advanced* toggle with one input per field of the entity's filters file (`config/filters/userFilters.ts`, one file per entity). Each field says which input to render (`text`, `select`, `auto`, `boolean`, `check`, `number`, `number_range`, `date`), plus its options or visibility. A range is a field with `range: true` (`{ name: 'age', input: 'number_range', range: true }`, or `input: 'date'`), sent as `min_age` and `max_age`. The filters, the sort, the page and the page size live in the url (`?search=ada&role[]=admin&sort=name|asc&page=2&perPage=25`): they can be shared, and the browser back button works.

A table can also expand its rows with `:details="UserInfo"` (an Info component, `details-prop` names the prop that receives the row, `item` by default): the column to expand them only exists when `details` is given.

The columns are sortable by the backend: click a header to sort ascending, again for descending, and a third time to remove the sort. A column that must not be sortable declares `without_sort: true` in `config/columns.ts`.

The users have a trash: soft deleted users are not listed, but the *Deleted* filter (`deleted=1`) lists just them, and their rows offer to restore them (`users.restore`) or to delete them for good, with their files (`users.force-delete`), after a confirmation. A user has to be in the trash to be deleted for good. They are not opened nor edited, as a deleted model is not bound in the routes: a route that has to find them says it with `->withTrashed()`.

## Files

Any model can own files with the `HasFiles` trait (and `HasFilesInterface`). The files are rows of the polymorphic `files` table that hold only the `path` and the `disk` where they were saved: the `url` is calculated, and the physical files live in the disk of `config('filesystems.files_disk')` (`FILES_DISK`: `public` locally, `s3` in production, and a temporary folder in the tests). With the `public` disk, run `vendor/bin/sail artisan storage:link` once.

The model declares its collections of files, and the `FileService` (which the trait reaches) saves them, replaces them and deletes them, physical files included:

```php
class User extends Authenticatable implements HasFilesInterface
{
    use HasFiles;

    public function fileCollections(): array
    {
        return ['avatar' => ['single' => true, 'mimes' => ['jpg', 'jpeg', 'png', 'webp'], 'max' => 2048]];
    }

    public function avatar(): MorphOne
    {
        return $this->fileOf('avatar');
    }
}

$user->saveFile($request->file('avatar'), 'avatar'); // saves it, or replaces the previous one of a single file collection
$user->deleteFile('avatar');
$request->validate(['avatar' => User::fileRules('avatar')]); // the rules come from the collection
```

Each file records who saved it (`created_by`, through the `HasCreatedBy` trait: it stays empty when nobody is logged, as in the seeds). The files of a model are deleted with it (a soft deleted model keeps them until it is force deleted). `$user->syncFile('avatar', $upload, $remove)` is what the forms use (saves the upload, or deletes the file when asked). The user's avatar is chosen in the users form and in the profile with the `iImage` input and shown with `AppAvatar`, which falls back to the initials of the name. As a file cannot go in a PUT request, a form that uploads a file to an update sends a POST with `_method: 'put'`.

The avatars of the seeds are the "Lorelei" style of [DiceBear](https://www.dicebear.com) (by Lisa Wischofsky, [CC0](https://creativecommons.org/publicdomain/zero/1.0/)), downloaded once to `public/images/avatar/avatar-01.png` to `avatar-10.png`, so seeding makes no requests. Each seeded user gets its own copy of the image in the files disk (`User::factory()->withAvatar()`). To make them again: `https://api.dicebear.com/9.x/lorelei/png?seed={seed}&size=256&backgroundColor=b6e3f4,c0aede,d1d4f9,ffd5dc,ffdfbf` with the seeds `ada grace linus margaret alan katherine dennis barbara tim hedy`, in that order.

## Dashboard

`/dashboard` is where everybody lands after logging in, but only the admins get the statistics (and the `Dashboard` option of their menu): a row of `AppStatCard` and charts. `DashboardController` gives them as Inertia deferred props, in groups (`stats`, `charts`): the page is shown right away, with pulsing skeletons, and each group arrives on its own. Statistics are aggregates, not a listing of entities, so they do not go through the Filter System. To add one, add a method to `DashboardService`, a deferred prop to the controller and its card or chart to `DashboardPage.vue`.

Every chart goes through `AppChart`, so they all have the same structure: a card with its title, a skeleton while the data loads, a message when there is no data, and the values as a text for screen readers (in the `aria-label` of the canvas). There are only three kinds, the `type`: `line`, `bar` and `pie`. The data is always `labels` and `series` (`{ label, data }`; a pie takes the first one, its values are the slices), and `objects/Charts.ts` builds what Chart.js needs from them. The charts are drawn on a canvas, so they cannot read CSS variables: `useChartTheme` resolves the colors of the PrimeVue theme (light or dark, as the system says), and a palette for the series, for them. The three template cards (`Label 1` to `3`) show a random number until there is data for them.

## Theme

The theme is light, dark, or the one of the system (the default, which it follows when it changes), and the button next to the user menu (`TopMenuTheme`) chooses it. The choice is kept in the browser (`localStorage`), by the `useTheme` store. The dark theme is the `app-dark` class of the `html` element, and everything follows it: PrimeVue (`darkModeSelector: '.app-dark'`), the `dark:` variant of Tailwind (a `@custom-variant` in `app.css`) and the charts, which read the colors of the theme through `useChartTheme`. A script in the head of `app.blade.php` sets the class before the page is painted, so it does not flash: if the key of the storage or the class changes, it has to change there too.

## Language

The language is chosen with the button of the top menu (`TopMenuLanguage`), by whoever it is, logged or not. The `language.update` route keeps it in the session and, for a user, in their profile (`users.language`), and the page changes at once, as the translations are loaded by the client. `HandleInertiaRequests` applies it to every request: the language of the profile of the user, or, if they are not logged, the one of the session, or else the one of the application (`APP_LOCALE`). The ones who register get the language that was in use, not the default one of the table.

## Ids

The models have a **ulid** as their primary key, named `id` as always: it can be exposed in the urls, the props and the filters, but nobody can count or walk through the records, as it happens with the sequential numbers. It is sortable by creation date, so the lists keep showing the newest first.

- A table declares it with `$table->ulid('id')->primary()` and the foreign keys to it with `foreignUlid()` (`ulidMorphs()` for the polymorphic ones). The model uses `HasUlids`.
- `route('users.show', $user)` and the route bindings use it (`/admin/users/01kdrxgzd049frv51hjbnbjv58`). Anything that is not a ulid is a 404.
- The files of a model are saved in a folder named after its id (`users/{id}/avatar`).

This is not an access control: every endpoint still goes through its policy.

## Conventions

- Forms use the components of `Components/Inputs` and `AppForm`.
- Texts are translated: add them to `lang/en` and `lang/es`.
- No third party is asked for anything: the fonts (Figtree and Material Symbols) are served from `public/fonts`, declared in `resources/css/fonts.css`. `tests/Browser/FontsTest.php` fails if a page asks another origin.
- Use named routes (`route('users.index')`).
- Add tests with every change, and verify the frontend with browser tests.

## AI assistants

The project is prepared for AI coding assistants with [Laravel Boost](https://laravel.com/docs/boost):

- `CLAUDE.md` and `AGENTS.md` hold the Boost guidelines. They are generated: `composer dump-autoload` refreshes them.
- `.ai/rules/index.md` maps file globs to the project rules (the Filter System, the Vue pitfalls, how to verify the UI with browser tests...). Assistants read it before planning or editing. Rules are recorded with Boost's `record-rule` tool, and they are committed.
- `.mcp.json` starts the Boost MCP server through Sail.

## Roadmap

- [x] Admin foundation: auth, users, roles, dashboard, i18n, theme
- [x] RedstonePanel branding
- [x] Logo, favicon and animated status mark
- [x] Server status widget (Bedrock ping) and polling
- [x] Public home page: status, versions, game settings and worlds
- [x] Latest version check and upgrade job with live log
- [x] Players who have played, from the log of the server, and the backups
- [x] Activity chart: hours played per month, by player
- [x] World backups, restore and switch
- [x] In-game messages
- [x] Server settings, and creating, importing and trashing worlds
- [x] Players linked to the accounts of the panel: allowlist, permissions and blocking
- [x] Addons
- [ ] Audit log
- [x] Deployment to the VPS, with automatic deploys from GitHub Actions (see [Deployment](#deployment))

## Deployment

The panel lives in the same VPS as the Bedrock server and runs as its user (`minecraft`), so it reads the worlds, the log and `server.properties` directly, with no SSH. The VPS uses [CloudPanel](https://www.cloudpanel.io), where that is the PHP site `mine.zalospace.com`, whose user is `minecraft`:

```
/home/minecraft/
├── htdocs/mine.zalospace.com/   RedstonePanel (the root of the site is public/)
├── bedrock-server/              The server: it stays where it is, outside the app
├── bedrock-server.bak/          The previous installation, kept by every upgrade
├── backups/                     The backups of the worlds, made by the panel
├── worlds-trash/                The worlds deleted from the panel, for 30 days
└── logs/bedrock.log             The output of the server
```

The server and its backups never go inside the app: a deploy must not touch them, and the server keeps running whatever happens to the panel. The upgrade replaces the old `minecraft-upgrade.sh`, and the daily backup the old `minecraft_backup.sh` (and its cron in CloudPanel, which has to be removed), so no script is carried into the app either: their steps are `BedrockUpgradeService` and `BedrockOperationService`, tested. The backups of the old script have the whole path of the world inside, and the ones of the panel only its folder: both can be restored.

### The server

The service writes the output of the server to a file of its user (the journal is not readable by `minecraft`, and it keeps a few days only), and the user can stop and start it without a password. In `/etc/systemd/system/bedrock.service`:

```ini
[Service]
Type=simple
StandardOutput=append:/home/minecraft/logs/bedrock.log
StandardError=inherit
```

`sudo -l -U minecraft` has to list `/usr/bin/systemctl start bedrock, /usr/bin/systemctl stop bedrock` with `NOPASSWD`. Since Bedrock 1.26, `server.properties` needs `transport=nethernet`.

The console of the server (to write to the players) is its standard input: systemd gives it a FIFO that the panel writes in (`MINECRAFT_CONSOLE_PATH`, `/run/bedrock.stdin` by default). In `/etc/systemd/system/bedrock.socket`:

```ini
[Unit]
PartOf=bedrock.service

[Socket]
ListenFIFO=/run/bedrock.stdin
SocketUser=minecraft
SocketGroup=minecraft
SocketMode=0600
RemoveOnStop=true
```

And in `bedrock.service`, `Requires=bedrock.socket` and `After=bedrock.socket` in `[Unit]`, and `Sockets=bedrock.socket` and `StandardInput=socket` in `[Service]` (`StandardOutput` stays the log). Then `systemctl daemon-reload && systemctl restart bedrock`.

### First install

1. **The site**. In CloudPanel, `mine.zalospace.com` was created as a static site, because it was made for the user of the server before there was a panel. CloudPanel cannot turn it into a PHP site, and deleting it deletes its user and its home (the server and its worlds), so it is given PHP by hand:
   - A PHP-FPM 8.4 pool that runs as `minecraft`, in `/etc/php/8.4/fpm/pool.d/mine.zalospace.com.conf` (a copy of the pools CloudPanel makes, with `user = minecraft` and `listen = 127.0.0.1:19002`), and `systemctl reload php8.4-fpm`.
   - The vhost of the site (the Vhost tab of CloudPanel) with `root .../public`, `try_files $uri $uri/ /index.php?$query_string`, and the `.php` files passed to `fastcgi_pass 127.0.0.1:19002`.
   - A MySQL database and its user, made with the master credentials (`clpctl db:show:master-credentials`).
   - An `A` record of `mine.zalospace.com` to the IP of the VPS, and then a Let's Encrypt certificate (the SSL/TLS tab).

   The PHP of the command line is 8.2: as `minecraft`, `alias php='php8.4'` and `alias composer='php8.4 /usr/local/bin/composer'` in `~/.bashrc`. Node comes from [nvm](https://github.com/nvm-sh/nvm) (`nvm install 24 && corepack enable`).
2. **The code**, as `minecraft`, in the folder of the site (it has to be empty):

   ```bash
   cd ~/htdocs/mine.zalospace.com
   git clone https://github.com/GonzaloGPF/redstone-panel.git .
   cp .env.example .env    # then edit it, see below
   composer deploy         # dependencies, build, migrations, caches
   php artisan key:generate --force
   php artisan storage:link
   php artisan optimize
   php artisan user:create --admin
   ```

3. **The `.env`** of production differs from `.env.example` in:

   ```dotenv
   APP_ENV=production
   APP_DEBUG=false
   APP_URL=https://mine.zalospace.com
   APP_LOCALE=es
   REGISTRATION_ENABLED=false          # The accounts are made with php artisan user:create
   DB_HOST=127.0.0.1                   # And the database of CloudPanel
   MINECRAFT_DRIVER=bedrock
   MINECRAFT_HOST=mine.zalospace.com   # Only the address shown to the users
   ```

4. **Background processes**: the scheduler reads the log every minute (a cron job of the site in CloudPanel), and two services, as root, keep the queue worker (the upgrades) and the SSR server running:

   ```
   * * * * * php8.4 /home/minecraft/htdocs/mine.zalospace.com/artisan schedule:run >> /dev/null 2>&1
   ```

   ```ini
   # /etc/systemd/system/redstone-queue.service
   [Unit]
   Description=RedstonePanel queue worker
   After=network.target mysql.service

   [Service]
   User=minecraft
   Group=minecraft
   WorkingDirectory=/home/minecraft/htdocs/mine.zalospace.com
   ExecStart=/usr/bin/php8.4 artisan queue:work --timeout=900 --tries=1
   Restart=always

   [Install]
   WantedBy=multi-user.target
   ```

   `redstone-ssr.service` is the same with `ExecStart=/usr/bin/php8.4 artisan inertia:start-ssr` and the `PATH` of the Node of nvm (`Environment=PATH=/home/minecraft/.nvm/versions/node/v24.23.0/bin:/usr/local/bin:/usr/bin:/bin`, to update when Node is). Then `systemctl daemon-reload && systemctl enable --now redstone-queue redstone-ssr`.

### Players and the allowlist

The panel owns `allowlist.json` and `permissions.json` of the server: it rewrites them whenever a user changes, so entries added by hand to the allowlist are lost (the permissions of xuids the panel has never seen are kept). Before turning on **Only panel players**, give every friend a gamertag in the panel (or link their player from the Players page) and run, once:

```bash
php artisan minecraft:sync-players
```

### Importing worlds

A `.mcworld` is uploaded to the panel, so PHP and nginx must take files as large as `MINECRAFT_IMPORT_MAX` (512 MB by default). In the pool of the site (`/etc/php/8.4/fpm/pool.d/mine.zalospace.com.conf`):

```ini
php_admin_value[upload_max_filesize] = 512M
php_admin_value[post_max_size] = 520M
```

and in the vhost of the site in CloudPanel, inside `server { }`: `client_max_body_size 520M;`. Then `systemctl reload php8.4-fpm nginx`. The upload waits in `storage/app/private/world-imports` until the queue unpacks it with `unzip`.

### Addons

The library of addons is `/home/minecraft/addons` (`MINECRAFT_ADDONS_PATH`) and its trash `/home/minecraft/addons-trash` (`MINECRAFT_ADDONS_TRASH_PATH`): the panel creates them. The uploads take the same limits as the worlds (see above) and wait in `storage/app/private/world-imports` too.

A behavior pack with scripts can need the experiments of the world (Beta APIs), which live in its `level.dat`: the panel does not touch them, so turn them on when creating the world in the game and import it.

### Deploying a new version

Every push to `master` deploys itself: the workflow **Run Tests & Deploy** runs the tests and, when they pass, connects to the VPS with a key of its own and runs `deploy.sh` there. By hand, as `minecraft` in the folder of the site, it is the same command:

```bash
git fetch -q origin master && PHP_BIN=php8.4 bash <(git show origin/master:deploy.sh)
```

`deploy.sh` runs from `origin/master` (so it is always the one of the commit being deployed) and waits for another deploy on the way. It checks PHP, Node, yarn and Composer first, without touching the site; then it puts the site in maintenance mode, resets the code to `origin/master`, runs `composer deploy` (production dependencies, client and SSR builds, migrations, caches, and a restart of the queue worker and the SSR server, which systemd starts again) and brings the site back. If a step fails, the site stays in maintenance mode, to fix the cause and deploy again.

The key of GitHub can only start that deploy. It is a key made for it (`ssh-keygen -t ed25519 -C github-actions@redstone-panel`), whose public part is pinned to the command in `/home/minecraft/.ssh/authorized_keys`:

```
command="exec bash -c 'cd ~/htdocs/mine.zalospace.com && git fetch -q origin master && PHP_BIN=php8.4 bash <(git show origin/master:deploy.sh)'",restrict ssh-ed25519 AAAA... github-actions@redstone-panel
```

The repository has the private key as the secret `DEPLOY_SSH_KEY`, and the variables `DEPLOY_HOST`, `DEPLOY_USER` (`minecraft`) and `DEPLOY_KNOWN_HOSTS` (the line of `ssh-keyscan -t ed25519` of the host, checked against `ssh-keygen -lf /etc/ssh/ssh_host_ed25519_key.pub` in the VPS).

## Disclaimer

RedstonePanel is a personal project, not an official Minecraft product, and it is not approved by or associated with Mojang or Microsoft.

## License

The project is open-sourced software licensed under the [MIT license](https://opensource.org/licenses/MIT).
