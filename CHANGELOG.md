# Changelog

All notable changes to `capell-app/dashboard-reports` will be documented in this file.

## Unreleased

- **Publishing trend** says in one sentence how many pages are waiting to go live. Before, a second line showed them, which stayed at zero for every period that ends today. The CSV has a row for them instead of a column.
- **Publishing trend** shows the site you chose on the dashboard. Before, it showed all your sites together.
- **Content health** no longer counts drafts as scheduled pages, and its link lists only pages with a date.
- Digest: an order counts in the week it was paid, as its money does. Before, an order placed one week and paid the next was in neither week's paid orders.
- Digest: an address in the recipient list that belongs to no user is written to the log.
- Digest: with SEO Suite installed and Search Console synced, a Google Search section shows clicks and impressions for the latest synced 28-day window against the 28 days before, the top and fastest-growing search queries and the pages losing clicks, for recipients who may open Search rankings. With URL Manager installed, a not-found section counts the URLs first seen returning not found this week and lists the five with the most hits, each linking to the form that turns it into a redirect for recipients who may manage not-found URLs on that site. A digest row can now carry an admin link (`WeeklyDigestRowData::$url`, null by default), shown as a link on its label in HTML and after the line in plain text; only http and https addresses are linked. Labels in every package section's lists are now broken up so mail clients do not turn a search query or address into a link.
- Digest: the email is redesigned as a visual weekly report. A header sums up the week in one sentence, headline tiles show visits, page views, pages published and pages edited with a coloured change pill, and with Insights installed a bar chart compares visits by day with last week, "Your content" lists the pages growing fastest beside the most viewed, and "How people found you" groups visits by search engine, social network, email, campaign or Direct with each source's share, counting every other website under "Other websites" so the email never names a site a visitor chose, and "Countries and devices" lists the top five countries and the desktop, mobile and tablet split. The header names the recipient's site, or the application when they work across several. The team, waiting and needs-work panels are shown as name chips, tiles (leaving out any with nothing in them) and linked counts, a package table of figures shows its first four rows as tiles, and a panel with nothing to show is left out. The plain-text part carries every figure.
- Digest: with Insights installed, a "Most viewed URLs" table lists the five most viewed URLs of the week with their change against last week, for the sites the recipient may open Insights on.
- Digest: every change against last week is now an arrow and a count, such as ↑ 3 or ↓ 2, or a dash when nothing changed.
- Digest: a weekly schedule for the digest command, off until `digest_schedule_enabled` is set, with the day and time configurable.
- Digest: a recipient with a role on some sites now gets a digest built from those sites, instead of an empty one, and sees nothing from other sites.
- Digest: with Publishing Studio installed, an "in review" line counts the workspaces waiting for review. With Insights installed and traffic recorded, a visits section compares this week with last week.
- Digests: added `capell:dashboard-reports:send-digest`, a scoped email digest Action, queued notification, configurable recipients, and manifest capability metadata.
- Diagnostics: added real Dashboard Reports health checks for install state, content-health provider binding, dashboard widgets, settings contribution, and page-list filter registration.
- Drill-downs: content-health issue counts now deep-link to the Page resource with a package-owned Content Health filter for scheduled, expired, URL-less, and stale pages.
- Publishing trend: the widget now passes the admin dashboard's resolved date range into the Action, and `totalScheduled` is scoped to the same selected range as the scheduled chart series.
- Tests: added health-check, content-health render/gating, filtered deep-link, page-table extender, and period-scoped scheduled total coverage.

## 2026-06-03

- Performance: the Content Health widget now builds its data once per request instead of twice (once for `canView()` and again for `data()`), memoising the result for the duration of the dashboard render.
- Performance: the Publishing Trend chart now resolves all seven buckets with two grouped aggregate queries (published and scheduled) instead of fourteen per-bucket `COUNT` round-trips. Added a query-budget guard test.
- Marketplace: rewrote the `capell.json` marketplace summary and top-level description, and aligned the `composer.json` description, to describe the concrete content-health and publishing-trend value instead of "generic CMS reporting widgets".
- Tests: removed a stale `ContentHealthData::from([...])` fixture that referenced fields no longer present on `ContentHealthData`, and added coverage proving content-health data is built only once per request.
