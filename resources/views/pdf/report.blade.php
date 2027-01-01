<!doctype html>
<html lang="en"><head><meta charset="utf-8"><title>{{ $check->name }}</title>
<style>
@font-face{font-family:Poppins;font-weight:400;src:url("{{ resource_path('fonts/poppins-400.ttf') }}") format("truetype")}
@font-face{font-family:Poppins;font-weight:600;src:url("{{ resource_path('fonts/poppins-600.ttf') }}") format("truetype")}
@page{margin:15mm 0 20mm}
body{font-family:Poppins;font-size:10.5pt;line-height:1.05;color:#17233a;margin:0}
h1,h2,h3,b{font-weight:600;color:#0c172b}
h1{font-size:23pt;line-height:1.15;margin:0;color:#fff} h2{font-size:14pt;margin:0 0 3mm} h3{font-size:11.5pt;margin:0}
p{margin:0 0 2mm}.in{padding:0 18mm}.muted{color:#52607a;font-size:9.5pt}
.top{background:#0c172b;color:#c9d4e6;padding:10mm 18mm 8mm;margin-top:-15mm}
table{width:100%;border-collapse:collapse}td{vertical-align:top}
.bar{background:#e6ebf3;height:3mm;width:72mm}.bar div{height:3mm}
.foot{position:fixed;bottom:-14mm;left:18mm;right:18mm;font-size:8.5pt;color:#52607a;border-top:.3mm solid #d9e0ea;padding-top:2mm}
.key{border:.6mm solid #0c172b;padding:3mm 6mm 4mm;margin-top:5mm}
.ans td{border-top:.3mm solid #d9e0ea;padding:2mm 4mm 2mm 0;font-size:9.5pt}
</style></head><body>
<div class="foot">{{ $brand }} | {{ $email }} | {{ $when }}, scoring version {{ $version }}</div>
<div class="top"><img src="{{ public_path('brand/logo-on-dark.png') }}" style="height:12mm" alt="{{ $brand }}"><div style="height:5mm"></div><h1>{{ $check->name }}</h1><p style="margin:2mm 0 0">Your result, in plain words</p></div>
@if($sample)<div style="background:#fff2cf;color:#765000;padding:3mm 18mm;font-weight:600">A sample. The company and every answer are invented.</div>@endif
<div class="in" style="padding-top:6mm">
<table><tr>
<td style="width:58mm"><div style="font-size:46pt;font-weight:600;color:#0c172b;line-height:1">{{ $r['score'] }}</div><div class="muted">out of 100</div>
<div style="margin:3mm 0 1mm;font-weight:600;color:{{ ['low' => '#b3261a', 'middle' => '#765000', 'good' => '#0a6a34'][$r['band']['tone']] }}">{{ $r['band']['label'] }}</div></td>
<td><table>@foreach($r['areas'] as $a)<tr><td style="width:18mm;padding:1mm 0">{{ $a['label'] }}</td><td style="width:76mm;padding-top:2.9mm">@if($a['score'] !== null)<div class="bar"><div style="width:{{ $a['score'] }}%;background:{{ ($r['gap']['id'] ?? '') === $a['id'] ? '#ee4a38' : '#1573e6' }}"></div></div>@endif</td><td style="text-align:right;padding:1mm 0"><b>{{ $a['score'] ?? 'Not asked' }}</b></td></tr>@endforeach</table></td>
</tr></table>
<p style="margin-top:3mm">{{ $r['band']['text'] }}</p>
@if($r['gap'])
<div class="key"><h2>Look at this first: {{ $r['gap']['label'] }}</h2><p>{{ $r['gap']['text'] }}</p><p style="margin:0"><b>What to do this week:</b> {{ $r['gap']['action'] }}</p></div>
@endif
@if($r['value'])
<div style="margin-top:6mm;page-break-inside:avoid"><h2>{{ $r['value']['title'] }}</h2><div style="font-size:20pt;font-weight:600;color:#0c172b">R{{ number_format($r['value']['low'], 0, '.', ',') }} to R{{ number_format($r['value']['high'], 0, '.', ',') }}</div><p>{{ $r['value']['text'] }}</p>
<p class="muted">What this assumes: {{ implode(' ', $r['value']['assumptions']) }} It is an estimate, not a promise.</p></div>
@elseif($r['noValue'])
<p class="muted" style="margin-top:7mm">{{ $r['noValue'] }}</p>
@endif
<div style="margin-top:6mm;page-break-inside:avoid"><h2>If you want help</h2><p><b>{{ $service->first_step }}.</b> {{ $service->summary }}</p><p>{{ $service->priceText() ? $service->priceText().', excluding VAT.' : 'You see a fixed price and agree it before we start.' }} Write to {{ $email }}.</p></div>
<div style="page-break-before:always"><h2>Your answers</h2><table class="ans">@foreach($answers as $a)<tr><td style="width:105mm">{{ $a['q'] }}</td><td><b>{{ $a['a'] }}</b></td></tr>@endforeach</table>
<p class="muted" style="margin-top:6mm">This report uses only the answers you gave. It is a guide to where to look and does not replace professional advice.</p></div>
</div></body></html>
