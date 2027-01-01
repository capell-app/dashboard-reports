# Dashboard Reports

<!-- prettier-ignore-start -->

The admin dashboard gets two cards. Publishing trend is a line chart of published pages across the date range you're looking at, with the number of pages waiting to go live. Content health counts pages that may need attention, from expired ones to published ones untouched for 90 days by default.

Each person sees only the sites they have access to, and each card can be switched off in dashboard settings. These reports can be exported as a CSV file or sent as a weekly email digest. Both run from the command line, so a developer sets them up, and the digest goes out only when they run it or add it to a schedule. The digest is the only thing that leaves your site.

Pages with no web address are counted beside "Pages without URLs". Click any count above zero and the page list opens showing just those pages.

## What it does

Dashboard Reports adds two live, site-scoped reports to the main admin dashboard. **Publishing trend** plots published pages across the selected dashboard period and says how many pages wait to go live. **Content health** counts scheduled pages, expired pages, pages without URLs, and published pages not updated within the stale threshold.

## Use the dashboard reports

Enable **Publishing trend** and **Content health** in the host dashboard settings. They are available to the configured editor, administrator, and super-administrator roles. Every query uses the signed-in account's assigned-site scope; a global administrator sees the global totals.

Select a dashboard date range to change the publishing trend. The range is divided into seven chart buckets. In **Content health**, select an issue count to open the Pages table with the matching filter already applied. The stale-page threshold is 90 days by default and is supplied through `capell-dashboard-reports` configuration; there is no separate package settings page.

If a report is missing, check the account's role, assigned sites, and dashboard widget settings. **Content health** also hides itself when its provider returns no issue rows. The figures are computed from current page records and are not a separate analytics history.

## CSV exports

Exports are operator commands rather than admin buttons. `capell:dashboard-reports:export` accepts either `content-health` or `publishing-trend` and requires `--actor=<administrator-email>`. The command deliberately fails closed without an existing Capell account: it uses that account's site assignments to build the CSV.

By default CSV is written to standard output; `--path` writes it to the requested server path. Content-health exports contain issue IDs, labels, counts, and filtered admin URLs. Publishing-trend exports contain seven date buckets with the published count, a total, and the number of pages waiting to go live. Use `--from` and `--to` for a deliberate trend range and `--stale-days` for a one-off health threshold. Protect exported files as admin reporting data and remove them when no longer needed.

## Email digests and scheduling

`capell:dashboard-reports:send-digest` sends a content-health and publishing-trend summary. Recipients come from repeated `--recipient` options or `capell-dashboard-reports.digest_recipients`. Each address must belong to a Capell account: unmatched or invalid addresses are skipped, and each valid recipient receives counts calculated with that account's site access. The default range is the previous week through today.

The package schedules the digest only when `digest_schedule_enabled` is set to `true` in `config/capell-dashboard-reports.php`; it then runs weekly on `digest_schedule_day` (0 is Sunday, default Monday) at `digest_schedule_time` (default 08:00), once per server and once per recipient per week. Left off, a host operator must schedule the command explicitly. Digest mail is queued, so keep a queue worker running and monitor failed mail jobs. A command run with no recipients completes without sending; its sent/skipped summary should be checked after manual or scheduled runs.

## Permissions and data visibility

The widgets use dashboard role and visibility settings rather than package-specific permissions. Console access is an operational trust boundary: the export and digest commands temporarily act as the named account to enforce site scope, but anyone able to run them can choose any existing account. Restrict command execution and the configured recipient list accordingly.

With SEO Suite installed and Search Console synced, a Google Search section shows clicks and impressions for each site's latest synced 28-day window against the 28 days before (the heading names the dates, because Search Console figures arrive in those windows rather than by week), the five search queries with the most clicks, the fastest-growing queries not already among them, and the five pages that lost most clicks, by path. A site whose latest window ended more than two weeks before the digest week has stopped syncing and is left out. It goes to recipients who may open the Search rankings page, for the sites where they may. With URL Manager installed, a not-found section counts the URLs visitors hit that first returned "not found" this week, against last week, and lists the five with the most hits that are still open (not yet turned into a redirect or ignored), each linking straight to the form that turns it into a redirect on the sites where the recipient may manage not-found URLs, with a link to the whole not-found list. It goes to recipients who may view or manage not-found URLs, for their own sites; addresses recorded without a site go only to recipients who work on every site. Search queries, page paths and not-found addresses are text a visitor chose, so the digest escapes them and breaks them up so mail clients do not turn them into links.

Dashboard Reports owns no reporting tables and retains no report snapshots. It reads page status, URL relationships, publication dates, update times, and site ownership to calculate aggregate counts. When Publishing Studio is installed the digest also counts workspaces in review, and when Insights is installed it adds visits and page views, visits by day against the week before, the pages growing fastest that are not already among the five most viewed URLs, those five URLs, visits grouped by source, and the top five countries and the device classes (desktop, mobile, tablet) where Insights knows them, all for the sites the recipient may open Insights on. Sources are named only when the digest recognises them (a search engine, a common social network, email, Direct or a campaign); every other referring site and UTM source is counted under "Other websites", so a visitor cannot put a domain of their choosing into the email, and the full list stays on the Insights page. Campaign names are shortened, and campaign names and recorded page paths are broken up so mail clients do not turn them into links. Only the path of a URL appears in the email, and the header names the recipient's site when they work on one, otherwise the application. Digest emails and CSV files are the only package outputs that persist outside the current dashboard request, using the host mail, queue, and filesystem retention policies.

---

For how to use Dashboard Reports, see the [admin guide](admin-guide.md).
For developers: see the [README](../README.md).

<!-- prettier-ignore-end -->
