# Changelog

All notable changes to this project are documented here. The project uses
[Semantic Versioning](https://semver.org/). Every version that changes the
database schema adds `sql/updates/{mysql,postgresql}/<version>.sql`.

## [Unreleased]

## [0.4.2] - 2026-12-29

### Changed
- **Event page**: "Add to my calendar" is at the top of the card, at the end of the title's row (the right; the
  left in right-to-left languages), as on the cards of the list; its menu opens under that end. On phones and
  tablets it is under the title. "Open in Outlook" and "Back to the calendar" stay under the details. Template
  overrides of `event/default.php` keep the button in the row under the details.
- **Event page**: the "All day" tag is at the end of the date's row, under the button (it followed the date).
  On phones and tablets it stays after the date.

## [0.4.1] - 2026-12-28

### Changed
- **The extension is now called M365 Integration** (was *Microsoft 365 Integration*): the package's name in the
  extension list and on the update screen, the component's entry in the Components menu, its page titles, the
  menu item type and the User Actions Log. Only the displayed name changes; `pkg_m365integration`,
  `com_m365integration`, the database tables, URLs and options stay as they are.
- **Calendar page buttons** ("Previous month", "Next month", "Add to my calendar", "Subscribe", the List/Month
  switch) are as large as the buttons of the event page: 48px high with 15px text for round buttons (they were
  40px with 14px text). Classic buttons keep their small size.
- **Event cards**: slightly larger text. Title 20px (was 18px), date 16px (was 15px), location and calendar 15px
  (was 14px), tags 14px (was 13px); the month's name above the list is 24px in the Classic design (was 22px).

## [0.4.0] - 2026-12-28

### Added
- **Designs**: Options → Display has a **Design** for the calendar and the event page (*Classic*, *Soft cards*,
  *Minimal lines*, *Bold blocks*) and a look for each part that can differ from it: **Buttons**, **Event cards**,
  **Filter box** and **Month view**.
- **Second colour** (Options → Display): used beside the accent colour for the main button of the event page,
  category tags, the month on the date tile and today in the month view. Text on both colours is chosen for contrast.
- **Date tile** on event cards and on the event page (day and month), in every card design but *Classic*.
- CSS variables `--m365integration-…` for radius, shadows, buttons, tags, date tile, filter box and month grid, so
  a template changes single values without overriding rules.

### Changed
- **Buttons are round** after the update: without saved options the page is *Classic* with *Round* buttons (round
  ends, 48px high, filled with the accent colour under the pointer). Set Buttons to *Classic* for the look before.
- **Add to my calendar** on the event page is a filled main button.
- The stylesheet no longer depends on the template's Bootstrap utility classes: cards, tags, menus and the subscribe
  panel use the extension's own classes with fixed sizes, so a template cannot change their font sizes.
- Markup of `event_card.php`, `add_to_calendar.php`, `subscribe.php`, `calendar/default.php`,
  `calendar/default_list.php` and `event/default.php` changed (own classes, date tile, design classes on the
  wrapper). **Template overrides** of these files keep the old markup and should be copied again.

## [0.3.4] - 2026-12-27

### Changed
- **Filter box**: with four fields or fewer, the fields are on one row (they were always split over two
  rows). Five or more fields keep two even rows; on narrow layouts and phones the fields wrap as before.

## [0.3.3] - 2026-12-27

### Changed
- **The list opens on the current month.** Above the list are **Previous month** and **Next month** for past
  and future events, the name of the month, and **This month** to come back. The month reached is remembered
  like the filters, so page numbers and filters stay in it. A month without events says so by name.
- **Month and Year fields** show the month on screen and jump to any other; "All months" lists a whole year
  and "All years" everything. A search or filter looks in the period shown and offers **Search all dates**.
- New menu item option **Display → The list opens on**: *This month* (default) or *All events* (the
  behaviour up to 0.3.2).
- The month view uses the same Previous / Next month buttons, in the accent colour, and keeps its month
  when a filter changes.
- Where a menu item shows the From / To fields, a typed range replaces the month until a month is chosen again.

### Removed
- The **Sort by** field of the filter box and its menu item switch ("Sorting"). The list keeps the order
  set in the menu item ("Sort order").

