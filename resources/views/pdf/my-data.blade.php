<!doctype html><html lang="en"><head><meta charset="utf-8"><title>Your information</title>@include('pdf.style')</head><body>
<div class="foot">{{ $brand }} | {{ $email }} | {{ $r->reference }}</div>
<div class="top"><table><tr><td><img src="{{ public_path('brand/logo-on-dark.png') }}" style="height:11mm" alt="{{ $brand }}"><div style="height:5mm"></div><h1>Your information</h1></td><td style="text-align:right;width:70mm"><div style="height:13mm"></div>{{ $r->reference }}<br>Made on {{ now('Africa/Johannesburg')->format('j F Y') }}</td></tr></table></div>
<div class="in"><p style="margin-top:6mm">This is what we hold about you. If something is wrong, or you want it deleted, answer our email or ask again on our website.</p>
@forelse($all as $group => $rows)<h2>{{ $group }}</h2>@foreach($rows as $row)<table class="lines" style="margin-bottom:3mm;page-break-inside:avoid">@foreach($row as $k => $v)@if($v !== null && $v !== '')<tr><td style="width:36mm"><b>{{ $k }}</b></td><td>{!! nl2br(e($v)) !!}</td></tr>@endif @endforeach</table>@endforeach
@empty<h2>Nothing found</h2><p>We hold no information for this address.</p>@endforelse
</div></body></html>
