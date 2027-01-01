<!doctype html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width"><title>{{ $m['subject'] }}</title></head><body style="margin:0;background:#f3f6fb;font-family:Arial,sans-serif;color:#17233a">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0"><tr><td align="center" style="padding:24px 12px">
<table role="presentation" width="100%" style="max-width:560px;background:#fff" cellpadding="0" cellspacing="0">
<tr><td style="background:#0c172b;border-bottom:4px solid #fdbb2d;padding:22px 28px;color:#fff;font-size:20px;font-weight:bold">{{ $brand }}</td></tr>
<tr><td style="padding:28px;font-size:16px;line-height:1.6">
@foreach($m['paragraphs'] as $l)<p style="margin:0 0 16px">{!! nl2br(e($l)) !!}</p>@endforeach
@if($m['button'] && $m['url'])<p style="margin:24px 0 0"><a href="{{ $m['url'] }}" style="background:#fdbb2d;color:#0c172b;padding:14px 24px;border-radius:6px;font-weight:bold;text-decoration:none;display:inline-block">{{ $m['button'] }}</a></p>@endif
</td></tr>
<tr><td style="padding:18px 28px;border-top:1px solid #dbe3ef;font-size:13px;line-height:1.5;color:#52617a">{{ $m['why'] }} @if($m['stop'])<a href="{{ $m['stop'] }}" style="color:#1d4ed8">Stop these emails</a>@endif<br>{{ $legal }}@if($address), {{ $address }}@endif</td></tr>
</table></td></tr></table></body></html>
