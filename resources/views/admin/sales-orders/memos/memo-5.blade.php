{{-- Memo 5 — the clothesline: little garments pegged on a line across the top, soft colours for a kidswear shop. --}}
@php
    $qty = fn ($v) => rtrim(rtrim(number_format((float) $v, 4), '0'), '.') ?: '0';
    $money = fn ($v) => number_format((float) $v, 2);
    $paid = $order->paidAmount();
    $due = $order->dueAmount();
    $discount = (float) $order->discount;
    $nameBn = $company->name_bn ?: $company->name;
    $status = $order->paymentStatus();
    $statusLabel = ['paid' => 'পরিশোধিত', 'partial' => 'আংশিক পরিশোধ', 'due' => 'বাকি'][$status];

    // The line sags like a real one: y = 14 + 52·t·(1 − t) along a 560-wide strip.
    $sag = fn ($t) => 14 + 52 * $t * (1 - $t);
    $garments = [
        ['t' => .09, 'fill' => '#f4a58c', 'd' => 'M-20 2 L-12 0 Q0 9 12 0 L20 2 L30 12 L23 19 L18 15 L18 36 Q18 44 10 48 L4 52 L-4 52 L-10 48 Q-18 44 -18 36 L-18 15 L-23 19 L-30 12 Z'], // onesie
        ['t' => .27, 'fill' => '#8ed1b4', 'd' => 'M-9 0 L9 0 L11 8 L9 15 L27 50 Q0 56 -27 50 L-9 15 L-11 8 Z'],                                                        // frock
        ['t' => .47, 'fill' => '#7fc3ea', 'd' => 'M-12 0 L-5 3 L5 3 L12 0 L26 9 L20 18 L15 14 L15 46 L-15 46 L-15 14 L-20 18 L-26 9 Z'],                             // shirt
        ['t' => .64, 'fill' => '#f6d66b', 'd' => 'M-7 0 L7 0 L7 22 L16 29 Q21 37 13 39 L-3 39 Q-9 39 -9 31 L-7 22 Z'],                                               // sock
        ['t' => .79, 'fill' => '#bba8ea', 'd' => 'M-22 0 L22 0 L22 18 L12 44 L2 44 L0 22 L-2 44 L-12 44 L-22 18 Z'],                                                  // dungarees
        ['t' => .93, 'fill' => '#f4a58c', 'd' => 'M-7 0 L7 0 L7 22 L16 29 Q21 37 13 39 L-3 39 Q-9 39 -9 31 L-7 22 Z'],                                               // the other sock
    ];
