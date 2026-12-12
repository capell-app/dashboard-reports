@php
    /** @var string $title */
    /** @var string|null $subtitle */
@endphp
<tr>
<td class="dg-pad" style="padding: 28px 24px 6px;">
<h2 style="margin: 0; font-size: 17px; line-height: 22px; font-weight: 700; color: #0f172a;">{{ $title }}</h2>
@if ($subtitle !== null)
<div style="font-size: 12px; line-height: 16px; color: #64748b; margin-top: 2px;">{{ $subtitle }}</div>
@endif
</td>
</tr>
