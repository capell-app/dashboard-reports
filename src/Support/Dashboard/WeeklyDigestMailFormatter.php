<?php

declare(strict_types=1);

namespace Capell\DashboardReports\Support\Dashboard;

use Capell\DashboardReports\Data\Dashboard\WeeklyDigestRowData;
use NumberFormatter;

/**
 * Turns digest figures into email text. The HTML email shows a change as a
 * pill, green when the week got better and red when it got worse; the
 * plain-text email gets the same words without markup.
 *
 * Names, titles, paths and sources can be typed by anyone (an editor, or a
 * visitor through the address bar), so every one of them is escaped and
 * none is ever made a link. The only links are the admin addresses a row
 * carries in its url, which the digest builds itself. The HTML email is written as HTML, not
 * Markdown, so escaping HTML is all it takes for "[text](url)" to stay text.
 */
final readonly class WeeklyDigestMailFormatter
{
    public const string BETTER = '#15803d';

    public const string BETTER_BACKGROUND = '#ecfdf5';

    public const string WORSE = '#b91c1c';

    public const string WORSE_BACKGROUND = '#fef2f2';

    public const string MUTED = '#475569';

    public const string MUTED_BACKGROUND = '#f1f5f9';

    public function __construct(private bool $plainText) {}

    public function isPlainText(): bool
    {
        return $this->plainText;
    }

    /** Text that came from data, ready to print: escaped for HTML, as written for plain text. */
    public function text(string $text): string
    {
        return $this->plainText ? $text : e($text);
    }

    /**
     * Text a visitor could have chosen, such as a campaign name, with every
     * dot and @ followed by an invisible word joiner so no mail client turns
     * it into a link. The HTML email also puts each dot in its own element.
     */
    public function defuse(string $text): string
    {
        if ($this->plainText) {
            return strtr($text, ['.' => ".\u{2060}", '@' => "@\u{2060}"]);
        }

        return strtr(e($text), ['.' => '<span>.</span>&#8288;', '@' => '@&#8288;']);
    }

    /**
     * A row whose label and detail a visitor could have chosen, such as a
     * recorded page path, broken up as defuse() does, with the detail in
     * brackets in plain text.
     */
    public function defusedLabel(WeeklyDigestRowData $row): string
    {
        if ($this->plainText && $row->detail !== null) {
            return $this->defuse($row->label) . ' (' . $this->defuse($row->detail) . ')';
        }

        return $this->defuse($row->label);
    }

    /** The row's admin link, when it has one that is a web address. */
    public function link(WeeklyDigestRowData $row): ?string
    {
        if ($row->url === null) {
            return null;
        }

        $scheme = parse_url($row->url, PHP_URL_SCHEME);

        return is_string($scheme) && in_array(strtolower($scheme), ['http', 'https'], true) ? $row->url : null;
    }

    /** A label already made safe for the email, as a link to the row's admin page when it has one. */
    public function linked(WeeklyDigestRowData $row, string $label): string
    {
        $link = $this->link($row);

        if ($link === null || $this->plainText) {
            return $label;
        }

        return '<a href="' . e($link) . '" style="color: #0f766e; text-decoration: underline;">' . $label . '</a>';
    }

    /** The row's admin link at the end of a plain-text line, or nothing. */
    public function linkSuffix(WeeklyDigestRowData $row): string
    {
        $link = $this->link($row);

        return $link === null ? '' : ' <' . $link . '>';
    }

    /** The row's label, with its detail in brackets in plain text. */
    public function label(WeeklyDigestRowData $row): string
    {
        if ($this->plainText && $row->detail !== null) {
            return $row->label . ' (' . $row->detail . ')';
        }

        return $this->text($row->label);
    }

    public function value(WeeklyDigestRowData $row): string
    {
        return $this->text($this->amount($row, $row->metric->current));
    }

    public function number(int $value): string
    {
        return number_format($value);
    }

    /** The change on last week as words: an arrow and the difference, New, or a dash. */
    public function changeText(WeeklyDigestRowData $row): string
    {
        $difference = $row->metric->change();

        return match (true) {
            $row->metric->previous === 0 && $row->metric->current > 0 => __('capell-dashboard-reports::dashboard.digest_change_new'),
            $difference > 0 => __('capell-dashboard-reports::dashboard.digest_change_up', ['count' => $this->amount($row, $difference)]),
            $difference < 0 => __('capell-dashboard-reports::dashboard.digest_change_down', ['count' => $this->amount($row, abs($difference))]),
            default => __('capell-dashboard-reports::dashboard.digest_change_same'),
        };
    }

    /** The change as a coloured pill in HTML, or as words in plain text. */
    public function change(WeeklyDigestRowData $row): string
    {
        $text = $this->changeText($row);

        if ($this->plainText) {
            return $text;
        }

        [$colour, $background] = match ($row->trend()) {
            1 => [self::BETTER, self::BETTER_BACKGROUND],
            -1 => [self::WORSE, self::WORSE_BACKGROUND],
            default => [self::MUTED, self::MUTED_BACKGROUND],
        };

        return '<span style="display: inline-block; padding: 2px 8px; border-radius: 999px; font-size: 12px; line-height: 16px; font-weight: 600; white-space: nowrap; background-color: ' . $background . '; color: ' . $colour . ';">' . e($text) . '</span>';
    }

    /** Money is held in minor units, so 1250 GBP reads as £12.50. */
    public function amount(WeeklyDigestRowData $row, int $value): string
    {
        if ($row->currency === null) {
            return number_format($value);
        }

        $formatter = new NumberFormatter(app()->getLocale(), NumberFormatter::CURRENCY);
        $formatter->setTextAttribute(NumberFormatter::CURRENCY_CODE, $row->currency);

        $digits = $formatter->getAttribute(NumberFormatter::FRACTION_DIGITS);
        $digits = is_int($digits) && $digits >= 0 && $digits <= 4 ? $digits : 2;

        $formatted = $formatter->formatCurrency($value / (10 ** $digits), $row->currency);

        return $formatted === false ? number_format($value / (10 ** $digits), $digits) . ' ' . $row->currency : $formatted;
    }
}