### Fixed
- Choosing "All months" and "All years" when every other field was empty did nothing: Joomla redirects an
  address whose values are all empty to the plain page.

### Upgrade notes
- Template overrides of `filter_bar.php`, `calendar/default_list.php` and `calendar/default_month.php` keep
  working but do not show the new buttons; copy the new files (and the new layout `period_nav.php`) to get them.

## [0.3.2] - 2026-12-27

### Changed
- **Event page redesigned.** Title, details and buttons now have fixed sizes of their own, so the page looks
  the same on every template; the details are an aligned list of labels and values (the label is above its
  value on phones), with the calendar's colour as a stripe on the card as in the event list.
- **Event page**: "Back to the calendar" is a button like the other two (with an arrow that follows the
  reading direction), "Open in Outlook" uses the accent colour, and the "Add to my calendar" menu opens over
  the page instead of pushing the other buttons aside.
- A template override of `event/default.php` keeps its own markup; copy the new file again to get the new design.

### Fixed
- Event page: the details ("When", "Where", "Calendar", "Categories") were shown much larger than the rest
  of the page on templates that give Bootstrap's spacing classes (`.mb-0`) a font size.

## [0.3.1] - 2026-12-27

### Changed
- **Filter box**: new **Month** and **Year** fields. In the list they limit the events to that period (a
  month without a year is that month of the current year); in the month view they move the grid, and
  Previous / Next month keep them in step. The Year field offers the years of the stored events.
