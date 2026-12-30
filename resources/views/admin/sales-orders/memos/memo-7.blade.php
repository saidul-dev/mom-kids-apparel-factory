{{-- Memo 7 — corporate: navy and amber diagonal blocks, dot grids, a ruled item table with the logo as a watermark. --}}
@php
    $qty = fn ($v) => rtrim(rtrim(number_format((float) $v, 4), '0'), '.') ?: '0';
    $money = fn ($v) => number_format((float) $v, 2);
    $paid = $order->paidAmount();
    $due = $order->dueAmount();
    $discount = (float) $order->discount;
    $nameBn = $company->name_bn ?: $company->name;
    $status = $order->paymentStatus();
    $statusLabel = ['paid' => 'পরিশোধিত', 'partial' => 'আংশিক পরিশোধ', 'due' => 'বাকি'][$status];
    $initials = collect(preg_split('/\s+/', trim($company->name)))->filter()->take(2)
        ->map(fn ($w) => mb_strtoupper(mb_substr($w, 0, 1)))->implode('');
    // The table is ruled like a pad: blank lines fill it up to eight rows.
    $blankRows = max(0, 8 - $order->items->count());
@endphp
<!DOCTYPE html>
<html lang="bn">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ __('Cash Memo') }} — {{ $order->order_no }}</title>
    <link rel="preconnect" href="https://fonts.bunny.net">
    <link href="https://fonts.bunny.net/css?family=montserrat:500,600,700,800|hind-siliguri:400,500,600,700&display=swap" rel="stylesheet" />
    <style>
        :root {
            --navy: #14213d;
            --amber: #fcb316;
            --ink: #1b2540;
            --muted: #5d6680;
            --rule: #c9cfdd;
            --cell: #eef0f4;
        }
        @page { size: A5 portrait; margin: 0; }
        * { box-sizing: border-box; -webkit-print-color-adjust: exact; print-color-adjust: exact; }
        body { margin: 0; background: #c8ccd4; font-family: 'Hind Siliguri', sans-serif; color: var(--ink); }
        .fig { font-family: 'Montserrat', 'Hind Siliguri', sans-serif; font-weight: 600; font-variant-numeric: tabular-nums; }

        .memo { position: relative; width: 148mm; height: 210mm; margin: 0 auto 30px; background: #fff; overflow: hidden;
                box-shadow: 0 24px 50px -18px rgba(20,33,61,.5); }

        /* ── The geometric ground ───────────────────────────── */
        .shape { position: absolute; pointer-events: none; }
        .shape.navy-top { top: 0; left: 0; width: 100%; height: 25mm; background: var(--navy); clip-path: polygon(0 0, 64% 0, 54% 100%, 0 100%); }
        .shape.amber { top: 25mm; left: 0; width: 55%; height: 112mm; background-color: var(--amber);
                       background-image: radial-gradient(circle, rgba(255,255,255,.35) .35mm, transparent .45mm);
                       background-size: 5mm 5mm; clip-path: polygon(0 0, 98% 0, 0 100%); }
        .shape.navy-low { right: 0; bottom: 0; width: 82%; height: 128mm; background-color: var(--navy);
                          background-image: radial-gradient(circle, rgba(255,255,255,.07) .35mm, transparent .45mm);
                          background-size: 4mm 4mm; clip-path: polygon(100% 0, 100% 100%, 0 100%); }
        .dots { position: absolute; width: 14mm; height: 9mm; background: radial-gradient(circle, var(--navy) .45mm, transparent .55mm) 0 0 / 2.8mm 2.8mm; }
        .dots.light { background-image: radial-gradient(circle, #fff .45mm, transparent .55mm); }

        .layer { position: relative; height: 100%; display: flex; flex-direction: column; padding: 0 9mm; }

        /* ── Header ─────────────────────────────────────────── */
        .top { display: grid; grid-template-columns: 1fr auto; height: 25mm; align-items: center; }
        .brand { display: flex; align-items: center; gap: 3mm; color: #fff; max-width: 78mm; }
        .mark { width: 11mm; height: 11mm; flex-shrink: 0; border-radius: 2mm; background: var(--amber); color: var(--navy); display: grid; place-items: center;
                font: 800 15px 'Montserrat', sans-serif; overflow: hidden; }
        .mark img { width: 100%; height: 100%; object-fit: contain; background: #fff; }
        .name-bn { font-size: 21px; font-weight: 700; line-height: 1.1; }
        .name-en { font: 700 10px 'Montserrat', sans-serif; color: var(--amber); letter-spacing: .08em; }
        .title { text-align: right; align-self: end; padding-bottom: 1mm; }
        .title h1 { margin: 0; font-size: 22px; font-weight: 700; color: var(--navy); line-height: 1; }
        .memo-no { display: flex; align-items: center; justify-content: flex-end; gap: 2mm; margin-top: 2mm; font-size: 10px; color: var(--muted); }
        .memo-no b { background: var(--navy); color: var(--amber); padding: .8mm 2.5mm; font: 700 11px 'Montserrat', sans-serif; }

        .about { margin-top: 3.5mm; font-size: 10px; line-height: 1.55; max-width: 72mm; }
        .about .line { font-weight: 600; margin-bottom: .6mm; }
        .about dl { margin: 0; display: grid; grid-template-columns: auto 1fr; column-gap: 2mm; }
        .about dt { font-weight: 700; } .about dd { margin: 0; }

        /* ── Customer details ───────────────────────────────── */
        .cust-head { display: grid; grid-template-columns: 1fr 50mm; gap: 8mm; margin-top: 4mm; }
        .cust-head span { background: #fff; font-size: 10.5px; font-weight: 700; padding: 1mm 3mm; box-shadow: 0 0 0 .3mm var(--rule); }
        .cust-head .date { background: var(--amber); box-shadow: none; display: flex; justify-content: space-between; }
        .fields { display: grid; grid-template-columns: 1fr 1fr; column-gap: 6mm; row-gap: 1.5mm; margin-top: 2.5mm; font-size: 10px; }
        .fields div { display: flex; gap: 2mm; align-items: baseline; }
        .fields label { color: var(--ink); font-weight: 600; white-space: nowrap; }
        .fields span { flex: 1; border-bottom: .3mm solid var(--rule); font-size: 11.5px; padding: 0 1mm .2mm; min-height: 4.5mm; }
        .fields .who { font-weight: 700; font-size: 12.5px; }
        .fields .wide { grid-column: span 2; }

        /* ── Items ──────────────────────────────────────────── */
        .items { position: relative; margin-top: 4mm; }
        .watermark { position: absolute; left: 50%; top: 58%; transform: translate(-50%, -50%); font: 800 90px 'Montserrat', sans-serif; color: var(--navy); opacity: .06; pointer-events: none; }
        table { position: relative; width: 100%; border-collapse: collapse; table-layout: fixed; background: rgba(255,255,255,.96); }
        col.c1 { width: 13%; } col.c2 { width: 40%; } col.c3 { width: 12%; } col.c4 { width: 15%; } col.c5 { width: 20%; }
        thead th { background: var(--navy); color: #fff; font-size: 10.5px; font-weight: 600; padding: 1.8mm 1.5mm; border: .3mm solid var(--navy); border-right-color: #3a4766; }
        tbody td { height: 7mm; padding: .8mm 1.5mm; border: .3mm solid var(--rule); font-size: 11px; vertical-align: middle; }
        tbody td:first-child { background: var(--cell); text-align: center; }
        th.c, td.c { text-align: center; } td.r { text-align: right; }
        td .item { font-weight: 600; }
        td .size { margin-left: 1mm; font-size: 9.5px; font-weight: 700; color: #b97d00; }
        td .lot { display: block; font: 500 8.5px 'Montserrat', sans-serif; color: var(--muted); line-height: 1.2; }

        /* ── Bottom: signatures on white, totals on navy ───── */
        .bottom { margin-top: auto; display: grid; grid-template-columns: 1fr 62mm; gap: 6mm; padding-bottom: 7mm; align-items: end; }
        .sign { font-size: 10px; font-weight: 600; display: grid; row-gap: 8mm; align-self: start; padding-top: 4mm; max-width: 44mm; }
        .sign div { display: flex; gap: 2mm; align-items: baseline; }
        .sign div::after { content: ""; flex: 1; border-bottom: .3mm solid var(--ink); }
        .totals { color: #fff; }
        .totals h2 { margin: 0 0 1.2mm; font-size: 11px; font-weight: 700; color: var(--amber); }
        .totals .row { display: flex; justify-content: space-between; font-size: 11px; padding: .4mm 0; }
        .totals .grand { background: var(--amber); color: var(--navy); padding: 1.6mm 2.5mm; margin: 1mm 0; align-items: center; }
        .totals .grand span:first-child { font-weight: 700; font-size: 12px; }
        .totals .grand .fig { font-size: 16px; font-weight: 800; }
        .totals .due .fig { color: var(--amber); }
        .totals .words { font-size: 10px; line-height: 1.4; color: #d5dbea; margin-top: 1.2mm; }
        .totals .status { display: inline-block; font-size: 9.5px; font-weight: 700; padding: 0 2mm; border-radius: 99px; background: rgba(255,255,255,.14); color: var(--amber); white-space: nowrap; }
        .thanks { font-size: 10px; color: #fff; opacity: .85; margin-top: 1.5mm; }

        @media print {
            body { background: #fff; }
            .memo { margin: 0; box-shadow: none; height: 209.5mm; }
        }
    </style>
</head>
<body>
    @include('admin.sales-orders.memos._toolbar')

    <article class="memo">
        <div class="shape navy-top" aria-hidden="true"></div>
        <div class="shape amber" aria-hidden="true"></div>
        <div class="shape navy-low" aria-hidden="true"></div>
        <span class="dots" style="top:4mm;left:72mm;width:12mm;height:6mm" aria-hidden="true"></span>
        <span class="dots" style="top:40mm;right:4mm;width:8mm;height:24mm" aria-hidden="true"></span>
        <span class="dots" style="bottom:5mm;left:4mm;width:14mm;height:6mm" aria-hidden="true"></span>
        <span class="dots light" style="bottom:3mm;right:10mm;width:26mm;height:5mm" aria-hidden="true"></span>

        <div class="layer">
            <header class="top">
                <div class="brand">
                    <span class="mark">
                        @if ($company->logo_url)<img src="{{ $company->logo_url }}" alt="">@else{{ $initials }}@endif
                    </span>
                    <div>
                        <div class="name-bn">{{ $nameBn }}</div>
                        @if ($company->name_bn)<div class="name-en">{{ $company->name }}</div>@endif
                    </div>
                </div>
                <div class="title">
                    <h1>ক্যাশ মেমো</h1>
                    <div class="memo-no">মেমো নং <b># {{ $order->order_no }}</b></div>
                </div>
            </header>

            <section class="about">
                @if ($company->business_line)<div class="line">{{ $company->business_line }}</div>@endif
                <dl>
                    @if ($company->proprietor)<dt>প্রোঃ</dt><dd>{{ $company->proprietor }}</dd>@endif
                    @if ($company->address)<dt>ঠিকানাঃ</dt><dd>{{ $company->address }}</dd>@endif
                    @if ($company->phone)<dt>মোবাইলঃ</dt><dd>{{ $company->phone }}</dd>@endif
                </dl>
            </section>

            <div class="cust-head">
                <span>ক্রেতার তথ্য</span>
                <span class="date">তারিখ <b class="fig">{{ $order->order_date->format('d / m / Y') }}</b></span>
            </div>
            <div class="fields">
                <div><label>নামঃ</label><span class="who">{{ $order->party->name }}</span></div>
                <div><label>ফোনঃ</label><span class="fig">{{ $order->party->phone }}</span></div>
                <div class="wide"><label>ঠিকানাঃ</label><span>{{ $order->party->address }}</span></div>
            </div>

            <section class="items">
                <span class="watermark" aria-hidden="true">{{ $initials }}</span>
                <table>
                    <colgroup><col class="c1"><col class="c2"><col class="c3"><col class="c4"><col class="c5"></colgroup>
                    <thead>
                        <tr><th class="c">সংখ্যা</th><th>মালের বিবরণ</th><th class="c">পিছ</th><th class="c">দর</th><th class="c">টাকা</th></tr>
                    </thead>
                    <tbody>
                        @foreach ($order->items as $i => $item)
                        <tr>
                            <td class="fig">{{ $i + 1 }}</td>
                            <td>
                                <span class="item">{{ $item->product->name }}</span>@if ($item->productVariant)<span class="size">{{ $item->productVariant->label }}</span>@endif
                                @if ($item->lot)<span class="lot">{{ $item->lot->lot_no }}</span>@endif
                            </td>
                            <td class="c fig">{{ $qty($item->quantity) }}</td>
                            <td class="r fig">{{ $money($item->unit_price) }}</td>
                            <td class="r fig">{{ $money($item->line_total) }}</td>
                        </tr>
                        @endforeach
                        @for ($b = 0; $b < $blankRows; $b++)
                        <tr><td></td><td></td><td></td><td></td><td></td></tr>
                        @endfor
                    </tbody>
                </table>
            </section>

            <section class="bottom">
                <div class="sign">
                    <div>ক্রেতার স্বাক্ষর</div>
                    <div>বিক্রেতার স্বাক্ষর</div>
                </div>
                <div class="totals">
                    <h2>হিসাব <span class="status">{{ $statusLabel }}</span></h2>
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
                    <div class="words">কথায়ঃ {{ \App\Support\AmountInWords::bangla((float) $order->total) }}</div>
                    <div class="thanks">আমাদের সাথে কেনাকাটার জন্য ধন্যবাদ</div>
                </div>
            </section>
        </div>
    </article>
</body>
</html>
