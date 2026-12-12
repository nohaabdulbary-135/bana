<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="utf-8">
    <title>{{ $title }}</title>
</head>
<body style="margin:0;padding:24px;background:#f4f6fa;font-family:Tahoma,Arial,sans-serif;color:#1F3A6B;text-align:right;">
    <div style="max-width:480px;margin:0 auto;background:#ffffff;border-radius:12px;padding:24px;">
        <p style="margin:0 0 4px;font-size:14px;color:#4BC3C6;">bana</p>
        <h1 style="margin:0 0 12px;font-size:18px;">{{ $title }}</h1>
        <p style="margin:0 0 20px;font-size:15px;line-height:1.8;color:#333333;">{{ $body }}</p>
        <a href="{{ $url }}" style="display:inline-block;background:#1F3A6B;color:#ffffff;text-decoration:none;border-radius:8px;padding:10px 24px;font-size:15px;">فتح في لوحة التحكم</a>
    </div>
</body>
</html>