- **From / To** and **Sort by** are now hidden unless the menu item switches them on ("Date range
  (From / To)" and "Sorting" in the menu item's filter settings). A menu item saved with them shown
  keeps showing them until you switch them off.
- The repository is now `aboarken/joomla-m365integration`; the update server address in the package and
  all links use the new name. Sites on 0.3.0 or older reach the old address through GitHub's redirect.

## [0.3.0] - 2026-12-27

### Changed
- **The extension is now called Microsoft 365 Integration.** Package `pkg_m365integration`, component
  `com_m365integration`, task plugin `plg_task_m365integrationsync`, tables `#__m365integration_*`, permission
  and task routine `m365integration.sync`, CSS classes `m365integration-…`. The library `lib_m365graph` keeps its name.
- **Migration from Microsoft 365 Calendar** (`pkg_m365calendar`, up to 0.2.3): installing the new package, or
  updating through Joomla's update screen, takes over calendars, events, sync state, personal feed links,
  options (the stored client secret stays valid), permissions, Calendar menu items and scheduled tasks, and
  removes the old component, plugin and package. See the README for what to check by hand (template
  overrides, addresses containing `option=com_m365calendar`).
- The update server file is now `updates/pkg_m365integration.xml`; `updates/pkg_m365calendar.xml` stays and
  offers the new package to sites that still run the old one.

### Fixed
- On a site with several Calendar menu items, links to events on the page of one menu item pointed to the
  first Calendar menu item instead.

## [0.2.3] - 2026-12-27

### Changed
- **Sync → Days back** can now be up to 3650 (about 10 years; was 730).
  Microsoft Graph accepts at most 1825 days per request, so a long window is
  fetched in pieces of two years. The default (30 days) is unchanged.
- **Filter box**: the fields are laid out on two even rows when the box is
  wide enough; on narrower layouts and phones they wrap.
- **List / Month** is now a "View" field in the filter box. The separate
  List / Month buttons are only shown when the filter box is hidden.
- **Filter box without buttons**: a field is applied as soon as it changes
  (Enter applies a text field at once). A "Clear filters" link appears only
  while a filter is set. Without JavaScript a Filter button is shown.
- **Event list**: location, type of event ("All day"), categories and
  calendar name are on one line, beside each other.
- **Event list**: the "Add to my calendar" button is at the right of each
  event (below the details on small screens), and its menu opens over the
  list instead of pushing the following events down.

- **Colours follow the template.** Outline buttons ("Add to my calendar",
  List/Month), page numbers and calendars without a colour of their own now
  use the colour the template gives its primary buttons, instead of
  Bootstrap's default blue. Templates that restyle `.btn-primary` without
  changing the Bootstrap variables (for example Helix Ultimate) are covered:
  a small script (`site.js`) reads the colour in the browser. New option
  **Display → Accent colour** sets it explicitly instead.

### Fixed
- "All day" and category badges were unreadable on templates that restyle
  `.bg-info` / `.bg-secondary` (dark text on a dark background). They are
  now neutral and independent of the template.
- Page numbers were stretched across the whole page on templates with their
  own `.pagination` rules.
- Select boxes had no arrow on templates that remove Bootstrap's.

### Removed
- The visitor filter "Type" (all-day / timed) and its menu item switch. The
  menu item's preset "Event type" is unchanged. Template overrides of
  `filter_bar.php` that still send `filter_type` are ignored.

## [0.2.2] - 2026-12-26

Fixes from a full audit (security review, logic review, hands-on tests).

### Added
- Option **Sync → "Hide calendars not synced for (hours)"**. A failed sync
  keeps the stored events online, also after access to a mailbox was withdrawn
  in Microsoft 365. With this option a calendar whose last successful sync is
  too old is hidden from pages and feeds until a sync succeeds again.
  Default 0 = never hide (as before).

### Fixed
- **Sync could empty a calendar.** A "200 OK" answer that is not a Graph
  result (an HTML page from a proxy or firewall, an empty or cut-off body)
  was read as "no events", so all local events of that calendar were
  deleted and the sync reported success. Such an answer is now an error and
  the stored events are kept. "Test connection" no longer reports success
  for it either.
- **Month view** did not show an event on days more than 62 days after its
  start (a term or holiday period lasting several months).
- **Category filter list** showed category names of events that the menu
  item's preset filters (keyword, location, date, type) exclude.
- **Public pages and feeds with array parameters** (`filter_search[]=x`,
  `list_sort[]=x`, `month[]=x`, `token[]=x`): PHP warnings, and an error page
  for `month[]` and `token[]`. They now count as "not given".
- A calendar deleted, unpublished or pointed at another mailbox **while it
  was being synced** got the fetched events written back (events of the old
  mailbox, or rows for a calendar that no longer exists).
- A sync that lost its lock to another run (one calendar slower than the
  lock duration) carried on next to it; it now stops.
- Two categories on one event that differ only by accent ("Cafe", "Café")
  made every sync of that calendar fail on MySQL/MariaDB.
- A "to" date included all-day events of the following day in time zones
  whose clocks change at midnight (for example Africa/Cairo).
- An unreadable key or certificate file during a long sync ended the run
  with an error page instead of a recorded failure.
- Feeds kept serving the previous result for up to 15 minutes after a menu
  item's preset filters were changed.
- Administrator → Events: sorting by "time" or "category" through the URL
  gave an error page; "Upcoming/Past" compared all-day events with UTC; the
  order of events with equal values was not stable (also for the site's
  "title" order), so paging could repeat or skip events.
- Web Services API: saving the component options with client secret
  authentication on was always refused.

### Security
- A new personal feed token waits in the session for at most two minutes
  to be shown, instead of until the user's next visit.
- The HTTP transport's header and body parameters (bearer token, client
  secret, client assertion) are marked `#[\SensitiveParameter]`, so they
  cannot appear in a stack trace.

## [0.2.1] - 2026-12-24

### Changed
- The "Access denied" (HTTP 403) message after **Sync now** / **Test
  connection** now names the Exchange Online PowerShell command to run and
  what its result means, instead of only saying to check the management
  scope and role assignment.
- README: new section "Access denied for a mailbox" with the command for each
  check (service principal, management scope, role assignment) and the fix
  for each result.

## [0.2.0] - 2026-12-24

Client secret authentication as an alternative to the certificate.

### Added
- **Options → Connection → Authentication**: choose *Certificate* (still the
  default and the recommended method) or *Client secret*. Existing sites keep
  using their certificate; nothing changes until the setting is changed.
