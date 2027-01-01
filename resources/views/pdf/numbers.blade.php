@php use App\Modules\Reports\ReportPaper; @endphp
<!doctype html><html lang="en"><head><meta charset="utf-8"><title>{{ $name }} report</title>@include('pdf.style')</head><body>
<div class="foot">{{ $brand }} | {{ $name }} report | For use inside the company only</div>
<div class="top"><table><tr><td><img src="{{ public_path('brand/logo-on-dark.png') }}" style="height:11mm" alt="{{ $brand }}"><div style="height:5mm"></div><h1>{{ $name }} report</h1></td><td style="text-align:right;width:75mm"><div style="height:13mm"></div>{{ $period->text() }}<br>Made on {{ now('Africa/Johannesburg')->format('j F Y') }}</td></tr></table></div>
<div class="in"><h2>Main numbers</h2>
<table class="lines"><tr><th>Number</th><th class="r" style="width:34mm">This time</th><th class="r" style="width:30mm">Before</th></tr>@foreach($rows as $r)<tr style="page-break-inside:avoid"><td><b>{{ $r['label'] }}</b><br><span class="muted">{{ $r['how'] }}</span></td><td class="r"><b>{{ $r['value'] }}</b></td><td class="r">{{ $r['before'] }}</td></tr>@endforeach</table>
<p class="muted" style="margin-top:2mm">“Before” is {{ $period->before() }}.</p>
@if($path)<h2>From visit to payment</h2><table class="lines"><tr>@foreach($path as $s)<th>{{ $s['label'] }}</th>@endforeach</tr><tr>@foreach($path as $s)<td><b style="font-size:13pt">{{ number_format($s['n']) }}</b></td>@endforeach</tr></table><p class="muted" style="margin-top:2mm">Each step counts what happened in this time. It is not the same group of people.</p>@endif
@if($split)<h2>By service</h2><table class="lines"><tr><th>Service</th><th class="r">New leads</th><th class="r">New clients</th><th class="r">Income</th></tr>@foreach($split as $s)<tr><td>{{ $s['name'] }}</td><td class="r">{{ $s['leads'] }}</td><td class="r">{{ $s['clients'] }}</td><td class="r">{{ ReportPaper::show('money', $s['income']) }}</td></tr>@endforeach</table>@endif
</div></body></html>
