<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $page->title }} — bana</title>
    <style>
        body { margin: 0; font-family: Rubik, system-ui, Tahoma, sans-serif; color: #1F3A6B; background: #fff; line-height: 1.9; }
        main { max-width: 720px; margin: 0 auto; padding: 40px 20px 64px; }
        h1 { font-size: 26px; margin: 0 0 4px; }
        h2 { font-size: 18px; margin: 28px 0 6px; }
        p { color: #2b2f38; white-space: pre-line; margin: 0 0 14px; }
        .muted { color: #6b7280; font-size: 14px; }
        .bar { height: 4px; width: 56px; background: #4BC3C6; border-radius: 4px; margin: 12px 0 28px; }
    </style>
</head>
<body>
<main>
    <h1>{{ $page->title }}</h1>
    @if ($page->body)
        <div class="muted">آخر تحديث: {{ $page->updated_at?->toDateString() }}</div>
    @endif
    <div class="bar"></div>
    @forelse ($blocks as $block)
        @if ($block['type'] === 'heading')
            <h2>{{ $block['text'] }}</h2>
        @else
            <p>{{ $block['text'] }}</p>
        @endif
    @empty
        <p class="muted">ستُنشر هذه الصفحة قريبًا.</p>
    @endforelse
</main>
</body>
</html>
