{{-- Bare layout of the printable admin sheets (no panel chrome, no scripts). --}}
<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>{{ $livewire->getTitle() ?? 'In đơn' }}</title>
    <style>
        @page { size: A4; margin: 14mm; }
        * { box-sizing: border-box; }
        body { margin: 0; font: 13px/1.5 "Be Vietnam Pro", system-ui, -apple-system, "Segoe UI", Roboto, sans-serif; color: #1a1a1a; background: #fff; }
        .sheet { max-width: 800px; margin: 0 auto; padding: 24px; }
        h1 { font-size: 20px; margin: 0 0 4px; }
        h2 { font-size: 13px; text-transform: uppercase; letter-spacing: .04em; margin: 20px 0 6px; color: #4C2A92; border-bottom: 1px solid #ddd; padding-bottom: 3px; }
        table { width: 100%; border-collapse: collapse; }
        th, td { padding: 5px 6px; border-bottom: 1px solid #e5e5e5; text-align: left; vertical-align: top; }
        th { font-size: 11px; text-transform: uppercase; color: #555; }
        .num { text-align: right; white-space: nowrap; }
        .muted { color: #666; }
        .head { display: flex; justify-content: space-between; gap: 16px; align-items: flex-start; }
        .total td { font-weight: 700; border-top: 2px solid #1a1a1a; }
        .toolbar { text-align: right; margin-bottom: 12px; }
        .toolbar button { padding: 8px 16px; border: 0; border-radius: 8px; background: #4C2A92; color: #fff; font: inherit; cursor: pointer; }
        @media print { .toolbar { display: none; } .sheet { padding: 0; } }
    </style>
</head>
<body>
    {{ $slot }}
</body>
</html>