@endphp
<!DOCTYPE html>
<html lang="bn">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ __('Cash Memo') }} — {{ $order->order_no }}</title>
    <link rel="preconnect" href="https://fonts.bunny.net">
    <link href="https://fonts.bunny.net/css?family=baloo-da-2:500,600,700,800|hind-siliguri:400,500,600&display=swap" rel="stylesheet" />
    <style>
        :root {
            --navy: #1f3557;   /* text */
            --sky: #e3f2fb;    /* the sky behind the line, the scalloped hem */
            --peach: #f4a58c;  /* the memo sticker, the due amount */
            --mint: #e4f5ed;   /* customer card */
            --butter: #fbe9a6; /* the total */
            --muted: #6b7c93;
            --hair: #e2e8f0;
        }
        @page { size: A5 portrait; margin: 0; }
        * { box-sizing: border-box; -webkit-print-color-adjust: exact; print-color-adjust: exact; }
        body { margin: 0; background: #cfe3ef; font-family: 'Hind Siliguri', sans-serif; color: var(--navy); }
        .round { font-family: 'Baloo Da 2', 'Hind Siliguri', sans-serif; }
        .fig { font-family: 'Baloo Da 2', sans-serif; font-weight: 600; font-variant-numeric: tabular-nums; }

        .memo { position: relative; width: 148mm; min-height: 210mm; margin: 0 auto 30px; background: #fff;
                display: flex; flex-direction: column; box-shadow: 0 24px 50px -18px rgba(31,53,87,.45); overflow: hidden; }

        /* ── The line ───────────────────────────────────────── */
        .sky { background: linear-gradient(var(--sky), #fff); }
        .sky svg { display: block; width: 100%; height: auto; }

        /* ── Masthead ───────────────────────────────────────── */
        .head { display: grid; grid-template-columns: 1fr auto; gap: 4mm; padding: 0 10mm; align-items: start; margin-top: -2mm; }
        .name-bn { font: 800 34px/1.05 'Baloo Da 2', sans-serif; }
        .name-en { font: 600 15px/1.2 'Baloo Da 2', sans-serif; color: var(--muted); }
        .line { font-size: 11px; margin-top: 1.2mm; }
        .contact { font-size: 10.5px; line-height: 1.55; margin-top: 1.2mm; color: #43546e; }
        .contact b { font-weight: 600; color: var(--navy); }
        .sticker { margin-top: 2mm; transform: rotate(-5deg); background: var(--peach); color: #fff; border-radius: 4mm; padding: 2.2mm 4mm 2mm; text-align: center;
                   box-shadow: 0 2px 0 #d9826a; }
        .sticker .t1 { font: 800 15px/1.1 'Baloo Da 2', sans-serif; }
        .sticker .t2 { font: 600 11px/1.2 'Baloo Da 2', sans-serif; opacity: .95; }

        /* ── Customer and memo facts ────────────────────────── */
        .facts { display: grid; grid-template-columns: 1fr 42mm; gap: 3mm; padding: 4.5mm 10mm 0; }
        .card { margin: 0; border-radius: 4mm; padding: 2.6mm 3.5mm; display: grid; grid-template-columns: auto 1fr; column-gap: 2.5mm; row-gap: .8mm; align-items: baseline; }
        .card dt { font-size: 10.5px; color: var(--muted); }
        .card dd { margin: 0; font-size: 12px; }
        .card.who { background: var(--mint); }
        .card.who dd:first-of-type { font: 700 15px/1.2 'Baloo Da 2', sans-serif; }
        .card.memo-no { background: var(--sky); }
        .card.memo-no dd { text-align: right; }
        .status { font-size: 10px; font-weight: 600; padding: 0 2mm; border-radius: 99px; color: #fff; }
        .status.paid { background: #3d9a6e; } .status.partial { background: #e09a2e; } .status.due { background: #e06c52; }

        /* ── Items ──────────────────────────────────────────── */
        .items { flex: 1; padding: 4.5mm 10mm 0; }
        table { width: 100%; border-collapse: collapse; table-layout: fixed; }
        col.c1 { width: 9%; } col.c2 { width: 46%; } col.c3 { width: 11%; } col.c4 { width: 15%; } col.c5 { width: 19%; }
        thead th { font: 600 11px 'Baloo Da 2', 'Hind Siliguri', sans-serif; color: var(--muted); text-align: left; padding: 0 1.5mm 1.2mm; border-bottom: 1.5px solid var(--navy); }
        th.c, td.c { text-align: center; } th.r, td.r { text-align: right; }
        tbody td { padding: 2mm 1.5mm; border-bottom: 1px solid var(--hair); font-size: 12px; vertical-align: top; }
        .dot { display: inline-grid; place-items: center; width: 5.5mm; height: 5.5mm; border-radius: 50%; font: 700 10.5px 'Baloo Da 2', sans-serif; color: var(--navy); }
        td .item { font-weight: 600; }
        td .size { margin-left: 1.5mm; font: 600 10px 'Baloo Da 2', sans-serif; background: var(--sky); padding: 0 1.6mm; border-radius: 99px; }
        td .lot { display: block; font-size: 9.5px; color: var(--muted); }

        /* ── Totals ─────────────────────────────────────────── */
        .close { display: grid; grid-template-columns: 1fr 50mm; gap: 5mm; padding: 4mm 10mm 0; align-items: start; }
        .words small { display: block; font-size: 10px; color: var(--muted); }
        .words p { margin: .5mm 0 0; font: 600 13px/1.4 'Baloo Da 2', sans-serif; }
        .sums .row { display: flex; justify-content: space-between; padding: .5mm 1mm; font-size: 11.5px; }
        .sums .grand { background: var(--butter); border-radius: 4mm; padding: 2mm 3.5mm; margin: 1mm 0; align-items: center; }
        .sums .grand span:first-child { font: 700 13px 'Baloo Da 2', sans-serif; }
        .sums .grand .fig { font-size: 20px; font-weight: 800; }
        .sums .due .fig { color: #d4583c; }

        .sign { display: flex; justify-content: space-between; padding: 12mm 10mm 0; font-size: 11px; color: var(--muted); }
        .sign div { width: 38mm; border-top: 1.4px solid var(--navy); padding-top: 1mm; text-align: center; }

        /* ── Scalloped hem ──────────────────────────────────── */
        .hem { margin-top: 5mm; background: var(--sky); padding: 3mm 10mm 3.5mm; position: relative; text-align: center; font: 600 12.5px 'Baloo Da 2', sans-serif; }
        .hem::before { content: ""; position: absolute; left: 0; right: 0; top: -3mm; height: 3mm;
                       background: radial-gradient(circle at 3mm 3mm, var(--sky) 3mm, transparent 3.1mm) 0 0 / 6mm 6mm repeat-x; }

        @media print {
            body { background: #fff; }
            .memo { margin: 0; box-shadow: none; min-height: 209.5mm; }
        }
    </style>
</head>
<body>
    @include('admin.sales-orders.memos._toolbar')

    <article class="memo">
        <div class="sky" aria-hidden="true">
            <svg viewBox="0 0 560 92">
                <path d="M-4 14 Q280 66 564 14" fill="none" stroke="#9fb4c8" stroke-width="1.6"/>
                @foreach ($garments as $g)
                    @php $x = 560 * $g['t']; $y = $sag($g['t']); @endphp
                    <g transform="translate({{ round($x, 1) }} {{ round($y + 1, 1) }})">
                        <path d="{{ $g['d'] }}" fill="{{ $g['fill'] }}" stroke="#1f3557" stroke-opacity=".18" stroke-width="1"/>
                        <rect x="-3" y="-5" width="6" height="10" rx="1.5" fill="#c79a62"/>
                    </g>
                @endforeach
            </svg>
        </div>

        <header class="head">
            <div>
                <div class="name-bn">{{ $nameBn }}</div>
                @if ($company->name_bn)
                    <div class="name-en">{{ $company->name }}</div>
                @endif
                @if ($company->business_line)
                    <div class="line">{{ $company->business_line }}</div>
                @endif
                <div class="contact">
                    @if ($company->proprietor)<div>প্রোঃ <b>{{ $company->proprietor }}</b></div>@endif
                    @if ($company->address)<div>{{ $company->address }}</div>@endif
                    @if ($company->phone)<div>মোবাইলঃ <b>{{ $company->phone }}</b></div>@endif
                </div>
            </div>
            <div class="sticker">
                <div class="t1">ক্যাশ মেমো</div>
                <div class="t2">{{ $order->order_no }}</div>
            </div>
        </header>

        <section class="facts">
            <dl class="card who">
                <dt>নামঃ</dt><dd>{{ $order->party->name }}</dd>
                <dt>ঠিকানাঃ</dt><dd>{{ $order->party->address ?: '—' }}</dd>
                @if ($order->party->phone)<dt>ফোনঃ</dt><dd class="fig">{{ $order->party->phone }}</dd>@endif
            </dl>
            <dl class="card memo-no">
                <dt>মেমো নং</dt><dd class="fig">{{ $order->order_no }}</dd>
                <dt>তারিখ</dt><dd class="fig">{{ $order->order_date->format('d/m/Y') }}</dd>
                <dt>অবস্থা</dt><dd><span class="status {{ $status }}">{{ $statusLabel }}</span></dd>
            </dl>
        </section>

        @php $dots = ['#fbd9cd', '#d3efe2', '#d6ecf9', '#fbefc0', '#e6defa']; @endphp
        <section class="items">
            <table>
                <colgroup><col class="c1"><col class="c2"><col class="c3"><col class="c4"><col class="c5"></colgroup>
                <thead>
                    <tr><th class="c">সংখ্যা</th><th>মালের বিবরণ</th><th class="c">পিছ</th><th class="r">দর</th><th class="r">টাকা</th></tr>
                </thead>
                <tbody>
                    @foreach ($order->items as $i => $item)
                    <tr>
                        <td class="c"><span class="dot" style="background:{{ $dots[$i % 5] }}">{{ $i + 1 }}</span></td>
                        <td>
                            <span class="item">{{ $item->product->name }}</span>@if ($item->productVariant)<span class="size">{{ $item->productVariant->label }}</span>@endif
                            @if ($item->lot)<span class="lot">{{ $item->lot->lot_no }}</span>@endif
                        </td>
                        <td class="c fig">{{ $qty($item->quantity) }}</td>
                        <td class="r fig">{{ $money($item->unit_price) }}</td>
                        <td class="r fig">{{ $money($item->line_total) }}</td>
                    </tr>
                    @endforeach
                </tbody>
            </table>
        </section>

        <section class="close">
            <div class="words">
                <small>টাকা (কথায়)</small>
                <p>{{ \App\Support\AmountInWords::bangla((float) $order->total) }}</p>
            </div>
            <div class="sums">
                @if ($discount > 0)
                <div class="row"><span>মোট</span><span class="fig">{{ $money($order->subtotal) }}</span></div>
                <div class="row"><span>ছাড়</span><span class="fig">− {{ $money($discount) }}</span></div>
                <div class="row grand"><span>সর্বমোট</span><span class="fig">{{ $money($order->total) }}</span></div>
                @else
                <div class="row grand"><span>মোট</span><span class="fig">{{ $money($order->total) }}</span></div>
                @endif
                @if ($paid > 0)
                <div class="row"><span>জমা</span><span class="fig">{{ $money($paid) }}</span></div>
                <div class="row due"><span>বাকি</span><span class="fig">{{ $money($due) }}</span></div>
                @endif
            </div>
        </section>

        <section class="sign">
            <div>ক্রেতার স্বাক্ষর</div>
            <div>বিক্রেতার স্বাক্ষর</div>
        </section>

        <footer class="hem">আমাদের সাথে কেনাকাটার জন্য ধন্যবাদ</footer>
    </article>
</body>
</html>
