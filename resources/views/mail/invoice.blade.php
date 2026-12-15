<!doctype html>
<html>
<head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"></head>
<body style="margin:0;background:#f4f7f5;color:#17332f;font:16px/1.6 Arial,sans-serif">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0"><tr><td align="center" style="padding:28px 12px">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:560px;background:#ffffff;border:1px solid #dce5e1;border-radius:12px">
<tr><td style="background:#074b44;color:#fff;padding:22px 26px;border-radius:12px 12px 0 0;font-weight:bold">{{ $issuer }}</td></tr>
<tr><td style="padding:26px;overflow-wrap:anywhere">
<h1 style="font-size:21px;line-height:1.35;color:#006b60;margin:0 0 20px">{{ $subject }}</h1>
{!! nl2br(e($body)) !!}
</td></tr>
<tr><td style="padding:16px 26px;background:#edf6f3;color:#074b44;border-radius:0 0 12px 12px;font-size:14px">PDF &nbsp; · &nbsp; {{ $number }} &nbsp; · &nbsp; {{ $total }}</td></tr>
</table>
</td></tr></table>
</body></html>