- The client secret is encrypted before it is stored (AES-256-GCM, key derived
  from the site's `$secret`), is never shown again after saving, is never
  logged, and is deleted when the method is switched back to a certificate.
  A pasted Secret ID (a GUID) is refused, with a message that says to copy the
  Value instead.
- README: "Client secret" section with the trade-offs against a certificate.

### Security
- A user with "Configure Options Only" but without Super User rights who saved
  the Options **wiped the connection settings** (tenant, client ID and paths),
  which stopped the sync until a Super User entered them again. Joomla leaves
  fields that are missing from the request out of the saved options and does
  not filter empty ones. The connection fields now always put the stored
  value back for such a user, and a request that leaves them out is refused.
  Default Joomla permissions give "Configure Options Only" to Super Users
  only, so this needed a site that had granted it to another group.

## [0.1.3] - 2026-12-24

Second audit, with an independent code review, plus PHP 8.5 and 8.6.

### Security
- The calendar page could be opened without a Calendar menu item through
  `task=feed.display` (or any unknown `feed.*` task). The menu item's preset
  filters (calendars, categories, keyword, dates) were then not applied, so a
  visitor could list every event of every published calendar **that their
  access level already allowed**. Access levels and unpublished calendars were
  always respected. The feed controller now answers "not found" and the list
  model refuses to work without a Calendar menu item.
- Calendar titles and Microsoft's request-id are escaped in the messages of
  **Sync now** and **Test connection**.
- When a calendar is pointed at another mailbox or calendar ID, the events of
  the old source are removed at once instead of staying visible until the next
  successful sync.

### Fixed
- Personal feed links did not work for menu items that guests cannot see (for
  example *Registered*): Joomla redirected the calendar app to the login page.
  Such pages now give out a link that is not below the protected page (see the
  README). Links of pages that guests can see are unchanged. A public link is
  no longer offered on a page guests cannot see.
- All-day events were compared with date filters as if they started at
  midnight UTC. On sites not in UTC they could appear one day outside a
  "from"/"to" date, stay "upcoming" for hours after they ended, or vanish
  hours early; the same applied to the month view and the feed window. They
  are now compared with the local date.
- A "to" date on a day with a clock change lost (or gained) an hour.
- MySQL/MariaDB: an event with two categories that differ only in case (for
  example "Team" and "team") made the whole calendar fail to sync.

### Added
- PHP 8.6: unit tests run on PHP 8.1–8.6; the integration test also runs on
  PHP 8.5 and 8.6 (Joomla 5.4.12 and 6.2.2, MySQL and PostgreSQL). No change to
  the extension's code was needed. Joomla itself still logs deprecation
  notices on PHP 8.6; the test tolerates those and fails on any from this
  extension.
- Integration test: checks for the points above, an upgrade from 0.1.2, and
  the newest Joomla releases (5.4.12, 6.2.2).

## [0.1.2] - 2026-11-24

Fixes found by installing the package on real Joomla sites (Joomla 5.0.0, 5.2, 5.4
and 6.2; MariaDB and PostgreSQL). **0.1.0 and 0.1.1 could not save calendars or
store synced events; update to this version.**

### Fixed
- Calendars could not be saved: the calendar ID field used Joomla's `regex` rule
  with the wrong attribute (and that rule only exists since Joomla 5.1). It now
  uses the extension's own rule.
- Synced events could not be stored: a bound query variable was reused after the
  database driver had changed its type, which fails under `strict_types`.
- Switching **Allow in feeds** off, or changing a calendar's access level or
  state, did not clear cached feeds (the wrong cache folder was cleaned), so
  a calendar could stay in a feed for up to 15 minutes.
- "Download .ics" links, and all links with SEF switched off, were HTML-escaped
  twice and did not work.
- Calendar create/edit/delete were not recorded in the User Actions Log: the
  component is now added to the log's "Events To Log" on install and when
  updating from 0.1.0/0.1.1, and removed on uninstall.
- A cached public feed could be poisoned through a forged `Host` header; the
  host is now part of the cache key.
- PHP warnings from OpenSSL when a file that is not a certificate or key was
  validated.
- The Options page title was an untranslated language key.

### Changed
- "Test connection" and "Sync now" show the HTTP status, Microsoft's error code
  (e.g. `AADSTS700016`) and the request-id when authentication fails.
- Feed rate limiting uses Joomla's proxy-aware client address (the "Behind Load
  Balancer" setting).
- The personal feed cache key includes the user's access levels, so group
  changes apply at once.
- Clearer wording for the personal link ("fingerprint (hash)", not "encrypted").

### Added
- Integration test (`tests/Integration/`) that installs Joomla and the package
  and tests them on MySQL and PostgreSQL, including upgrade and uninstall; run
  in CI on Joomla 5.0.0, 5.4.11 and 6.2.1.
- Unit tests for certificate/key validation.

## [0.1.1] - 2026-11-24

Published as a normal (latest) release; 0.1.0 was published as a pre-release. The extension code is unchanged from 0.1.0.

### Changed
- Release workflow: releases are published as normal releases marked as latest, not as pre-releases.
- CI: PHPStan also runs against Joomla 5.4.11, the latest 5.x release (alongside 5.2.6 and 6.2.1).

## [0.1.0] - 2026-11-24

First public release. Not yet tested on a live Joomla site.

### Added
- `pkg_m365calendar` installing, in order: `lib_m365graph`, `com_m365calendar`,
  `plg_task_m365calendarsync`; requirement checks (Joomla 5+, PHP 8.1+, openssl),
  task plugin enabled on install, full data removal on uninstall, update server.
- `lib_m365graph`: certificate client assertion (RS256, `x5t#S256`), token request,
  Graph client with paging, bounded `Retry-After` handling and error mapping.
- `com_m365calendar`:
  - Connection options (restricted to `core.admin`) with file path validation.
  - Calendars (CRUD, access level, colour, "Allow in feeds", batch access).
  - Read-only Events view with sync status, "Sync now" and "Test connection".
  - Personal feed links view with revoke.
  - SyncService with a database lock, per-calendar status and logging.
  - One "Calendar" menu item type with list and month display, preset and
    visitor filters, event detail pages, SEF router, JSON-LD.
  - Subscription feeds (public or personal), single-event `.ics` downloads and
    Outlook / Google "Add to my calendar" links.
- `plg_task_m365calendarsync`: "Sync Microsoft 365 calendars" routine (`m365calendar.sync`).
- GitHub Actions: PHPUnit on PHP 8.1–8.5, PHPStan (level 6) against Joomla 5.2.6 and 6.2.1, PHP_CodeSniffer, and a package build.
- Release workflow: pushing a tag `v<version>` builds the package and publishes it as a GitHub release.
- Joomla 6 support for the task plugin's constructor (Joomla 5 still gets the dispatcher it requires).

[0.4.2]: https://github.com/aboarken/joomla-m365integration/releases/tag/v0.4.2
[0.4.1]: https://github.com/aboarken/joomla-m365integration/releases/tag/v0.4.1
[0.4.0]: https://github.com/aboarken/joomla-m365integration/releases/tag/v0.4.0
[0.3.4]: https://github.com/aboarken/joomla-m365integration/releases/tag/v0.3.4
[0.3.3]: https://github.com/aboarken/joomla-m365integration/releases/tag/v0.3.3
[0.3.2]: https://github.com/aboarken/joomla-m365integration/releases/tag/v0.3.2
[0.3.1]: https://github.com/aboarken/joomla-m365integration/releases/tag/v0.3.1
[0.3.0]: https://github.com/aboarken/joomla-m365integration/releases/tag/v0.3.0
[0.2.3]: https://github.com/aboarken/joomla-m365integration/releases/tag/v0.2.3
[0.2.2]: https://github.com/aboarken/joomla-m365integration/releases/tag/v0.2.2
[0.2.1]: https://github.com/aboarken/joomla-m365integration/releases/tag/v0.2.1
[0.2.0]: https://github.com/aboarken/joomla-m365integration/releases/tag/v0.2.0
[0.1.3]: https://github.com/aboarken/joomla-m365integration/releases/tag/v0.1.3
[0.1.2]: https://github.com/aboarken/joomla-m365integration/releases/tag/v0.1.2
[0.1.1]: https://github.com/aboarken/joomla-m365integration/releases/tag/v0.1.1
[0.1.0]: https://github.com/aboarken/joomla-m365integration/releases/tag/v0.1.0
