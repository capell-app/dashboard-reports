@php
    /** @var string $label Already escaped HTML. */
    /** @var \Capell\DashboardReports\Data\Dashboard\WeeklyDigestRowData $row */
    /** @var int $share Percent of the panel's total, 0 to 100. */
    /** @var \Capell\DashboardReports\Support\Dashboard\WeeklyDigestMailFormatter $format */
@endphp
<tr>
<td style="padding: 8px 0;">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0">
<tr>
<td style="font-size: 14px; line-height: 20px; color: #0f172a;">{!! $label !!}</td>
<td align="right" style="font-size: 14px; line-height: 20px; color: #0f172a; font-weight: 600; white-space: nowrap;">{{ number_format($row->metric->current) }} <span style="color: #64748b; font-weight: 400; font-size: 12px;">{{ __('capell-dashboard-reports::dashboard.digest_source_share', ['percent' => $share]) }}</span> {!! $format->change($row) !!}</td>
</tr>
<tr>
<td colspan="2" style="padding-top: 5px;">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" bgcolor="#f1f5f9" style="background-color: #f1f5f9; border-radius: 4px;">
<tr>
@if ($share > 0)
<td width="{{ $share }}%" height="6" bgcolor="#0f766e" style="width: {{ $share }}%; background-color: #0f766e; height: 6px; border-radius: 4px; font-size: 1px; mso-line-height-rule: exactly; line-height: 6px;">&nbsp;</td>
@endif
@if ($share < 100)
<td height="6" style="height: 6px; font-size: 1px; mso-line-height-rule: exactly; line-height: 6px;">&nbsp;</td>
@endif
</tr>
</table>
</td>
</tr>
</table>
</td>
</tr>
