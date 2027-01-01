<!doctype html>
<html lang="en"><body style="margin:0;background:#f3f6fb;font-family:Arial,sans-serif;color:#17233a">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0"><tr><td align="center" style="padding:32px 16px">
<table role="presentation" width="560" style="max-width:560px;background:#fff" cellpadding="0" cellspacing="0">
<tr><td style="background:#0c172b;padding:22px 32px;color:#fff;font-size:20px;font-weight:bold">{{ $brand }}</td></tr>
<tr><td style="padding:32px;font-size:16px;line-height:1.55">
<p style="margin:0 0 16px">Hi {{ $person }},</p>
<p style="margin:0 0 16px">Your {{ $check }} report is attached.</p>
@if($gap)
<p style="margin:0 0 6px"><b>Look at this first: {{ $gap['label'] }}</b></p>
<p style="margin:0 0 24px">{{ $gap['action'] }}</p>
@endif
<p style="margin:0 0 24px"><a href="{{ $url }}" style="background:#fdbb2d;color:#0c172b;padding:14px 24px;border-radius:6px;font-weight:bold;text-decoration:none;display:inline-block">See your result again</a></p>
<p style="margin:0">If you have a question about it, reply to this email. A person will read it.</p>
</td></tr></table></td></tr></table></body></html>
