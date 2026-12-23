<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>{{ $title }} — Vape Circuit</title>
    <style>
        @page { margin: 26px 24px 36px; }
        body { margin: 0; font-family: 'DejaVu Sans', Helvetica, Arial, sans-serif; color: #0b1e35; font-size: 8.5px; }
        .brand { width: 100%; border-collapse: collapse; margin-bottom: 10px; }
        .brand td { vertical-align: middle; }
        .brand-name { font-size: 17px; font-weight: 800; letter-spacing: 0.14em; text-transform: uppercase; color: #0b1e35; }
        .brand-name span { color: #0b66ff; }
        .brand-meta { text-align: right; font-size: 8px; color: #6d737e; line-height: 1.5; }
        .accent { height: 4px; background: #0b66ff; border-radius: 4px; margin-bottom: 14px; }
        h1 { margin: 0 0 3px; font-size: 18px; font-weight: 700; letter-spacing: -0.01em; }
        .meta { margin: 0 0 14px; font-size: 8.5px; color: #6d737e; }
        table.data { width: 100%; border-collapse: collapse; }
        table.data th { background: #0b1e35; color: #ffffff; text-align: left; font-size: 7.5px; letter-spacing: 0.05em; text-transform: uppercase; padding: 7px 6px; }
        table.data td { padding: 6px 6px; border-bottom: 1px solid #e5ebf6; vertical-align: top; line-height: 1.4; word-break: break-word; }
        table.data tr:nth-child(even) td { background: #f4f8ff; }
        .empty { padding: 18px; text-align: center; color: #6d737e; border: 1px solid #e5ebf6; border-radius: 8px; }
        .footer { position: fixed; bottom: -18px; left: 0; right: 0; font-size: 7px; color: #8a93a3; text-align: center; }
    </style>
</head>
<body>
    <table class="brand">
        <tr>
            <td><div class="brand-name">Vape<span> Circuit</span></div></td>
            <td class="brand-meta">
                {{ $title }} export<br>
                {{ $meta ?: 'Generated '.$generatedAt }}<br>
                {{ count($rows) }} {{ count($rows) === 1 ? 'row' : 'rows' }}
            </td>
        </tr>
    </table>
    <div class="accent"></div>
    <h1>{{ $title }}</h1>
    <p class="meta">{{ $meta ?: 'Generated '.$generatedAt }}</p>

    @if (count($rows) === 0)
        <div class="empty">No records match this export.</div>
    @else
        <table class="data">
            <thead>
                <tr>
                    @foreach ($headers as $header)
                        <th>{{ $header }}</th>
                    @endforeach
                </tr>
            </thead>
            <tbody>
                @foreach ($rows as $row)
                    <tr>
                        @foreach ($row as $cell)
                            <td>{{ $cell }}</td>
                        @endforeach
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif

    <div class="footer">Vape Circuit · Nairobi, Kenya · Confirmed on generation {{ $generatedAt }}</div>
</body>
</html>
