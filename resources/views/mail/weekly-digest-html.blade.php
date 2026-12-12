@php
    /** @var \Capell\DashboardReports\Data\Dashboard\WeeklyDigestData $digest */
    $view = new \Capell\DashboardReports\Support\Dashboard\WeeklyDigestMailView($digest, plainText: false, siteName: $siteName ?? null);
    $format = $view->format;
    $badges = $view->badges();
    $chart = $view->chart();
    $growing = $view->growing();
    $mostViewed = $view->mostViewed();
    $sources = $view->sources();
    $countries = $view->countries();
    $devices = $view->devices();
    $staff = $view->staff();
    $waiting = $view->waiting();
    $sectionTables = $view->sectionTables();
@endphp
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="color-scheme" content="light">
<meta name="supported-color-schemes" content="light">
<title>{{ __('capell-dashboard-reports::dashboard.digest_heading') }}</title>
<style>
:root { color-scheme: light; supported-color-schemes: light; }
@media only screen and (max-width: 480px) {
    .dg-pad { padding-left: 14px !important; padding-right: 14px !important; }
    .dg-tiles { padding-left: 8px !important; padding-right: 8px !important; }
    .dg-tile { display: inline-block !important; width: 49% !important; box-sizing: border-box; }
    .dg-value { font-size: 22px !important; line-height: 28px !important; }
    .dg-day { padding-left: 2px !important; padding-right: 2px !important; }
    .dg-bar { width: 9px !important; }
    .dg-chip { display: inline-block !important; }
}
</style>
</head>
<body style="margin: 0; padding: 0; background-color: #f1f5f9; font-family: -apple-system, 'Segoe UI', Roboto, Helvetica, Arial, sans-serif; color: #0f172a;">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" bgcolor="#f1f5f9" style="background-color: #f1f5f9;">
<tr>
<td align="center" style="padding: 24px 12px 32px;">
<table role="presentation" width="600" cellpadding="0" cellspacing="0" border="0" bgcolor="#ffffff" style="width: 100%; max-width: 600px; background-color: #ffffff; border-radius: 14px;">
<tr>
<td class="dg-pad" bgcolor="#0f766e" style="background-color: #0f766e; padding: 26px 24px; color: #ffffff; border-radius: 14px 14px 0 0;">
<div style="font-size: 12px; line-height: 16px; letter-spacing: 0.04em; text-transform: uppercase; color: #ccfbf1;">{{ $view->eyebrow() }}</div>
<h1 style="margin: 6px 0 0; font-size: 24px; line-height: 30px; font-weight: 700; color: #ffffff;">{{ __('capell-dashboard-reports::dashboard.digest_heading') }}</h1>
<p style="margin: 6px 0 0; font-size: 14px; line-height: 20px; color: #f0fdfa;">{{ $view->summary() }}</p>
@if ($view->arrowsHintPlacement() === 'header')
<p style="margin: 8px 0 0; font-size: 11px; line-height: 16px; color: #ccfbf1;">{{ __('capell-dashboard-reports::dashboard.digest_arrows_hint') }}</p>
@endif
</td>
</tr>
@if ($badges !== [])
<tr>
<td class="dg-tiles" style="padding: 18px 18px 0;">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0">
<tr>
@foreach ($badges as $badge)
@include('capell-dashboard-reports::mail.partials.tile', ['row' => $badge, 'format' => $format, 'width' => intdiv(100, count($badges))])
@endforeach
</tr>
</table>
<div style="font-size: 11px; line-height: 16px; color: #64748b; padding: 4px 6px 0;">{{ __('capell-dashboard-reports::dashboard.digest_arrows_hint') }}</div>
</td>
</tr>
@endif
@if ($chart !== [])
@include('capell-dashboard-reports::mail.partials.heading', ['title' => __('capell-dashboard-reports::dashboard.digest_chart_title'), 'subtitle' => __('capell-dashboard-reports::dashboard.digest_chart_legend')])
<tr>
<td class="dg-pad" align="center" style="padding: 12px 24px 0;">
<table role="presentation" cellpadding="0" cellspacing="0" border="0" align="center" data-digest-chart="visits-by-day">
<tr>
@foreach ($chart as $column)
<td class="dg-day" align="center" valign="bottom" style="padding: 0 6px;">
<table role="presentation" cellpadding="0" cellspacing="0" border="0" align="center">
<tr>
<td valign="bottom" style="padding-right: 3px;"><table role="presentation" cellpadding="0" cellspacing="0" border="0"><tr><td class="dg-bar" width="14" height="{{ max(1, $column['previousHeight']) }}" bgcolor="#cbd5e1" style="width: 14px; height: {{ max(1, $column['previousHeight']) }}px; background-color: #cbd5e1; border-radius: 3px 3px 0 0; font-size: 1px; mso-line-height-rule: exactly; line-height: {{ max(1, $column['previousHeight']) }}px;">&nbsp;</td></tr></table></td>
<td valign="bottom"><table role="presentation" cellpadding="0" cellspacing="0" border="0"><tr><td class="dg-bar" width="14" height="{{ max(1, $column['currentHeight']) }}" bgcolor="#0f766e" style="width: 14px; height: {{ max(1, $column['currentHeight']) }}px; background-color: #0f766e; border-radius: 3px 3px 0 0; font-size: 1px; mso-line-height-rule: exactly; line-height: {{ max(1, $column['currentHeight']) }}px;">&nbsp;</td></tr></table></td>
</tr>
</table>
<div style="font-size: 11px; line-height: 14px; color: #64748b; margin-top: 6px;">{{ $column['label'] }}</div>
<div style="font-size: 11px; line-height: 14px; color: #0f172a; font-weight: 600;">{{ number_format($column['current']) }}</div>
</td>
@endforeach
</tr>
</table>
</td>
</tr>
@endif
@if ($view->hasContent())
@include('capell-dashboard-reports::mail.partials.heading', ['title' => __('capell-dashboard-reports::dashboard.digest_content_title'), 'subtitle' => null])
<tr>
<td class="dg-pad" style="padding: 4px 24px 0;">
@if ($growing !== [])
<div style="font-size: 12px; line-height: 16px; font-weight: 700; color: #0f766e; text-transform: uppercase; letter-spacing: 0.04em; margin: 8px 0 2px;">{{ __('capell-dashboard-reports::dashboard.digest_content_growing') }}</div>
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0">
@foreach ($growing as $row)
@include('capell-dashboard-reports::mail.partials.list-row', ['row' => $row, 'right' => $format->change($row), 'defuse' => $format])
@endforeach
</table>
@endif
@if ($mostViewed !== null)
<div style="font-size: 12px; line-height: 16px; font-weight: 700; color: #0f766e; text-transform: uppercase; letter-spacing: 0.04em; margin: 18px 0 2px;">{{ $mostViewed->title }}</div>
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0">
@foreach ($mostViewed->visibleRows() as $row)
@include('capell-dashboard-reports::mail.partials.list-row', ['row' => $row, 'right' => '<span style="font-size: 14px; font-weight: 700; color: #0f172a;">' . $format->value($row) . '</span> ' . $format->change($row), 'defuse' => $format])
@endforeach
</table>
@if ($mostViewed->viewAllUrl !== null)
<div style="font-size: 13px; line-height: 18px; padding-top: 10px;"><a href="{{ $mostViewed->viewAllUrl }}" style="color: #0f766e; font-weight: 600; text-decoration: none;">{{ __('capell-dashboard-reports::dashboard.digest_view_all_insights') }}</a></div>
@endif
@endif
</td>
</tr>
@endif
@if ($sources !== [])
@include('capell-dashboard-reports::mail.partials.heading', ['title' => __('capell-dashboard-reports::dashboard.digest_sources_title'), 'subtitle' => __('capell-dashboard-reports::dashboard.digest_sources_subtitle')])
<tr>
<td class="dg-pad" style="padding: 4px 24px 0;">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0">
@foreach ($sources as $share)
@include('capell-dashboard-reports::mail.partials.share-row', ['label' => $format->defuse($share['label']), 'row' => $share['row'], 'share' => $share['share'], 'format' => $format])
@endforeach
</table>
</td>
</tr>
@endif
@if ($countries !== [] || $devices !== [])
@include('capell-dashboard-reports::mail.partials.heading', ['title' => __('capell-dashboard-reports::dashboard.digest_audience_title'), 'subtitle' => __('capell-dashboard-reports::dashboard.digest_audience_subtitle')])
<tr>
<td class="dg-pad" data-digest-panel="countries-devices" style="padding: 4px 24px 0;">
@foreach ([__('capell-dashboard-reports::dashboard.digest_countries') => $countries, __('capell-dashboard-reports::dashboard.digest_devices') => $devices] as $listTitle => $shares)
@if ($shares !== [])
<div style="font-size: 12px; line-height: 16px; font-weight: 700; color: #0f766e; text-transform: uppercase; letter-spacing: 0.04em; margin: 12px 0 2px;">{{ $listTitle }}</div>
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0">
@foreach ($shares as $share)
@include('capell-dashboard-reports::mail.partials.share-row', ['label' => $format->defuse($share['label']), 'row' => $share['row'], 'share' => $share['share'], 'format' => $format])
@endforeach
</table>
@endif
@endforeach
</td>
</tr>
@endif
@if ($staff !== [])
@include('capell-dashboard-reports::mail.partials.heading', ['title' => __('capell-dashboard-reports::dashboard.digest_section_staff'), 'subtitle' => __('capell-dashboard-reports::dashboard.digest_staff_subtitle')])
<tr>
<td class="dg-pad" style="padding: 8px 24px 0;">
<table role="presentation" cellpadding="0" cellspacing="0" border="0">
<tr>
@foreach ($staff as $person)
<td class="dg-chip" style="padding: 4px 10px 4px 0;">
<table role="presentation" cellpadding="0" cellspacing="0" border="0" bgcolor="#ffffff" style="border: 1px solid #e2e8f0; border-radius: 999px; background-color: #ffffff;">
<tr>
<td style="padding: 4px;"><div style="width: 28px; height: 28px; border-radius: 50%; background-color: {{ $person['colour'] }}; color: #ffffff; font-size: 12px; font-weight: 700; text-align: center; line-height: 28px;">{{ $person['initials'] }}</div></td>
<td style="padding: 0 12px 0 6px; font-size: 13px; line-height: 17px; color: #0f172a;"><strong>{{ $person['name'] }}</strong><br><span style="color: #64748b; font-size: 12px;">{{ $person['pages'] }}</span></td>
</tr>
</table>
</td>
@endforeach
</tr>
</table>
</td>
</tr>
@endif
@if ($waiting !== [])
@include('capell-dashboard-reports::mail.partials.heading', ['title' => __('capell-dashboard-reports::dashboard.digest_section_waiting'), 'subtitle' => null])
<tr>
<td class="dg-tiles" style="padding: 4px 18px 0;">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0">
<tr>
@foreach ($waiting as $tile)
<td class="dg-tile" width="{{ intdiv(100, count($waiting)) }}%" valign="top" style="padding: 6px; width: {{ intdiv(100, count($waiting)) }}%;">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" bgcolor="{{ $tile['background'] }}" style="background-color: {{ $tile['background'] }}; border-radius: 10px;">
<tr>
<td style="padding: 12px 14px;">
<div class="dg-value" style="font-size: 22px; line-height: 28px; font-weight: 700; color: {{ $tile['colour'] }};">{{ number_format($tile['count']) }}</div>
<div style="font-size: 12px; line-height: 16px; color: {{ $tile['colour'] }};">{{ $tile['label'] }}</div>
</td>
</tr>
</table>
</td>
@endforeach
</tr>
</table>
</td>
</tr>
@endif
@if ($digest->needsWork !== [])
@include('capell-dashboard-reports::mail.partials.heading', ['title' => __('capell-dashboard-reports::dashboard.digest_section_needs_work'), 'subtitle' => null])
<tr>
<td class="dg-pad" style="padding: 4px 24px 0;">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0">
@foreach ($digest->needsWork as $issue)
<tr>
<td style="padding: 9px 0; border-bottom: 1px solid #e2e8f0; font-size: 14px; line-height: 20px; color: #0f172a; font-weight: 600;">{{ $issue->label }}</td>
<td align="right" style="padding: 9px 0 9px 12px; border-bottom: 1px solid #e2e8f0; white-space: nowrap; font-size: 14px; line-height: 20px;">@if ($issue->filterUrl)<a href="{{ $issue->filterUrl }}" style="color: #b91c1c; font-weight: 700; text-decoration: none;">{{ number_format($issue->count) }} &rarr;</a>@else<span style="color: #b91c1c; font-weight: 700;">{{ number_format($issue->count) }}</span>@endif</td>
</tr>
@endforeach
</table>
</td>
</tr>
@endif
@foreach ($sectionTables as $section)
@include('capell-dashboard-reports::mail.partials.heading', ['title' => $section['table']->title, 'subtitle' => null])
@if ($section['tiles'] !== [])
<tr>
<td class="dg-tiles" style="padding: 4px 18px 0;">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0">
<tr>
@foreach ($section['tiles'] as $row)
@include('capell-dashboard-reports::mail.partials.tile', ['row' => $row, 'format' => $format, 'width' => intdiv(100, count($section['tiles']))])
@endforeach
</tr>
</table>
</td>
</tr>
@endif
@if ($section['rows'] !== [] || $section['table']->viewAllUrl !== null)
<tr>
<td class="dg-pad" style="padding: 4px 24px 0;">
@if ($section['rows'] !== [])
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0">
@foreach ($section['rows'] as $row)
@include('capell-dashboard-reports::mail.partials.list-row', ['row' => $row, 'defuse' => $format, 'right' => '<span style="font-size: 14px; font-weight: 700; color: #0f172a;">' . $format->value($row) . '</span> ' . $format->change($row)])
@endforeach
</table>
@endif
@if ($section['table']->viewAllUrl !== null)
<div style="font-size: 13px; line-height: 18px; padding-top: 10px;"><a href="{{ $section['table']->viewAllUrl }}" style="color: #0f766e; font-weight: 600; text-decoration: none;">{{ __('capell-dashboard-reports::dashboard.digest_view_all') }}</a></div>
@endif
</td>
</tr>
@endif
@endforeach
<tr>
<td class="dg-pad" align="center" style="padding: 30px 24px;">
<a href="{{ $view->dashboardUrl() }}" style="display: inline-block; background-color: #0f766e; color: #ffffff; font-weight: 600; font-size: 14px; line-height: 20px; padding: 12px 22px; border-radius: 8px; text-decoration: none;">{{ __('capell-dashboard-reports::dashboard.digest_footer_button') }}</a>
<p style="margin: 16px 0 0; font-size: 11px; line-height: 16px; color: #64748b;">{{ __('capell-dashboard-reports::dashboard.digest_footer_reason') }}</p>
</td>
</tr>
</table>
</td>
</tr>
</table>
</body>
</html>
