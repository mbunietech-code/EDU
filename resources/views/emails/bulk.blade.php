<!DOCTYPE html>
<html lang="en">
<body style="margin:0;padding:24px;background:#f3f4f6;font-family:Arial,Helvetica,sans-serif;color:#111827;">
    <div style="max-width:600px;margin:0 auto;background:#ffffff;border:1px solid #e5e7eb;border-radius:12px;padding:28px;">
        <p style="margin:0 0 20px;font-size:13px;font-weight:bold;letter-spacing:.04em;color:#4f46e5;">{{ config('app.name') }}</p>
        <div style="font-size:15px;line-height:1.6;">{!! $html !!}</div>
    </div>
    <p style="max-width:600px;margin:16px auto 0;font-size:12px;line-height:1.5;color:#6b7280;text-align:center;">
        You are getting this because you have an account at {{ config('app.name') }}.<br>
        <a href="{{ $unsubscribeUrl }}" style="color:#6b7280;">Stop receiving these emails</a>
    </p>
</body>
</html>
