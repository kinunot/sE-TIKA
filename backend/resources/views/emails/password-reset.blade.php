<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Reset your {{ config('app.name') }} password</title>
</head>
<body style="margin:0;padding:32px;background:#f2eee8;font-family:Arial,sans-serif;color:#17211f;">
    <main style="max-width:560px;margin:0 auto;padding:32px;background:#fff;border-radius:16px;">
        <h1 style="margin:0 0 24px;font-size:24px;">Reset your {{ config('app.name') }} password</h1>
        <p>We received a request to reset the password for your account.</p>
        <p><a href="{{ $resetUrl }}">Create a new password</a></p>
        <p>This link expires in 60 minutes and can be used once. If you did not request a reset, you can ignore this email.</p>
        <p style="margin:32px 0 0;color:#5d6865;">{{ config('app.name') }} · Not an official PNP system</p>
    </main>
</body>
</html>
