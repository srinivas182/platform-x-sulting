@php use App\Modules\Billing\Sums; $c = $p->content; @endphp
<!doctype html><html lang="en"><head><meta charset="utf-8"><title>{{ $p->title }}</title>@include('pdf.style')</head><body>
<div class="foot">{{ $legal ?: $brand }} | {{ $email }} | {{ $p->reference }}</div>
<div class="top"><img src="{{ public_path('brand/logo-on-dark.png') }}" style="height:11mm" alt="{{ $brand }}"><div style="height:5mm"></div><h1>{{ $p->title }}</h1><p style="margin:2mm 0 0">For {{ $p->lead->company->name ?? $p->lead->person->name }}@if($p->valid_until). Valid until {{ $p->valid_until->format('j F Y') }}@endif</p></div>
<div class="in">
<h2>In short</h2><p>{!! nl2br(e($c['summary'])) !!}</p>
<h2>What you get</h2><ul>@foreach($c['scope'] as $x)<li>{{ $x }}</li>@endforeach</ul>
@if($c['timeline'])<h2>How it will go</h2><table>@foreach($c['timeline'] as $x)<tr><td style="width:42mm;padding:1mm 4mm 1mm 0"><b>{{ $x['title'] }}</b></td><td style="padding:1mm 0">{{ $x['text'] }}</td></tr>@endforeach</table>@endif
@if($c['exclusions'])<h2>What is not included</h2><ul>@foreach($c['exclusions'] as $x)<li>{{ $x }}</li>@endforeach</ul>@endif
@if($c['assumptions'])<h2>What we are assuming</h2><ul>@foreach($c['assumptions'] as $x)<li>{{ $x }}</li>@endforeach</ul>@endif
<div @if(count($c['lines']) < 12) style="page-break-inside:avoid" @endif><h2>Price</h2>
<table class="lines"><tr><th>Item</th><th class="r" style="width:16mm">Number</th><th class="r" style="width:32mm">Each</th><th class="r" style="width:34mm">Amount</th></tr>@foreach($c['lines'] as $l)<tr><td>{{ $l['text'] }}</td><td class="r">{{ $l['qty'] }}</td><td class="r">{{ Sums::exact($l['each']) }}</td><td class="r">{{ Sums::exact($l['qty'] * $l['each']) }}</td></tr>@endforeach</table>
<table class="sum">@if($p->discount_cents)<tr><td>Before discount</td><td class="r">{{ Sums::exact($p->subtotal_cents) }}</td></tr><tr><td>Discount, {{ rtrim(rtrim(number_format($p->discount, 2), '0'), '.') }}%</td><td class="r">{{ Sums::exact(-$p->discount_cents) }}</td></tr>@endif
@if($p->vat_rate > 0)<tr><td>Excluding VAT</td><td class="r">{{ Sums::exact($p->subtotal_cents - $p->discount_cents) }}</td></tr><tr><td>VAT, {{ rtrim(rtrim(number_format($p->vat_rate, 2), '0'), '.') }}%</td><td class="r">{{ Sums::exact($p->vat_cents) }}</td></tr>@endif
<tr class="t"><td><b>Total</b></td><td class="r"><b>{{ Sums::exact($p->total_cents) }}</b></td></tr></table>
@if($p->vat_rate <= 0)<p class="muted" style="text-align:right">No VAT is charged.</p>@endif
</div>
<div style="page-break-inside:avoid"><h2>When you pay</h2><table>@foreach($c['stages'] as $s)<tr><td style="padding:1mm 4mm 1mm 0">{{ $s['label'] }}</td><td style="width:60mm;padding:1mm 0">{{ ['accept' => 'When you accept', 'later' => 'When we reach this point', 'date' => 'On '.($s['on'] ? \Carbon\Carbon::parse($s['on'])->format('j F Y') : ''), 'monthly' => "Over {$s['months']} months"][$s['when']] }}</td><td class="r" style="width:20mm;padding:1mm 0"><b>{{ rtrim(rtrim(number_format($s['percent'], 2), '0'), '.') }}%</b></td></tr>@endforeach</table></div>
<h2>Terms</h2><div style="font-size:9pt">{!! nl2br(e($p->terms)) !!}</div>
@if($p->signature)
<div class="box"><h3 style="font-size:13pt">Accepted online</h3><p style="margin-top:2mm"><b>{{ $p->signature['name'] }}</b>, {{ $p->signature['role'] }}</p><p>{{ \Carbon\Carbon::parse($p->signature['at'])->timezone('Africa/Johannesburg')->format('j F Y, H:i') }}, South African time. Address {{ $p->signature['ip'] }}</p><p class="muted">Document fingerprint: {{ $p->signed_hash }}</p></div>
@endif
</div></body></html>
