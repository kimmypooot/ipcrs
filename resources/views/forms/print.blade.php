<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $form['kind'] }} #{{ $form['id'] }} — {{ $form['owner']['name'] }}</title>
    <style>
        @page { size: 14in 8.5in; margin: 0.35in; }
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body { font-family: Arial, Helvetica, sans-serif; font-size: 8pt; line-height: 1.1; color: #000; padding: 0.35in; background: #fff; }
        .actions { margin-bottom: 10px; font-size: 10pt; }
        .actions a, .actions button { margin-right: 8px; font-size: 10pt; }
        h1 { text-align: center; font-size: 12pt; font-weight: bold; margin: 0 0 8px; text-transform: uppercase; }
        .intro { margin: 10px 0; line-height: 1.4; text-align: center; font-weight: bold; }
        .sign-line { text-align: right; padding: 6px; margin: 8px 0; }
        .sign-line div { border-top: 1px solid #000; width: 26%; margin: 60px 0 0 auto; padding: 2px; text-align: center; font-size: 6pt; font-weight: bold; }
        .date-line { text-align: right; margin-bottom: 4px; }
        .date-line span { width: 16%; display: inline-block; border-bottom: 1px solid #000; }
        .sig { width: 100%; border-collapse: collapse; margin-bottom: 10px; }
        .sig td { border: 1px solid #000; padding: 0; vertical-align: top; }
        .sig-label { font-weight: bold; padding: 2px 5px; height: 15px; border-bottom: 1px solid #000; }
        .sig-space { height: 45px; }
        .sig-space-half { height: 22px; }
        .sig-sub { border-top: 1px solid #000; text-align: center; font-size: 6pt; padding: 2px 0; font-weight: bold; }
        .sig-sub-2 { border-bottom: 1px solid #000; text-align: center; font-size: 6pt; padding: 3px 0; font-weight: bold; }
        .date-cell { width: 40px; font-weight: bold; }
        .content-cell { width: 45%; }
        .scale { margin-left: auto; border-collapse: collapse; width: 20%; margin-top: 10px; margin-bottom: 10px; }
        .scale td { border: 1px solid #000; }
        .scale .vert { width: 18px; text-align: center; vertical-align: middle; font-size: 7pt; font-weight: bold; }
        .scale .vert span { display: block; transform: rotate(270deg); white-space: nowrap; width: 20px; }
        .scale .list { border-left: none; padding: 1px 4px; font-size: 8pt; line-height: 1.3; }
        .scale .list span { display: block; }
        table.grid { width: 100%; border-collapse: collapse; font-size: 7pt; }
        table.grid thead { display: table-header-group; background: #f2f2f2; }
        table.grid th, table.grid td { border: 1px solid #000; padding: 3px; text-align: left; vertical-align: top; }
        table.grid th { font-weight: bold; text-align: center; font-size: 6pt; }
        .section { background: #dbe5f1; font-weight: bold; }
        .empty td { height: 32px; }
        .final td { background: #f2f2f2; font-weight: bold; text-align: center; height: 25px; }
        .comments { min-height: 40px; white-space: pre-line; }
        .legend { font-size: 6pt; margin-top: 10px; padding-top: 4px; }
        .legend span { margin-left: 10px; }
        @media print { .actions { display: none; } body { padding: 0; } }
    </style>
</head>
<body>
@php
    $fields = $form['fields'];

    // Columns as the legacy sheet counts them: a group is one column per active sub-field.
    $subs = fn (array $f) => array_values(array_filter($f['sub_fields'] ?? [], fn ($s) => $s['active'] ?? true));
    $isGroup = fn (array $f) => ($f['data_type'] ?? '') === 'field_group';
    $columns = 0;
    $ratings = [];
    foreach ($fields as $f) {
        $span = $isGroup($f) ? count($subs($f)) : 1;
        $columns += $span;
        if (str_starts_with($f['field_key'], 'rating') && $isGroup($f)) {
            $ratings[] = ['start' => $columns - $span, 'end' => $columns];
        }
    }
    $hasGroups = collect($fields)->contains(fn ($f) => $isGroup($f) && count($subs($f)) > 0);

    $show = fn ($v) => is_array($v) ? implode(', ', $v) : (string) ($v ?? '');
    $upper = fn (?string $s) => $s !== null && $s !== '' ? mb_strtoupper($s) : null;

    $ownerName = $upper($form['owner']['name']) ?? '(Name and Position)';
    $ownerPosition = $form['owner']['position'] ?? '(Position)';
    $supName = $upper($form['supervisor']['name'] ?? null) ?? '';
    $supPosition = $form['supervisor']['position'] ?? '';
    $headName = $upper($form['office_head']['name'] ?? null) ?? '(Head of Office)';
    $headPosition = $form['office_head']['position'] ?? '(Position)';
@endphp
    @unless ($pdf ?? false)
    <p class="actions">
        <button onclick="window.print()">Print</button>
        <a href="?section=target">Targets only</a>
        <a href="?">Targets and accomplishments</a>
        <a href="{{ route('forms.export', [$form['id'], 'pdf']) }}">Download PDF</a>
        <a href="{{ route('forms.export', [$form['id'], 'xlsx']) }}">Download Excel</a>
    </p>
    @endunless

    <h1>{{ $form['title'] }} ({{ $form['kind'] }})</h1>

    <div class="intro">
        I, {{ $ownerPosition }} {{ $ownerName }}, commit to deliver and agree to be rated on the attainment of the following targets in accordance with the indicated measures for the period {{ $form['period'] }}.
    </div>

    <div class="sign-line"><div>{{ $ownerName }}</div></div>
    <div class="date-line">Date: <span></span></div>

    <table class="sig">
        <tr>
            <td class="content-cell">
                <div class="sig-label">Reviewed by:</div>
                <div class="sig-space"></div>
                <div class="sig-sub">{{ $supName }}</div>
                <div class="sig-sub">{{ $supPosition }}</div>
            </td>
            <td class="date-cell"><div class="sig-label">Date</div><div class="sig-space"></div></td>
            <td class="content-cell">
                <div class="sig-label">Approved by:</div>
                <div class="sig-space"></div>
                <div class="sig-sub">{{ $headName }}</div>
                <div class="sig-sub">{{ $headPosition }}</div>
            </td>
            <td class="date-cell"><div class="sig-label">Date</div><div class="sig-space"></div></td>
        </tr>
    </table>

    <table class="scale">
        <tr>
            <td class="vert"><span>Rating Scale</span></td>
            <td class="list">
                <span>5 – Outstanding</span>
                <span>4 – Very Satisfactory</span>
                <span>3 – Satisfactory</span>
                <span>2 – Unsatisfactory</span>
                <span>1 – Poor</span>
            </td>
        </tr>
    </table>

    <table class="grid">
        <thead>
            <tr>
                @foreach ($fields as $f)
                    @if ($isGroup($f))
                        @if (count($subs($f)))<th colspan="{{ count($subs($f)) }}">{{ $f['label'] }}</th>@endif
                    @else
                        <th @if ($hasGroups) rowspan="2" @endif>{{ $f['label'] }}</th>
                    @endif
                @endforeach
            </tr>
            @if ($hasGroups)
                <tr>
                    @foreach ($fields as $f)
                        @if ($isGroup($f))@foreach ($subs($f) as $s)<th>{{ $s['label'] }}</th>@endforeach @endif
                    @endforeach
                </tr>
            @endif
        </thead>
        <tbody>
            @foreach ($form['functions'] as $fn)
                @php($rows = $form['data'][$fn['key']] ?? [])
                <tr class="section"><td colspan="{{ $columns }}">{{ $fn['name'] }} ({{ $fn['percent'] }}%)</td></tr>

                @forelse ($rows as $row)
                    <tr>
                        @foreach ($fields as $f)
                            @if ($isGroup($f))
                                @foreach ($subs($f) as $s)<td>{{ $show(($row[$f['field_key']] ?? [])[$s['field_key']] ?? '') }}</td>@endforeach
                            @else
                                <td style="white-space: pre-line">{{ $show($row[$f['field_key']] ?? '') }}</td>
                            @endif
                        @endforeach
                    </tr>
                @empty
                    @for ($i = 0; $i < 3; $i++)
                        <tr class="empty">@for ($c = 0; $c < $columns; $c++)<td></td>@endfor</tr>
                    @endfor
                @endforelse
            @endforeach

            <tr class="final">
                @php($cursor = 0)
                @foreach ($ratings as $n => $r)
                    @if ($r['start'] - $cursor > 0)<td colspan="{{ $r['start'] - $cursor }}">{{ $n === 0 ? 'Final Average Rating' : '' }}</td>@endif
                    <td colspan="{{ $r['end'] - $r['start'] }}">{{ $form['final'] !== null ? $form['final'] : '' }}</td>
                    @php($cursor = $r['end'])
                @endforeach
                @if ($cursor < $columns)<td colspan="{{ $columns - $cursor }}">{{ $ratings ? '' : 'Final Average Rating '.($form['final'] ?? '') }}</td>@endif
            </tr>
            <tr><td colspan="{{ $columns }}" style="font-weight: bold">Comments and Recommendations for Development Purpose</td></tr>
            <tr><td colspan="{{ $columns }}"><div class="comments">{{ $form['data']['comments'] ?? '' }}</div></td></tr>
        </tbody>
    </table>

    <table class="sig" style="margin-top: 0; border-top: none">
        <tr>
            <td class="content-cell" style="width: 28%; border-top: none">
                <div class="sig-label">Discussed with:</div>
                <div class="sig-space"></div>
                <div class="sig-sub">{{ $ownerName }}</div>
                <div class="sig-sub">{{ $ownerPosition }}</div>
            </td>
            <td class="date-cell" style="border-top: none"><div class="sig-label">Date</div><div class="sig-space"></div></td>
            <td class="content-cell" style="width: 28%; border-top: none">
                <div class="sig-label">Assessed by:</div>
                <div class="sig-sub-2"><p>I certify that I discussed my assessment of the performance with the employee</p></div>
                <div class="sig-space-half"></div>
                <div class="sig-sub">{{ $supName }}</div>
                <div class="sig-sub">{{ $supPosition }}</div>
            </td>
            <td class="date-cell" style="border-top: none"><div class="sig-label">Date</div><div class="sig-space"></div></td>
            <td class="content-cell" style="width: 28%; border-top: none">
                <div class="sig-label">Final Rating by:</div>
                <div class="sig-space"></div>
                <div class="sig-sub">{{ $headName }}</div>
                <div class="sig-sub">{{ $headPosition }}</div>
            </td>
            <td class="date-cell" style="border-top: none"><div class="sig-label">Date</div><div class="sig-space"></div></td>
        </tr>
    </table>

    <div class="legend">
        Legend:
        <span>1 - Quality</span><span>2 - Efficiency</span><span>3 - Timeliness</span><span>4 - Average</span>
    </div>
</body>
</html>
