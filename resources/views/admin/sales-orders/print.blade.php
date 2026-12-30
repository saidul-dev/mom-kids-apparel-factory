@php
    $qty = fn ($v) => rtrim(rtrim(number_format((float) $v, 4), '0'), '.') ?: '0';
    $money = fn ($v) => number_format((float) $v, 2);
    $paid = $order->paidAmount();
    $due = $order->dueAmount();
    $discount = (float) $order->discount;
    $nameBn = $company->name_bn ?: $company->name;
@endphp
<!DOCTYPE html>
<html lang="bn">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ __('Cash Memo') }} — {{ $order->order_no }}</title>
    <link rel="preconnect" href="https://fonts.bunny.net">
    <link href="https://fonts.bunny.net/css?family=hind-siliguri:400,500,600,700|galada:400|figtree:600,800&display=swap" rel="stylesheet" />
    <style>
        @page { size: A5 portrait; margin: 6mm; }
        * { box-sizing: border-box; -webkit-print-color-adjust: exact; print-color-adjust: exact; }
        body { margin: 0; background: #e5e7eb; font-family: 'Hind Siliguri', 'Figtree', sans-serif; color: #2b2350; }
        .toolbar { display: flex; justify-content: center; gap: 10px; padding: 14px; }
        .toolbar a, .toolbar button { font: 600 14px 'Figtree', sans-serif; border-radius: 8px; padding: 9px 18px; cursor: pointer; text-decoration: none; }
        .toolbar a { background: #fff; color: #475569; border: 1px solid #cbd5e1; }
        .toolbar button { background: #0b2a6f; color: #fff; border: 0; }

        .memo { position: relative; width: 148mm; min-height: 200mm; margin: 0 auto 24px; background: #fbfaf2; display: flex; box-shadow: 0 10px 30px rgba(0,0,0,.15); }
        .band { width: 12mm; background: #4b3f8c; position: relative; flex-shrink: 0; }
        .band span { position: absolute; left: 50%; top: 58%; transform: translate(-50%, -50%) rotate(-90deg); white-space: nowrap;
                     font: italic 600 26px Georgia, 'Times New Roman', serif; color: #fff; letter-spacing: 1px; }
        .page { flex: 1; display: flex; flex-direction: column; min-width: 0; }

        .head { background: #dcebb5; padding: 3mm 4mm 2mm; position: relative; }
        .bismillah { text-align: center; font-size: 11px; font-weight: 600; color: #3f3470; }
        .badge { position: absolute; right: 0; top: 0; background: #4b3f8c; color: #fff; font-weight: 700; font-size: 15px; padding: 1.5mm 4mm; }
        .brand { display: flex; align-items: center; gap: 3mm; margin-top: 1mm; }
        .logo { width: 20mm; height: 17mm; flex-shrink: 0; display: grid; place-items: center; }
        .logo img, .logo svg { max-width: 100%; max-height: 100%; }
        .brand-text { flex: 1; min-width: 0; text-align: center; }
        .name-bn { font-family: 'Galada', 'Hind Siliguri', sans-serif; font-size: 34px; line-height: 1.05; color: #fff; -webkit-text-stroke: 1.4px #4b3f8c; text-shadow: 2px 2px 0 #4b3f8c; }
        .name-en { font: 800 22px 'Figtree', sans-serif; letter-spacing: 3px; color: #8a7fc4; -webkit-text-stroke: .8px #4b3f8c; text-transform: none; }
        .line { font-size: 10.5px; font-weight: 600; color: #2b2350; margin-top: .5mm; }
        .proprietor { display: inline-block; margin-top: 1mm; background: #2f9b57; color: #fff; font-weight: 600; font-size: 11px; border-radius: 999px; padding: .4mm 4mm; border: 1.5px solid #fff; box-shadow: 0 0 0 1px #2f9b57; }
        .contact { display: flex; align-items: flex-end; gap: 3mm; margin-top: 1mm; }
        .memo-no { font-size: 12px; font-weight: 600; white-space: nowrap; }
        .memo-no b { font: 700 15px 'Figtree', sans-serif; letter-spacing: .5px; }
        .address { flex: 1; text-align: center; font-size: 11.5px; font-weight: 600; line-height: 1.35; }
        .date { display: flex; justify-content: flex-end; align-items: center; gap: 1.5mm; margin-top: 1.5mm; font-size: 12px; font-weight: 600; }
        .date span.box { display: inline-block; min-width: 13mm; padding: .6mm 1.5mm; text-align: center; border: 1px solid #94a3b8; font: 600 12px 'Figtree', sans-serif; }

        .party { padding: 2mm 3mm 0; }
        .bar { display: flex; align-items: stretch; border: 1px solid #4b3f8c; margin-bottom: 1.5mm; min-height: 7mm; }
        .bar .tag { color: #fff; font-weight: 700; font-size: 13px; padding: 0 5mm 0 2mm; display: flex; align-items: center; clip-path: polygon(0 0, 100% 0, 85% 100%, 0 100%); }
        .bar .val { flex: 1; padding: .5mm 2mm; font-size: 13px; font-weight: 600; display: flex; align-items: center; }
        .bar.name .tag { background: #4b3f8c; } .bar.name .val { background: #ddd2ee; }
        .bar.addr { border-color: #1f8fd0; } .bar.addr .tag { background: #1f8fd0; } .bar.addr .val { background: #d7eef8; }

        .grid { margin: 0 3mm; position: relative; flex: 1; display: flex; flex-direction: column; min-height: 100mm; border: 1px solid #4b3f8c; }
        .stripes { position: absolute; inset: 0; display: grid; grid-template-columns: 9% 45% 14% 13% 19%; pointer-events: none; }
        .stripes div:nth-child(1) { background: #cfe9f7; } .stripes div:nth-child(2) { background: #f7e8ec; }
        .stripes div:nth-child(3) { background: #aaa1cf; } .stripes div:nth-child(4) { background: #f2dbe8; }
        .stripes div:nth-child(5) { background: #f4f7e2; }
        table { position: relative; width: 100%; border-collapse: collapse; table-layout: fixed; }
        col.c1 { width: 9%; } col.c2 { width: 45%; } col.c3 { width: 14%; } col.c4 { width: 13%; } col.c5 { width: 19%; }
        th { background: #5a4a93; color: #fff; font-size: 13px; font-weight: 700; padding: 1.3mm 1mm; border-right: 1px solid #7d6fb6; }
        td { font-size: 12px; padding: 1.2mm 1.5mm; vertical-align: top; border-right: 1px solid rgba(75,63,140,.25); }
        td.n { text-align: right; font-family: 'Figtree', sans-serif; font-weight: 600; }
        td.c { text-align: center; font-family: 'Figtree', sans-serif; }
        td small { display: block; color: #6b6394; font-size: 10px; }

        .totals { display: flex; align-items: flex-end; gap: 2mm; margin: 0 3mm; }
        .words { flex: 1; font-size: 12px; font-weight: 600; padding: 1.5mm 0; }
        .words em { font-style: normal; font-weight: 500; border-bottom: 1.5px dotted #2b2350; padding: 0 1mm; }
        .sum { width: 32%; }
        .sum .row { display: flex; border: 1px solid #4b3f8c; border-top: 0; }
        .sum .row:first-child { border-top: 1px solid #4b3f8c; }
        .sum .k { width: 50%; padding: .8mm 1.5mm; font-size: 12px; font-weight: 700; background: #ece7f7; }
        .sum .v { width: 50%; padding: .8mm 1.5mm; text-align: right; font: 600 12px 'Figtree', sans-serif; background: #fbfaf2; }
        .sum .row.total .k { background: #d93a3a; color: #fff; font-size: 14px; }
        .sum .row.total .v { font-size: 14px; font-weight: 800; }

        .sign { display: flex; justify-content: space-between; align-items: flex-end; margin: 9mm 5mm 3mm; font-size: 12.5px; font-weight: 700; }
        .sign div { border-top: 1px solid #2b2350; padding-top: .8mm; min-width: 32mm; text-align: center; }
        .strip { display: flex; height: 2.5mm; } .strip i { flex: 1; }

        @media print {
            body { background: #fff; }
            .toolbar { display: none; }
            .memo { margin: 0; box-shadow: none; width: 100%; min-height: 196mm; }
            .grid { min-height: 40mm; }
            .sign { margin-top: 6mm; }
        }
    </style>
</head>
<body>
    <div class="toolbar">
        <a href="{{ route('sales-orders.show', $order) }}">{{ __('Back') }}</a>
        <button type="button" onclick="window.print()">{{ __('Print') }}</button>
    </div>

    <div class="memo">
        <div class="band"><span>{{ $company->name }}</span></div>

        <div class="page">
            <div class="head">
                <div class="bismillah">বিস্‌মিল্লাহির রাহ্‌মানির রাহিম</div>
                <div class="badge">ক্যাশ মেমো</div>

                <div class="brand">
                    <div class="logo">
                        @if ($company->logo_url)
                            <img src="{{ $company->logo_url }}" alt="">
                        @else
                            <x-application-logo class="h-full w-full" />
                        @endif
                    </div>
                    <div class="brand-text">
                        <div class="name-bn">{{ $nameBn }}</div>
                        @if ($company->name_bn)
                            <div class="name-en">{{ $company->name }}</div>
                        @endif
                        @if ($company->business_line)
                            <div class="line">{{ $company->business_line }}</div>
                        @endif
                        @if ($company->proprietor)
                            <div class="proprietor">প্রোঃ {{ $company->proprietor }}</div>
                        @endif
                    </div>
                </div>

                <div class="contact">
                    <div class="memo-no">নং <b>{{ $order->order_no }}</b></div>
                    <div class="address">
                        @if ($company->address)<div>{{ $company->address }}</div>@endif
                        @if ($company->phone)<div>মোবাইলঃ {{ $company->phone }}</div>@endif
                    </div>
                </div>

                <div class="date">
                    তারিখঃ
                    <span class="box" style="background:#f8dcc3">{{ $order->order_date->format('d') }}</span>
                    <span class="box" style="background:#cfe9f7">{{ $order->order_date->format('m') }}</span>
                    <span class="box" style="background:#d9efd3">{{ $order->order_date->format('Y') }}</span>
                </div>
            </div>

            <div class="party">
                <div class="bar name"><span class="tag">নামঃ</span><span class="val">{{ $order->party->name }}@if ($order->party->phone)&nbsp;·&nbsp;{{ $order->party->phone }}@endif</span></div>
                <div class="bar addr"><span class="tag">ঠিকানাঃ</span><span class="val">{{ $order->party->address }}</span></div>
            </div>

            <div class="grid">
                <div class="stripes"><div></div><div></div><div></div><div></div><div></div></div>
                <table>
                    <colgroup><col class="c1"><col class="c2"><col class="c3"><col class="c4"><col class="c5"></colgroup>
                    <thead>
                        <tr><th>সংখ্যা</th><th>মালের বিবরণ</th><th>পিছ</th><th>দর</th><th>টাকা</th></tr>
                    </thead>
                    <tbody>
                        @foreach ($order->items as $i => $item)
                        <tr>
                            <td class="c">{{ $i + 1 }}</td>
                            <td>
                                {{ $item->product->name }}@if ($item->productVariant) — {{ $item->productVariant->label }}@endif
                                @if ($item->lot)<small>{{ $item->lot->lot_no }}</small>@endif
                            </td>
                            <td class="n" style="text-align:center">{{ $qty($item->quantity) }}</td>
                            <td class="n">{{ $money($item->unit_price) }}</td>
                            <td class="n">{{ $money($item->line_total) }}</td>
                        </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            <div class="totals">
                <div class="words">টাকা (কথায়) : <em>{{ \App\Support\AmountInWords::bangla((float) $order->total) }}</em></div>
                <div class="sum">
                    @if ($discount > 0)
                    <div class="row"><span class="k">মোট</span><span class="v">{{ $money($order->subtotal) }}</span></div>
                    <div class="row"><span class="k">ছাড়</span><span class="v">{{ $money($discount) }}</span></div>
                    <div class="row total"><span class="k">সর্বমোট</span><span class="v">{{ $money($order->total) }}</span></div>
                    @else
                    <div class="row total"><span class="k">মোট</span><span class="v">{{ $money($order->total) }}</span></div>
                    @endif
                    @if ($paid > 0)
                    <div class="row"><span class="k">জমা</span><span class="v">{{ $money($paid) }}</span></div>
                    <div class="row"><span class="k">বাকি</span><span class="v">{{ $money($due) }}</span></div>
                    @endif
                </div>
            </div>

            <div class="sign">
                <div>ক্রেতার স্বাক্ষর</div>
                <div>বিক্রেতার স্বাক্ষর</div>
            </div>

            <div class="strip"><i style="background:#d93a3a"></i><i style="background:#2f9b57"></i><i style="background:#1f8fd0"></i><i style="background:#c86aa8"></i><i style="background:#4b3f8c"></i></div>
        </div>
    </div>
</body>
</html>
