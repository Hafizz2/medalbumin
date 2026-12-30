@props(['url'])
{{-- MedAlbumin email header: the mark and the name (text stays readable when images are blocked). --}}
<tr>
<td class="header">
<a href="{{ $url }}" style="display: inline-block; text-decoration: none;">
<table role="presentation" cellpadding="0" cellspacing="0" style="margin: 0 auto;"><tr>
<td style="padding-right: 10px; vertical-align: middle;"><img src="{{ asset('images/medalbumin-mark.png') }}" width="34" height="38" alt="" style="display: block; border: 0; height: 38px; width: 34px;"></td>
<td style="vertical-align: middle; font-size: 22px; font-weight: 700; letter-spacing: -0.01em; color: #062A5E;">Med<span style="color: #017F8E;">Albumin</span></td>
</tr></table>
</a>
</td>
</tr>
