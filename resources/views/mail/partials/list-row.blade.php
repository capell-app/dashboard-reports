@php
    /** @var \Capell\DashboardReports\Data\Dashboard\WeeklyDigestRowData $row */
    /** @var string $right Already escaped HTML. */
    /** @var \Capell\DashboardReports\Support\Dashboard\WeeklyDigestMailFormatter $format From the email that includes this row; links the label when the row has a url. */
    /** @var \Capell\DashboardReports\Support\Dashboard\WeeklyDigestMailFormatter|null $defuse Set for text a visitor chose, such as a recorded page path. */
    $defuse ??= null;
@endphp
<tr>
<td style="padding: 9px 0; border-bottom: 1px solid #e2e8f0;">
<div style="font-size: 14px; line-height: 20px; color: #0f172a; font-weight: 600;">{!! $format->linked($row, $defuse !== null ? $defuse->defuse($row->label) : e($row->label)) !!}</div>
@if ($row->detail !== null)
<div style="font-size: 12px; line-height: 16px; color: #64748b;">{!! $defuse !== null ? $defuse->defuse($row->detail) : e($row->detail) !!}</div>
@endif
</td>
<td align="right" valign="middle" style="padding: 9px 0 9px 12px; border-bottom: 1px solid #e2e8f0; white-space: nowrap;">{!! $right !!}</td>
</tr>
