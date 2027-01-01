<!doctype html>
<html lang="en"><body style="margin:0;background:#f3f6fb;font-family:Arial,sans-serif;color:#17233a">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0"><tr><td align="center" style="padding:32px 16px">
<table role="presentation" width="560" style="max-width:560px;background:#fff" cellpadding="0" cellspacing="0">
<tr><td style="background:#0c172b;padding:22px 32px;color:#fff;font-size:20px;font-weight:bold">{{ $brand }}</td></tr>
<tr><td style="padding:32px;font-size:16px;line-height:1.55">
@if($kind === 'host')
<p style="margin:0 0 16px">{{ $b->status === 'cancelled' ? 'This meeting is cancelled.' : 'You have a client meeting.' }}</p>
<p style="margin:0 0 24px"><b>{{ $when }}</b> (South African time), {{ $b->mode === 'video' ? 'video call' : 'phone call' }}, {{ $b->language }}. Reference {{ $b->reference }}.</p>
@else
<p style="margin:0 0 16px">Hi {{ $person }},</p>
@if($kind === 'missed')
<p style="margin:0 0 24px">We were ready for your call on {{ $when }}, but could not reach you. These things happen. Choose another time if you still want to talk.</p>
@elseif($kind === 'cancelled')
<p style="margin:0 0 24px">Your call on {{ $when }} is cancelled. You can choose a new time whenever it suits you.</p>
@else
<p style="margin:0 0 16px">{{ ['booked' => 'Your call is booked.', 'moved' => 'Your call has a new time.', 'reminder' => 'A short reminder of your call.'][$kind] }}</p>
<p style="margin:0 0 6px;font-size:18px"><b>{{ $when }}</b></p>
<p style="margin:0 0 16px">South African time, 30 minutes, with {{ $b->host->user->name }}.</p>
<p style="margin:0 0 24px">@if($b->mode === 'video')Join here: <a href="{{ $b->host->meet_url }}">{{ $b->host->meet_url }}</a>@else We will phone you on the number you gave us.@endif</p>
@endif
@endif
<p style="margin:0"><a href="{{ $url }}" style="background:#fdbb2d;color:#0c172b;padding:14px 24px;border-radius:6px;font-weight:bold;text-decoration:none;display:inline-block">{{ $kind === 'host' ? 'Open it in HQ' : (in_array($kind, ['missed', 'cancelled']) ? 'Choose a new time' : 'Change or cancel') }}</a></p>
</td></tr></table></td></tr></table></body></html>
