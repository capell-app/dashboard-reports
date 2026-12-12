<?php

declare(strict_types=1);

namespace Capell\DashboardReports\Bridges\Insights;

/**
 * Gives an Insights acquisition source a name a reader recognises, and only
 * ever a name from this class: a search engine, a social network, Email,
 * Direct, or a campaign. Every other referring site and every UTM source it
 * does not recognise is counted under "Other websites".
 *
 * Referrers and UTM values come from the visitor's browser, so anyone can
 * make them say anything. Naming only recognised sources keeps a spammer's
 * domain out of an email the recipient trusts; the full list stays on the
 * Insights page. A campaign name is shown, shortened, and the email breaks
 * up anything in it that looks like an address.
 */
final class WeeklyDigestSourceLabel
{
    public const int MAX_LENGTH = 40;

    /** Engine name => the second-level label of its search hosts and its UTM source. */
    private const array SEARCH_ENGINES = [
        'Google' => 'google',
        'Bing' => 'bing',
        'DuckDuckGo' => 'duckduckgo',
        'Yahoo' => 'yahoo',
        'Ecosia' => 'ecosia',
        'Baidu' => 'baidu',
        'Yandex' => 'yandex',
        'Brave' => 'brave',
        'Startpage' => 'startpage',
        'Qwant' => 'qwant',
    ];

    /** Name => [hosts it refers from (and their subdomains), UTM sources that mean it]. */
    private const array NETWORKS = [
        'Facebook' => [['facebook.com', 'fb.com', 'fb.me'], ['facebook', 'fb']],
        'Instagram' => [['instagram.com'], ['instagram', 'ig']],
        'LinkedIn' => [['linkedin.com', 'lnkd.in'], ['linkedin']],
        'X (Twitter)' => [['t.co', 'twitter.com', 'x.com'], ['twitter', 'x']],
        'YouTube' => [['youtube.com', 'youtu.be'], ['youtube']],
        'Pinterest' => [['pinterest.com', 'pinterest.co.uk', 'pin.it'], ['pinterest']],
        'Reddit' => [['reddit.com'], ['reddit']],
        'TikTok' => [['tiktok.com'], ['tiktok']],
        'Threads' => [['threads.net', 'threads.com'], ['threads']],
        'Bluesky' => [['bsky.app'], ['bluesky', 'bsky']],
        'WhatsApp' => [['whatsapp.com', 'wa.me'], ['whatsapp']],
        'Google News' => [['news.google.com'], ['google news', 'googlenews']],
    ];

    /** Webmail hosts and their subdomains, counted as Email. */
    private const array WEBMAIL_HOSTS = ['mail.google.com', 'mail.yahoo.com', 'outlook.live.com', 'outlook.office.com', 'outlook.office365.com', 'mail.proton.me', 'mail.aol.com', 'mail.yandex.ru', 'mail.zoho.com'];

    private const array EMAIL_SOURCES = ['email', 'e-mail', 'newsletter', 'mail'];

    private const string PAID_MEDIUM_PATTERN = '/^(cpc|ppc|paid|paidsearch|paid[-_ ]search|sem)$/i';

    /**
     * @param  array{source: string, medium: string, campaign: string, referrer: string, visits: int}  $row
     */
    public static function for(array $row): string
    {
        $campaign = self::clean($row['campaign']);

        if ($campaign !== '' && $campaign !== '-') {
            return (string) __('capell-dashboard-reports::dashboard.digest_source_campaign', ['campaign' => $campaign]);
        }

        $hasReferrer = trim($row['referrer']) !== '' && $row['referrer'] !== '-';
        $host = $hasReferrer ? self::host($row['referrer']) : null;
        $utmSource = self::utmSource($row);
        $medium = strtolower(trim($row['medium']));

        $named = $utmSource !== null ? self::fromUtmSource($utmSource, $medium) : null;
        $named ??= $host !== null ? self::fromHost($host, $medium) : null;

        if ($named !== null) {
            return $named;
        }

        if (in_array($medium, self::EMAIL_SOURCES, true)) {
            return self::email();
        }

        return $hasReferrer || $utmSource !== null
            ? (string) __('capell-dashboard-reports::dashboard.digest_source_other')
            : (string) __('capell-dashboard-reports::dashboard.digest_source_direct');
    }

    private static function fromUtmSource(string $source, string $medium): ?string
    {
        if (in_array($source, self::EMAIL_SOURCES, true)) {
            return self::email();
        }

        foreach (self::SEARCH_ENGINES as $name => $label) {
            if ($source === $label) {
                return self::engine($name, $medium);
            }
        }

        foreach (self::NETWORKS as $name => [, $sources]) {
            if (in_array($source, $sources, true)) {
                return $name;
            }
        }

        return null;
    }

    private static function fromHost(string $host, string $medium): ?string
    {
        // Checked before search engines: mail.google.com and news.google.com are not Google search.
        if (self::hostIsOneOf($host, self::WEBMAIL_HOSTS)) {
            return self::email();
        }

        foreach (self::NETWORKS as $name => [$hosts]) {
            if (self::hostIsOneOf($host, $hosts)) {
                return $name;
            }
        }

        foreach (self::SEARCH_ENGINES as $name => $label) {
            // google.com, google.co.uk, www.google.de, search.yahoo.com, uk.search.yahoo.com, r.search.yahoo.com, search.brave.com.
            if (preg_match('/^(?:[a-z0-9-]{1,3}\.)?(?:www\.|search\.)?' . $label . '\.[a-z]{2,3}(?:\.[a-z]{2})?$/', $host) === 1) {
                return self::engine($name, $medium);
            }
        }

        return null;
    }

    /**
     * @param  list<string>  $domains
     */
    private static function hostIsOneOf(string $host, array $domains): bool
    {
        return array_any($domains, fn (string $domain): bool => $host === $domain || str_ends_with($host, '.' . $domain));
    }

    private static function engine(string $name, string $medium): string
    {
        return preg_match(self::PAID_MEDIUM_PATTERN, $medium) === 1
            ? (string) __('capell-dashboard-reports::dashboard.digest_source_ads', ['engine' => $name])
            : (string) __('capell-dashboard-reports::dashboard.digest_source_search', ['engine' => $name]);
    }

    private static function email(): string
    {
        return (string) __('capell-dashboard-reports::dashboard.digest_source_email');
    }

    /**
     * Insights puts the UTM source in the source column when there is one,
     * otherwise the referring host, otherwise its own word for Direct.
     *
     * @param  array{source: string, medium: string, campaign: string, referrer: string, visits: int}  $row
     */
    private static function utmSource(array $row): ?string
    {
        $source = strtolower(trim((string) preg_replace('/\s+/u', ' ', $row['source'])));

        if ($source === '' || $source === strtolower(trim((string) __('capell-insights::widgets.direct')))) {
            return null;
        }

        return $row['referrer'] !== '-' && $source === strtolower(trim($row['referrer'])) ? null : $source;
    }

    private static function host(string $referrer): ?string
    {
        $host = strtolower(trim($referrer));

        if ($host === '' || preg_match('/^[a-z0-9.-]+$/', $host) !== 1) {
            return null;
        }

        return str_starts_with($host, 'www.') ? substr($host, 4) : $host;
    }

    private static function clean(string $value): string
    {
        $value = trim((string) preg_replace('/\s+/u', ' ', $value));

        return mb_strlen($value) > self::MAX_LENGTH ? rtrim(mb_substr($value, 0, self::MAX_LENGTH - 1)) . '…' : $value;
    }
}
