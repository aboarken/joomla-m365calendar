# Joomla Microsoft 365 Integration (`pkg_m365integration`)

Shows Microsoft 365 (Exchange Online) calendar events on a Joomla 5 or 6 site through **one menu item type, "Calendar"**, with list and month views, fixed filters per menu item, visitor filters, event pages, calendar subscription feeds and "Add to my calendar" links.

Events are copied **read-only** from Microsoft Graph into local tables by a scheduled task (or the "Sync now" button). Site pages never call Microsoft 365: all listing and filtering is done with SQL on the local tables.

| Extension | Type | What it does |
|---|---|---|
| `lib_m365graph` | Library (`M365Graph\`) | Entra authentication (certificate client assertion or client secret), token request, Graph HTTP client (paging, `Retry-After`, error mapping). No settings of its own. |
| `com_m365integration` | Component (`Joomla\Component\M365integration`) | Connection options, calendars, events, feed links, the `SyncService`, the "Calendar" menu item, router, feeds. |
| `plg_task_m365integrationsync` | Task plugin | The "Sync Microsoft 365 calendars" task routine (`m365integration.sync`). It only calls the component's `SyncService`. |

---

## Contents

1. [Requirements](#requirements)
2. [Installing](#installing)
3. [Microsoft Entra setup (separate app registration)](#microsoft-entra-setup-separate-app-registration)
4. [Certificate](#certificate)
5. [Client secret](#client-secret)
6. [Limit access to specific mailboxes (Exchange Online RBAC for Applications)](#limit-access-to-specific-mailboxes-exchange-online-rbac-for-applications)
7. [Configure the component](#configure-the-component)
8. [Scheduled sync](#scheduled-sync)
9. [Calendar menu items](#calendar-menu-items)
10. [Calendar subscription feeds](#calendar-subscription-feeds)
11. [Bootstrap and jQuery](#bootstrap-and-jquery)
12. [Design and colours](#design-and-colours)
13. [Template overrides](#template-overrides)
14. [Security notes](#security-notes)
15. [Privacy](#privacy)
16. [Troubleshooting](#troubleshooting)
17. [Development](#development)
17. [Implementation notes](#implementation-notes)

---

## Requirements

- Joomla 5.0 or later, or Joomla 6 (no Backward Compatibility plugin needed). CI installs and tests the package on Joomla 5.0.0, 5.4 and 6.2.
- PHP 8.1 to 8.6 with the `openssl` extension (checked by the installer). The unit tests run on every version from 8.1 to 8.6, and the package is installed and tested inside Joomla on PHP 8.3, 8.5 and 8.6. On PHP 8.6 Joomla's own code still logs deprecation notices (as of Joomla 5.4.12 and 6.2.2); this extension raises none.
- MySQL 8 / MariaDB 10.4+ (utf8mb4) or PostgreSQL 12+ (both are tested)
- Outgoing HTTPS from the server to `login.microsoftonline.com` and `graph.microsoft.com` (Joomla's proxy settings in Global Configuration are used)
- A Microsoft 365 tenant where you can create an app registration and run Exchange Online PowerShell

No third-party Composer packages are shipped.

## Installing

1. Build the package (see [Development](#development)) or download `pkg_m365integration-x.y.z.zip` from the releases.
2. **System → Install → Extensions**, upload the zip.

The package installs the library, the component and the task plugin, in that order, and enables the task plugin. Updates are offered through Joomla's update system (update server: `updates/pkg_m365integration.xml`).

### Upgrading from "Microsoft 365 Calendar" (`pkg_m365calendar`)

Up to version 0.2.3 this extension was called *Microsoft 365 Calendar* (`pkg_m365calendar`, `com_m365calendar`, `plg_task_m365calendarsync`). Installing *Microsoft 365 Integration* on a site that has the old package migrates it; Joomla's update screen offers the new package as the update of the old one, so the normal update does it.

Taken over: calendars, events and their categories, sync state, personal feed links, the options (the stored client secret stays valid), the permissions, the Calendar menu items (same ID, alias and settings, so pages keep their addresses) and the scheduled tasks. The old component, plugin and package are then removed; the library `lib_m365graph` is shared and stays.

The data is copied in one database transaction. If that fails, nothing is changed and the old extension keeps working; install the package again to retry.

Check by hand afterwards:

- **Template overrides** in `templates/<template>/html/com_m365calendar/` must be moved to `html/com_m365integration/`, and layout overrides from `html/layouts/com_m365calendar/m365calendar/` to `html/layouts/com_m365integration/m365integration/`. CSS classes changed from `m365calendar-…` to `m365integration-…`, and the CSS variables from `--m365calendar-…` to `--m365integration-…`.
- **Addresses that contain the component's name** stop working: `index.php?option=com_m365calendar…` (sites without search-engine-friendly URLs, and feed links copied in that form). Addresses built from a menu item's alias are unchanged.
- The permission "Sync" is now `m365integration.sync`, and the scheduled task routine `m365integration.sync`.

**Uninstalling** the package (System → Manage → Extensions → *Microsoft 365 Integration* package → Uninstall) removes all three extensions, all `#__m365integration_*` tables (calendars, events, sync status, feed tokens), the extension's scheduled tasks and its action-log registration. The child extensions cannot be uninstalled on their own.

## Microsoft Entra setup (separate app registration)

> **This extension needs its OWN Entra app registration and its own certificate (or client secret).** Do not reuse an app registration, certificate or secret of any other extension, script or service. That way you can see, scope, rotate and revoke this extension's access on its own.

1. Entra admin center → **Identity → Applications → App registrations → New registration**.
   - Name: e.g. `Joomla – Microsoft 365 Integration (www.example.org)`
   - Supported account types: *Accounts in this organizational directory only*
   - Redirect URI: none (app-only, client credentials flow)
2. Note the **Application (client) ID** and **Directory (tenant) ID** (Overview page).
3. Choose how the app proves its identity (**Options → Connection → Authentication**):
   - **Certificate (recommended):** **Certificates & secrets → Certificates → Upload certificate**: upload the `.cer` file from [Certificate](#certificate). Do not create a client secret then.
   - **Client secret:** **Certificates & secrets → Client secrets → New client secret**. Pick an expiry, then copy the **Value** column straight away (Entra shows it only once). The *Secret ID* is not the secret. See [Client secret](#client-secret).
4. **API permissions:** the extension needs only **`Calendars.Read`** (read-only), and it should be granted **only for specific mailboxes** through Exchange Online RBAC (next section), not tenant-wide.
   **Remove any tenant-wide Microsoft Graph `Calendars.*` application permission** (and its admin consent) from this app registration and from **Enterprise applications → (this app) → Permissions**. A tenant-wide `Calendars.Read` consent gives access to *every* mailbox and is added to the RBAC scope, not limited by it.
5. Open **Enterprise applications → (this app)** and note its **Object ID**. This is the service principal's Object ID, which is different from the app registration's Object ID; RBAC needs this one. See [Which Object ID?](#which-object-id) if you cannot find the app there.

## Certificate

`bin/generate-cert.sh` is part of the source repository only and is never installed on the site. It creates a 3072-bit RSA key and a self-signed certificate with `openssl`:

```bash
bin/generate-cert.sh /secure/place/m365integration-cert 730
```

It writes:

| File | Use |
|---|---|
| `m365integration.key` | Private key (PEM, mode 600). Store it **outside the Joomla folder**, readable only by the web server user. |
| `m365integration.pem` | Certificate (PEM). Put its path in *Certificate path*. |
| `m365integration.cer` | Certificate (DER). Upload it to Entra. |

and prints the SHA-256 thumbprint (plus SHA-1 as shown in Entra, and the `x5t#S256` value used in the JWT header). Copy the key and certificate to the server, for example:

```bash
sudo install -d -m 750 -o root -g www-data /etc/joomla-m365integration
```

```bash
sudo install -m 640 -o root -g www-data m365integration.key m365integration.pem /etc/joomla-m365integration/
```

Only the **file paths** are stored in Joomla. The extension refuses files that do not exist, cannot be read, or are **inside `JPATH_ROOT`**. Renew the certificate before it expires: upload the new `.cer`, change the paths, then delete the old certificate in Entra.

## Client secret

A client secret is the simpler alternative to the certificate: nothing to generate and no files on the server. It is also the weaker one, so use it only where a certificate is not practical (for example hosting without a folder outside the web root):

| | Certificate | Client secret |
|---|---|---|
| What leaves the server | A short-lived signed assertion; the private key never does. | The secret itself, with every token request (over TLS, to Microsoft only). |
| Where it is kept | Key file outside the web root; Joomla stores only the path. | In Joomla's database, encrypted. |
| Expiry | You choose (the script: 1 year). | Set in Entra, 24 months at most. |

How the extension handles the secret:

- It is **encrypted before it is stored** (AES-256-GCM, key derived from the `$secret` in `configuration.php`). A copy of the database alone, such as a backup or an SQL dump, does not reveal it. Someone with the database **and** `configuration.php` can decrypt it; keep both protected.
- It is **write-only**: after saving, the Options page never shows it again, not even to a Super User and not in encrypted form. Leave the field empty to keep the stored secret, type a new value to replace it.
- It is decrypted in memory only for a token request and is never logged; errors report only the HTTP status, Microsoft's `AADSTS` code and the request-id.
- Switching **Authentication** back to *Certificate* deletes the stored secret.
- If the site's `$secret` changes (for example the site was rebuilt with a new `configuration.php`), the stored secret can no longer be read. The extension then reports the connection as not configured; enter the secret again.

When the secret expires, syncing stops with "Authentication failed" (`AADSTS7000222`). Create a new secret in Entra before that date, paste its Value into Options, then delete the old one in Entra.

## Limit access to specific mailboxes (Exchange Online RBAC for Applications)

Run in Exchange Online PowerShell (`Install-Module ExchangeOnlineManagement`) as an Exchange administrator. Replace the placeholders:

- `<AppId>`: Application (client) ID
- `<ObjectId>`: **Object ID of the Enterprise Application** (service principal), see step 5 above

```powershell
Connect-ExchangeOnline
```

1. Register the service principal in Exchange Online:

```powershell
New-ServicePrincipal -AppId <AppId> -ObjectId <ObjectId> -DisplayName "Joomla M365 Calendar"
```

`-DisplayName` is only a label for the app inside Exchange Online, shown in lists such as `Get-ServicePrincipal`. Any text works and it does not have to match the app's name in Entra; it has no effect on access. If the command fails with `AADServicePrincipalNotFound`, see [Which Object ID?](#which-object-id).

2. Create a management scope with the mailboxes the site may read. Either list them:

```powershell
New-ManagementScope -Name "Joomla M365 Calendar mailboxes" -RecipientRestrictionFilter "PrimarySmtpAddress -eq 'board@contoso.com' -or PrimarySmtpAddress -eq 'training@contoso.com'"
```

or use a mail-enabled security group (members can then be managed without PowerShell):

```powershell
New-ManagementScope -Name "Joomla M365 Calendar mailboxes" -RecipientRestrictionFilter "MemberOfGroup -eq 'CN=Joomla Calendars,OU=contoso.onmicrosoft.com,OU=Microsoft Exchange Hosted Organizations,DC=EURPR01A001,DC=PROD,DC=OUTLOOK,DC=COM'"
```

(Get the group's `DistinguishedName` with `Get-Group "Joomla Calendars" | Select DistinguishedName`.)

3. Assign the read-only calendar role, limited to that scope:

```powershell
New-ManagementRoleAssignment -App <ObjectId> -Role "Application Calendars.Read" -CustomResourceScope "Joomla M365 Calendar mailboxes"
```

4. Check the result for a mailbox inside and one outside the scope:

```powershell
Test-ServicePrincipalAuthorization -Identity <AppId> -Resource board@contoso.com
```

```powershell
Test-ServicePrincipalAuthorization -Identity <AppId> -Resource ceo@contoso.com
```

`InScope` must be `True` for the first and `False` for the second. Changes can take a while (up to about two hours) to apply. **Remember to remove any tenant-wide `Calendars.*` consent in Entra** (see the Entra section), otherwise the scope does not restrict anything.


### Which Object ID?

An app has two different Object IDs in Entra, and Exchange Online needs the second one:

| Where in the Entra admin center | Use it for `<ObjectId>`? |
|---|---|
| App registrations → (this app) → Overview → *Object ID* | No |
| **Enterprise applications** → (this app) → Overview → *Object ID* | **Yes** |

To find it: open **Enterprise applications**, set the *Application type* filter to **All applications** (the default filter can hide the app), search for the app's name or its Application (client) ID, open it and copy *Object ID* from the Overview page.

`New-ServicePrincipal` answers `AADServicePrincipalNotFound. No ServicePrincipal with Object Id ...` when it cannot find an Enterprise Application with the ID you gave:

- **The Object ID is the App registration's.** This is the usual cause. Copy it from Enterprise applications as described above and run the command again.
- **The app is not listed under Enterprise applications at all.** It has no service principal yet. Open App registrations → (this app) → Overview and click the link next to *Managed application in local directory* (it reads *Create Service Principal* when there is none), then look it up again.
- **PowerShell is connected to another tenant.** `Get-ConnectionInformation | Select TenantId` must show the app's Directory (tenant) ID.
- **The value was pasted with the `<` `>` placeholders' brackets or with spaces.**

Using the App registration's Object ID in a later step instead (for example in `New-ManagementRoleAssignment -App`) leads to "Access denied" for every mailbox.

### Access denied for a mailbox

**Sync now** or **Test connection** reports "Access denied" (HTTP 403) when the sign-in worked but Exchange Online does not let the app read that mailbox. Work through these checks in Exchange Online PowerShell (`Connect-ExchangeOnline`, as an Exchange administrator). `<AppId>` is the Client ID from the Options, `<ObjectId>` the Enterprise Application's Object ID.

1. **Ask Exchange what the app may do with the mailbox.** Use the address exactly as entered in the calendar's *Mailbox* field:

```powershell
Test-ServicePrincipalAuthorization -Identity <AppId> -Resource board@contoso.com | Format-Table RoleName, GrantedPermissions, AllowedResourceScope, ScopeType, InScope
```

   | Result | Meaning | Go to |
   |---|---|---|
   | A row with `Application Calendars.Read` and `InScope` = `True` | Access is granted. If the assignment or scope was changed recently, wait (up to about two hours) and sync again. | step 5 |
   | A row with `InScope` = `False` | The role is assigned, but this mailbox is not in the management scope. | step 3 |
   | No rows | There is no role assignment for this app. | step 4 |
   | Error "service principal not found" | The app is not registered in Exchange Online, or with the wrong Object ID. | step 2 |

2. **Check the service principal.** Its `AppId` must be the Client ID and its `ObjectId` the Object ID shown under **Enterprise applications** in Entra (not the one under App registrations):

```powershell
Get-ServicePrincipal | Format-Table DisplayName, AppId, ObjectId
```

   If it is missing or has the wrong Object ID, remove the wrong one (`Remove-ServicePrincipal -Identity <wrong ObjectId>`) and run step 1 of the setup above again, then the role assignment (step 4 here).

3. **Check the management scope.** Show its filter and the mailboxes it matches:

```powershell
Get-ManagementScope "Joomla M365 Calendar mailboxes" | Format-List Name, RecipientFilter
```

```powershell
Get-Recipient -RecipientPreviewFilter (Get-ManagementScope "Joomla M365 Calendar mailboxes").RecipientFilter | Format-Table Name, PrimarySmtpAddress
```

   If the mailbox is not in the list:
   - Scope that lists addresses: write the filter again with the mailbox added. The address must be the mailbox's **primary** SMTP address, not an alias (`Get-Mailbox board@contoso.com | Select PrimarySmtpAddress`).

```powershell
Set-ManagementScope "Joomla M365 Calendar mailboxes" -RecipientRestrictionFilter "PrimarySmtpAddress -eq 'board@contoso.com' -or PrimarySmtpAddress -eq 'training@contoso.com' -or PrimarySmtpAddress -eq 'new@contoso.com'"
```

   - Scope that uses a group: add the mailbox to that mail-enabled security group (Exchange admin center or `Add-DistributionGroupMember "Joomla Calendars" -Member new@contoso.com`). Members of nested groups are not included.

4. **Check the role assignment.** It must exist, be enabled, use the role `Application Calendars.Read` and point to your scope:

```powershell
Get-ManagementRoleAssignment -RoleAssignee <ObjectId> | Format-List Name, Role, CustomResourceScope, RoleAssignmentDelegationType, Enabled
```

   If nothing is returned, create it (step 3 of the setup above). If `CustomResourceScope` names another scope, change it:

```powershell
Set-ManagementRoleAssignment -Identity "<Name from the output above>" -CustomResourceScope "Joomla M365 Calendar mailboxes"
```

5. **Run the test from step 1 again**, wait if you changed anything (changes can take up to about two hours to apply), then use **Test connection** in Joomla.

Still denied with `InScope` = `True`?

- The calendar's **Calendar ID** belongs to another mailbox or is a calendar shared *into* this mailbox from someone else's. Clear the field to use the mailbox's default calendar, or put the owner's mailbox in *Mailbox*.
- The mailbox is not an Exchange Online mailbox (on-premises, or a user without a mailbox licence).
- The app registration in the Options is not the one you gave access to: compare the Client ID in the Options with `<AppId>`.

## Configure the component

**Components → Microsoft 365 Integration → Options**

| Tab | Settings |
|---|---|
| **Connection** (only `core.admin`) | Tenant ID (GUID or domain), Client ID (GUID), **Authentication** (*Certificate* or *Client secret*), then either certificate path and private key path, or the client secret. Validated on save: GUID/domain format; for a certificate: files exist, are readable, are outside the web root, contain a certificate / an RSA key ≥ 2048 bits, and the key matches the certificate; for a secret: it is the secret's Value, not its ID. Users without `core.admin` see a notice instead of the fields; whatever they submit, the stored connection stays as it is. |
| **Sync** | Days back (default 30, up to 3650 = about 10 years), days ahead (default 365, up to 1095). Events outside this window are not on the site; raise "Days back" to show older events, time zone sent to Graph (`Prefer: outlook.timezone`), lock expiry. |
| **Display** | Events per page, date format, first day of the week, show location / categories / calendar name. |
| **Frontend Assets** | Bootstrap and jQuery, see [below](#bootstrap-and-jquery). |
| **Permissions** | `core.admin`, `core.options`, `core.manage`, `core.create`, `core.edit`, `core.edit.state`, `core.delete` and **`m365integration.sync`** (Sync now / Test connection). |

**Calendars** (Components → Microsoft 365 Integration → Calendars): title, mailbox (validated e-mail address), calendar ID (optional; empty = the mailbox's default calendar), colour, **Allow in feeds** (off by default), published state, access level. Each calendar is synced separately. Batch can change the access level. Create/edit/delete/publish actions and Options changes are recorded in **Users → User Actions Log**. The installer ticks *Microsoft 365 Integration* under **User Actions Log → Options → Events To Log** so this works out of the box; untick it there to stop logging calendar changes.

**Events**: read-only list of synced events (search, calendar, category, upcoming/past, all-day/timed filters) with the last sync time and status per calendar, and the **Sync now** and **Test connection** buttons (POST with CSRF token, `m365integration.sync` permission, logged in the User Actions Log).

**Feed Links**: users who created a personal subscription link (no token data is shown). Select users and click **Revoke** to invalidate their links.

## Scheduled sync

1. **System → Scheduled Tasks → New → "Sync Microsoft 365 calendars"**. Choose an interval, e.g. every 15 or 30 minutes.
2. Run the scheduler from the server instead of the "lazy scheduler" (which runs tasks during page visits):
   - **Server cron (recommended)**, as the web server user:

     ```bash
     * * * * * cd /var/www/joomla && php cli/joomla.php scheduler:run >/dev/null 2>&1
     ```

     (`scheduler:run` runs tasks that are due; `php cli/joomla.php scheduler:run --id=<task id>` runs one task now.)
   - **Web cron**: System → Scheduled Tasks → Options → enable *Web Cron*, copy the URL with its key and call it from an external cron service.
   - Then disable the **Lazy Scheduler** in System → Scheduled Tasks → Options.

How a sync works:

- A lock row (row `calendar_id = 0` in `#__m365integration_sync`, with expiry) makes sure only one sync runs at a time, whether started by the scheduler or by an admin.
- For each published calendar: `GET /v1.0/users/{mailbox}/calendarView` (default calendar) or `/users/{mailbox}/calendars/{id}/calendarView`, with `startDateTime`/`endDateTime` from the sync window, `$select=id,subject,start,end,isAllDay,location,categories,sensitivity,showAs,isCancelled,webLink,lastModifiedDateTime`, `Prefer: outlook.timezone="…"`, following `@odata.nextLink`. Mailbox and calendar ID are URL-encoded.
- Body, attendees and organizer are never requested or stored. Events with a sensitivity other than `normal` and cancelled events are skipped.
- Dates are stored in UTC (all-day events as dates) and shown in the visitor's time zone (or the site's).
- Rows are upserted by Graph event ID + calendar ID; events that are no longer in the window are deleted.
- HTTP 429/503/504: `Retry-After` is honoured (max. 60 s per wait, 3 retries). On failure, the existing data of that calendar is kept, the status is written to `#__m365integration_sync`, and the error (status code and request-id only) is logged to `administrator/logs/com_m365integration.php` (categories `com_m365integration.sync` and `com_m365integration.feed`).
- The access token only lives in memory during the run. It is never stored, logged or sent to the browser.

### When access is withdrawn or a sync keeps failing

A failed sync keeps the events already stored. That is what you want for a short outage, but it also means that a calendar **stays online with its last known events** when:

- the mailbox was removed from the Exchange management scope, or deleted;
- the client secret or certificate expired;
- the calendar was unpublished for a while and is published again (it shows the old events until the next successful sync).

Events that were marked Private or cancelled in Outlook in the meantime also stay visible until a sync succeeds. Two ways to deal with it:

- **Options → Sync → "Hide calendars not synced for (hours)"**: a calendar whose last successful sync is older than this is hidden from pages and feeds, and reappears after the next successful sync. Use a few times your sync interval, for example 48. The default is 0 (never hide), which is the behaviour of earlier versions.
- To take a calendar offline at once, **unpublish** it (Components → Microsoft 365 Integration → Calendars).

## Calendar menu items

Create menu items of type **Microsoft 365 Integration → Calendar**, as many as needed (e.g. *All Events*, *Board Meetings*, *Training*). All settings are in the **Options** tab, in four groups:

- **Display**: list or month (with a list/month toggle on the page), what the list opens on (this month, or all events), events per page, sort order, event detail page on/off, link to Outlook on the web, structured data (JSON-LD, on by default).
- **Preset filters** (fixed for the menu item; visitors cannot change them): calendars, categories, location contains, keyword in subject, upcoming/past/all, next/last N days or fixed dates, all-day/timed.
- **Visitor filters**: show the filter bar and each filter (keyword, month, year, calendar, category, location, upcoming/past; a From / To date range is off unless you switch it on). Filters are sticky per menu item. The calendar and category lists only contain values allowed by the preset.
- **Calendar subscription**: feed (No / Everyone / Logged-in users only), "Add to my calendar" button, feed window (default 180 days ahead, 30 days back).

Preset and visitor filters are always combined with AND on the server. A visitor can narrow the result but never widen it; a request for a calendar or category outside the preset is ignored. Calendar access levels are always respected.

**One month at a time.** The list opens on the current month, with **Previous month** and **Next month** above it for past and future events (and **This month** to come back); the month view has the same links. The Month and Year fields jump to any month; "All months" shows a whole year and "All years" everything. A search or filter looks in the period shown and offers **Search all dates**. A From / To range, where the menu item shows those fields, replaces the month until a month is chosen again. Set **The list opens on** to *All events* for a menu item that should list everything at once, as before 0.3.3.

Event pages have no menu item type: they open from the Calendar page and use its menu item (SEF URL `/{menu-alias}/{event-id}`), so modules, breadcrumbs and URLs stay correct. The month view is a server-rendered table with previous/next links.

## Calendar subscription feeds

Each Calendar menu item can offer a feed at **`/{menu-alias}/feed.ics`** (also offered as `webcal://…`). It contains the events of that menu item, with its **preset filters** (never visitor filters), inside the feed window, and **only from calendars with "Allow in feeds" switched on**.

| Mode | Link | Which calendars |
|---|---|---|
| **Everyone (public link)** | Same link for everybody, no token | Only calendars whose access level is one of the **guest** view levels (normally *Public*), even if the menu item includes others. The menu item shows a warning when this mode is selected. |
| **Logged-in users only (personal link)** | `…/feed.ics?token=…`, one per user | Only calendars the user's view levels allow. Guests do not see the Subscribe button. |

Personal links:

- If the menu item itself is not visible to guests (for example access level *Registered*), the personal link has the form `…/index.php?option=com_m365integration&task=feed.serve&format=ics&calendar=<menu item ID>&token=…`. Calendar apps send no login, and Joomla refuses every address below such a page before the extension runs. The site's home page must be visible to guests for these links to work. A **public** link is only offered on pages that guests can see.
- The token is 32 random bytes, generated when the user clicks **Create my personal link**. It is shown **once** (copy button included) and only its SHA-256 hash is stored in `#__m365integration_feed_tokens`. Lookups use the hash and `hash_equals()`.
- **Reset link** (POST with CSRF token) replaces the token; the old link stops working at once. One token per user covers all Calendar pages.
- The token works **only** for feeds: it never logs anyone in. Feeds answer 404 for unknown tokens, blocked or deleted users, and when subscriptions are off.
- Admins revoke links in **Feed Links**. Tokens of deleted users are removed at the next sync (and immediately when such a token is used).

Feeds follow RFC 5545 (escaping, control characters removed, folding at 75 octets, UTC times or `VALUE=DATE`, stable `UID` = hash of the Graph event ID + site domain, `DTSTAMP`, `LAST-MODIFIED`, `X-WR-CALNAME`, `REFRESH-INTERVAL`/`X-PUBLISHED-TTL` = `PT1H`) and contain only subject, start, end, location, categories and the event page URL.

They are cached for 15 minutes with Joomla's Cache API (public feeds per menu item, personal feeds per user, menu item and access levels). The cache is cleared after each sync and whenever a calendar is saved, published, unpublished or deleted, so switching **Allow in feeds** off or changing an access level takes effect at once. Changing a menu item's settings takes effect within 15 minutes. Feeds send `ETag`/`Last-Modified` and answer conditional requests with 304, are rate-limited per IP address (60 requests a minute) and per token (20 a minute), and send `X-Robots-Tag: noindex, nofollow`. Behind a reverse proxy or load balancer, switch on **Global Configuration → Server → Behind Load Balancer** so the rate limit sees the visitor's address instead of the proxy's.

The extension never writes feed URLs or tokens to its log; feed errors log only the menu item ID and user ID. Your web server's access log does record requested URLs, including personal links, so protect those logs like other sensitive data, and serve the site over HTTPS.

**How often calendar apps refresh subscriptions** (`REFRESH-INTERVAL` is only a hint):

| App | Typical refresh |
|---|---|
| Outlook on the web / new Outlook / Outlook.com | every few hours (roughly 3–6 h; can be longer) |
| Outlook for Windows (classic, "Internet calendars") | follows the publisher's hint where supported, otherwise on its send/receive schedule |
| Google Calendar ("From URL") | every 12–24 hours; cannot be refreshed manually |
| Apple Calendar (macOS/iOS) | configurable per subscription (every 5 min to weekly) |

For changes that must show up immediately, use the "Add to my calendar" button or the site itself.

**Add to my calendar** (event page and list items): *Outlook* (Outlook on the web deeplink), *Google Calendar* (template link) and *Download .ics* (single event, for Outlook desktop and Apple Calendar). Links are built on the server with URL-encoded values; external links open with `target="_blank" rel="noopener noreferrer"`.

## Bootstrap and jQuery

The extension never bundles, copies or loads Bootstrap or jQuery from a CDN. Its markup uses standard Bootstrap 5 classes (`card`, `form-control`, `form-select`, `btn`, `badge`, `pagination`, `table`, `visually-hidden`, grid) so it takes the template's look; its own CSS is small (month grid, calendar colours) and scoped under `.m365integration`.

Options → Frontend Assets:

- **Bootstrap**: *Use template* (default, load nothing), *Joomla core* (`$wa->useStyle('bootstrap.css')`; no Bootstrap JavaScript is needed because menus use native `<details>`), *None*.
- **jQuery**: *Use template* (default) or *Joomla core* (loads Joomla's `jquery` + `jquery-noconflict` assets, only useful for template overrides that need jQuery). The extension's own script is vanilla JavaScript.

All assets are registered in `media/com_m365integration/joomla.asset.json` (`m365integration.site`, `m365integration.subscribe`) and loaded only on this component's pages through the Web Asset Manager. Scripts are ES modules with `defer`; there are no inline scripts or event handlers (configuration via `addScriptOptions()`, strings via `Text::script()`), so the pages work with a strict Content Security Policy. Calendar colours and JSON-LD are added through the Web Asset Manager as inline style / `application/ld+json` blocks, which Joomla's CSP plugin can give a nonce.

## Design and colours

Components → Microsoft 365 Integration → Options → Display sets the look of the calendar and the event page for the whole site.

**Design** is the look of the page; each part follows it unless another look is chosen for that part:

| Option | Covers | Classic | Soft | Minimal | Bold |
|---|---|---|---|---|---|
| **Buttons** | buttons, their menus, page numbers | small, slightly rounded | round ends, lift under the pointer | slim | capitals, thick outline |
| **Event cards** | events in the list, the event page, tags, date tile | bordered, a stripe in the calendar's colour, no date tile | rounded cards with a soft shadow and a date tile | rows separated by thin lines | date block filled with the accent colour |
| **Filter box** | the filter box and its fields | bordered box | soft tinted box | no box | filled with the accent colour |
| **Month view** | the month grid | bordered table | rounded grid, today in a circle | thin lines | header in the accent colour |

Until the options are saved, the page is **Classic with round buttons** (Design: *Classic*, Buttons: *Round*, the other parts: *As the design*). For the look before 0.4.0 set Buttons to *Classic*.

**Accent colour** is the colour of buttons, links and titles. Left empty, it is read from the template's primary button. **Second colour** is used beside it where the chosen designs have a second colour (the main button of the event page, category tags, the month on the date tile, today in the month view); left empty, the accent colour is used. The text colour on both is chosen for contrast.

For anything else, a template's stylesheet changes the variables on `.m365integration` (all are listed at the top of `media/com_m365integration/css/site.css`), for example:

```css
.m365integration {
  --m365integration-btn-radius: 0.5rem;
  --m365integration-card-shadow: none;
}
```

The wrapper of both pages carries the classes `m365integration-design-<design>` and, for each part, `m365integration-d-<buttons|cards|filters|month>-<design>`.

## Template overrides

Copy files to your template and edit them there:

| Original | Override |
|---|---|
| `components/com_m365integration/tmpl/calendar/default.php` (+ `default_list.php`, `default_month.php`) | `templates/YOUR_TEMPLATE/html/com_m365integration/calendar/…` |
| `components/com_m365integration/tmpl/event/default.php` | `templates/YOUR_TEMPLATE/html/com_m365integration/event/default.php` |
| `components/com_m365integration/layouts/m365integration/event_card.php` | `templates/YOUR_TEMPLATE/html/layouts/com_m365integration/m365integration/event_card.php` |
| `…/layouts/m365integration/filter_bar.php`, `period_nav.php`, `add_to_calendar.php`, `subscribe.php` | `templates/YOUR_TEMPLATE/html/layouts/com_m365integration/m365integration/…` |

(Or use System → Site Templates → *your template* → Create Overrides.) Keep `$this->escape()` on every value: event data is untrusted, anyone can send an invitation to a synced mailbox.

## Security notes

- App-only access with a **certificate** (recommended) or a **client secret**. Only `Calendars.Read`, limited to listed mailboxes with RBAC for Applications. Use a dedicated app registration with its own certificate or secret.
- Certificate: the private key must be outside the web root (enforced) and readable only by the web server user. Only paths are stored.
- Client secret: stored encrypted, write-only in the Options, never logged; see [Client secret](#client-secret).
- Access tokens live only in memory during a sync; they are never stored, logged or sent to the browser. Graph `@odata.nextLink` URLs are only followed on `graph.microsoft.com`.
- All event text is treated as untrusted: control characters are stripped on import, all output is escaped, `webLink` must be `https://`, JSON-LD is encoded with `JSON_HEX_*` flags, feeds use RFC 5545 escaping.
- Every state-changing request checks the CSRF token and ACL; all input goes through typed input filters; all SQL uses the query builder with bound parameters.
- Personal feed tokens: random 256-bit, hashed (SHA-256), constant-time comparison, rate-limited, shown once, never grant a login. A newly created token is kept in the user's session for at most two minutes so that it can be shown once after the redirect; with database sessions it is in `#__session` in clear text for that time.
- A failed sync keeps the stored events online; see [When access is withdrawn or a sync keeps failing](#when-access-is-withdrawn-or-a-sync-keeps-failing).
- Confidential calendars: leave **Allow in feeds** off (the default). Public feeds additionally only include guest-visible calendars.
- No system plugins and no global event listeners; the task plugin only listens to the scheduler's events.

## Privacy

Only these event fields are stored: subject, start, end, all-day flag, location name, categories, free/busy status, the Outlook web link and the last-modified time, plus the Graph event ID. Event bodies, attendees and organizers are never requested or stored; private, personal and confidential events are skipped. Feed tokens store a user ID, a hash and two dates; IP addresses for rate limiting are only kept as hashed cache keys for a few minutes. **Uninstalling the package removes all of this data.** Mention the synced calendars and the subscription feature in your site's privacy policy.

## Troubleshooting

| Symptom | Cause / fix |
|---|---|
| "Authentication failed" | Wrong tenant/client ID, certificate not uploaded to *this* app registration, certificate expired, or the client secret is wrong (`AADSTS7000215`: usually the Secret ID was pasted instead of the Value) or expired (`AADSTS7000222`). The error message after **Test connection** or **Sync now** shows the HTTP status, Microsoft's `AADSTS` error code and the request-id (for example `AADSTS700016`: the client ID does not exist in that tenant; `AADSTS700027`: the certificate is not the one uploaded to the app registration). |
| `AADServicePrincipalNotFound` from `New-ServicePrincipal` | The Object ID is not the Enterprise Application's. See [Which Object ID?](#which-object-id). |
| "Access denied" (HTTP 403) for a mailbox | Mailbox not in the management scope, role assignment missing, or changes not applied yet. Follow [Access denied for a mailbox](#access-denied-for-a-mailbox). |
| Access to mailboxes outside the scope | A tenant-wide `Calendars.*` consent still exists in Entra. Remove it. |
| "Mailbox or calendar not found" (404) | Typo in the mailbox, or the calendar ID belongs to another mailbox. Leave the calendar ID empty for the default calendar. |
| "Not configured" although a client secret was saved | The site's `$secret` in `configuration.php` changed, so the stored secret cannot be decrypted. Enter the client secret again. |
| "File is inside the Joomla folder" | Move the key and certificate outside `JPATH_ROOT`. |
| "Private key cannot be parsed" | The key must be an unencrypted PEM RSA key (`-----BEGIN PRIVATE KEY-----`). Convert with `openssl pkey -in old.key -out new.key`. |
| "Another sync is running" | Wait; a crashed sync's lock expires after the configured lock time. |
| Sync never runs | The task plugin must be enabled, the scheduled task published, and cron / web cron set up (the lazy scheduler needs visitors). |
| Events missing | Outside the sync window, not `normal` sensitivity, cancelled, calendar unpublished, access level, or the menu item's preset filters. |
| Times are shifted | Check the user's and the site's time zone (Global Configuration → Server). |
| Feed returns 404 | Subscription off for the menu item, token reset or revoked, user blocked, or the menu item's access level excludes the user/guests. |
| Feed is empty | No calendar has *Allow in feeds* on, or (public link) none of them has a guest access level. |
| `/feed.ics` gives 404 with SEF off | Use the link shown in the Subscribe panel; it works with and without URL rewriting. |
| Calendar changes are missing from the User Actions Log | Tick *Microsoft 365 Integration* in Users → User Actions Log → Options → Events To Log. |
| "Sync now" times out with many calendars | Use the scheduled task from server cron; the command line has no web request time limit. |
| Logs | `administrator/logs/com_m365integration.php` and System → Scheduled Tasks (task log). |

## Development

```text
bin/generate-cert.sh          key pair for Entra (not installed)
build/build.php               builds dist/pkg_m365integration-<version>.zip
src/pkg/                      package manifest, install script, language
src/lib_m365graph/            library
src/com_m365integration/         component (administrator/, site/, media/)
src/plg_task_m365integrationsync task plugin
tests/Unit/                   PHPUnit tests (no Joomla needed)
tests/Integration/            installs Joomla + the package and tests them on a real database
updates/                      update server XML
```

Dev tools (not shipped): `composer install`, then

```bash
vendor/bin/phpunit
```

```bash
vendor/bin/phpcs
```

```bash
JOOMLA_ROOT=/path/to/joomla vendor/bin/phpstan analyse
```

When switching `JOOMLA_ROOT` between Joomla versions, run `vendor/bin/phpstan clear-result-cache` first, otherwise PHPStan reuses the previous version's results.

### Integration test

`tests/Integration/run.sh` downloads a Joomla release, installs it into a scratch directory with an **empty** database you provide, installs the built package with Joomla's own installer (twice, to cover the update path), and then:

- runs `tests/Integration/smoke.php` inside that site: tables, calendar validation, the real sync and storage code with a stand-in Graph client (upsert, delete, failure keeps data, lock), filter queries, feed tokens and cascade delete;
- checks pages, filters, feeds, `.ics` downloads and access rules over HTTP;
- uninstalls the package and checks that no table, record or file is left.

```bash
DB_TYPE=mysqli DB_HOST=127.0.0.1 DB_USER=joomla DB_PASS=joomla DB_NAME=joomla_it JOOMLA_VERSION=5.4.12 tests/Integration/run.sh
```

Use `DB_TYPE=pgsql` for PostgreSQL, and `UPGRADE_FROM_ZIP=/path/to/older/pkg.zip` to test upgrading from an earlier release. `ALLOW_CORE_NOTICES=1` is for PHP versions that Joomla itself is not yet clean on (PHP 8.6 today): notices from Joomla's files are tolerated, notices from this extension still fail the test. `KEEP_SITE=1` keeps the test site for a manual look. The unit tests replace the database with in-memory fakes, so problems that only appear on a real Joomla site and database driver are caught here.

GitHub Actions (`.github/workflows/tests.yml`) runs PHPUnit on PHP 8.1–8.6, PHPStan against Joomla 5 and Joomla 6 releases, the integration test (Joomla 5.0.0, 5.4 and 6.2 on MySQL and PostgreSQL with PHP 8.3, 8.5 and 8.6, plus upgrades from 0.1.1 and 0.1.2), and the coding standard check on every push to `main` and every pull request, then builds the package and uploads the zip as a workflow artifact.

Build the installable package:

```bash
php build/build.php
```

The build lints all PHP/XML/INI/JSON files, stamps the version into the manifests, creates the minified CSS/JS, zips the three extensions and wraps them in `dist/pkg_m365integration-<version>.zip`, then prints its SHA-256 and SHA-384 (put the SHA-384 into `updates/pkg_m365integration.xml`). `php build/build.php --version=0.4.1` overrides the version. To publish a release, set the version in the manifests, add its CHANGELOG section, merge to `main`, then either push a tag `v<version>` or run the **Release** workflow on `main` from the Actions tab with that version. The workflow builds the zip and creates the GitHub release (and, when run by hand, the tag).

Versioning follows SemVer; every release adds an entry to `CHANGELOG.md` and, when the schema changes, `sql/updates/mysql/<version>.sql` and `sql/updates/postgresql/<version>.sql`.

## Implementation notes

Where the requirements and Joomla's conventions met, these choices were made:

- **Deleted users' feed tokens**: the requirements forbid system plugins and global event listeners, so there is no `onUserAfterDelete` listener. Instead, a feed request with a deleted user's token returns 404 and deletes the token immediately, and every sync removes tokens whose user no longer exists. Uninstall drops the table.
- **Showing the personal link**: since only the hash is stored, the link cannot be shown again later. It is shown once right after it is created or reset (kept in the session only until then).
- **"Connection" tab restricted to `core.admin`**: Joomla's Options screen has no per-tab permission, so the fields use a custom field (shows a notice instead of the input) and a custom form filter (keeps the stored value) for users without `core.admin`.
- **User Action Logs**: calendar create/edit/delete/publish and Options changes are logged by the core *Action Log – Joomla* plugin (the component registers itself in `#__action_logs_extensions` / `#__action_log_config`, and the package installer adds it to that plugin's "Events To Log" list, which the uninstaller undoes); manual sync, connection test and token revocation are logged through `ActionlogModel`.
- **Feed URL**: `/{menu-alias}/feed.ics` is produced by a router rule; with "Add suffix to URLs" on, Joomla adds the `.ics` suffix itself.
- **Microsoft Graph throttling**: 504 is treated like 429/503.
