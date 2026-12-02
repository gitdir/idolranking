<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ __('messages.verification_email_subject') }}</title>
</head>
<body style="margin:0;padding:32px;background:#f7f8fc;color:#14224f;font-family:Arial,sans-serif;">
    <div style="max-width:520px;margin:0 auto;padding:28px;background:#fff;border:1px solid #f2ddea;border-radius:12px;">
        <h1 style="margin:0 0 22px;font-size:22px;">IDOL RANKING</h1>
        <p style="margin:0 0 12px;line-height:1.6;">{{ __('messages.verification_email_intro') }}</p>
        <p style="margin:0 0 18px;color:#ef4c9c;font-size:32px;font-weight:700;letter-spacing:6px;">{{ $code }}</p>
        <p style="margin:0 0 8px;line-height:1.6;">{{ __('messages.verification_email_expiration') }}</p>
        <p style="margin:0;color:#68779e;font-size:13px;line-height:1.6;">{{ __('messages.verification_email_ignore') }}</p>
    </div>
</body>
</html>
