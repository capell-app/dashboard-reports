@php
    /** @var \Capell\DashboardReports\Data\Dashboard\WeeklyDigestRowData $row */
    /** @var \Capell\DashboardReports\Support\Dashboard\WeeklyDigestMailFormatter $format */
    /** @var int $width */
@endphp
<td class="dg-tile" width="{{ $width }}%" valign="top" style="padding: 6px; width: {{ $width }}%;">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" bgcolor="#ffffff" style="border: 1px solid #e2e8f0; border-radius: 10px; background-color: #ffffff;">
<tr>
<td style="padding: 12px 14px;">
<div style="font-size: 12px; line-height: 16px; color: #64748b;">{!! $format->linked($row, e($row->label)) !!}</div>
@if ($row->detail !== null)
<div style="font-size: 11px; line-height: 14px; color: #64748b;">{{ $row->detail }}</div>
@endif
<div class="dg-value" style="font-size: 26px; line-height: 32px; font-weight: 700; color: #0f172a; margin: 2px 0 6px;">{!! $format->value($row) !!}</div>
{!! $format->change($row) !!}
</td>
</tr>
</table>
</td>
