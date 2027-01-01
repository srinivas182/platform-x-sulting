<!doctype html>
<html lang="en"><body style="margin:0;background:#f3f6fb;font-family:Arial,sans-serif;color:#17233a">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0"><tr><td align="center" style="padding:32px 16px">
<table role="presentation" width="560" style="max-width:560px;background:#fff" cellpadding="0" cellspacing="0">
<tr><td style="background:#0c172b;padding:22px 32px;color:#fff;font-size:20px;font-weight:bold">{{ $brand }}</td></tr>
<tr><td style="padding:32px;font-size:16px;line-height:1.55">
<p style="margin:0 0 16px">Hi {{ $person }},</p>
<p style="margin:0 0 24px">{{ $from_name }} @if($role->isStaff())has invited you to join the {{ $brand }} team workspace. Choose a password and set up two-step sign-in. It takes about two minutes.@elseif($role === \App\Modules\Identity\Role::Agent)has opened your agent training. Choose a password and set up two-step sign-in, then start the first lesson.@elseif($role === \App\Modules\Identity\Role::Affiliate)has opened your own sharing page. It has ready cards and a link that is only yours. Choose a password to start.@else has opened a private page for the work we do together. You can follow progress, share documents and ask questions there. Choose a password to start.@endif</p>
<p style="margin:0 0 24px"><a href="{{ $url }}" style="background:#fdbb2d;color:#0c172b;padding:14px 24px;border-radius:6px;font-weight:bold;text-decoration:none;display:inline-block">Accept the invitation</a></p>
<p style="margin:0;color:#52607a;font-size:14px">The link works for {{ $days }} days. If you did not expect this, you can ignore it.</p>
</td></tr></table></td></tr></table></body></html>
