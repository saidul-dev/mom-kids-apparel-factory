{{-- Memo 6 — the shop's plain pad: a dark logo tab, the name in orange, fill-in lines and a ruled table that runs to the foot of the page. --}}
@php
    $qty = fn ($v) => rtrim(rtrim(number_format((float) $v, 4), '0'), '.') ?: '0';
    $money = fn ($v) => number_format((float) $v, 2);
    $paid = $order->paidAmount();
    $due = $order->dueAmount();
    $discount = (float) $order->discount;
    $nameBn = $company->name_bn ?: $company->name;
    $initials = collect(preg_split('/\s+/', trim($company->name)))->filter()->take(2)
        ->map(fn ($w) => mb_strtoupper(mb_substr($w, 0, 1)))->implode('');
    $icon = [
        'user' => '<svg viewBox="0 0 16 16"><circle cx="8" cy="5" r="3"/><path d="M2 15c0-3.5 2.7-5.5 6-5.5s6 2 6 5.5z"/></svg>',
        'pin' => '<svg viewBox="0 0 16 16"><path d="M8 0a5.5 5.5 0 0 0-5.5 5.5C2.5 10 8 16 8 16s5.5-6 5.5-10.5A5.5 5.5 0 0 0 8 0zm0 7.6a2.1 2.1 0 1 1 0-4.2 2.1 2.1 0 0 1 0 4.2z"/></svg>',
        'phone' => '<svg viewBox="0 0 16 16"><path d="M3.6 1 6 3.4 4.6 5.6a9 9 0 0 0 5.8 5.8L12.6 10 15 12.4l-1.6 2.4C7 15 1 9 1.2 2.6z"/></svg>',
    ];
@endphp
<!DOCTYPE html>
<html lang="bn">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ __('Cash Memo') }} — {{ $order->order_no }}</title>
    <link rel="preconnect" href="https://fonts.bunny.net">
    <link href="https://fonts.bunny.net/css?family=hind-siliguri:400,500,600,700|lato:700,900&display=swap" rel="stylesheet" />
    <style>
        :root {
            --orange: #f07a1a;
            --dark: #2d2d30;
            --ink: #262626;
            --muted: #6b6b6b;
            --rule: #3a3a3a;
            --soft: #bdbdbd;
        }
        @page { size: A5 portrait; margin: 0; }
        * { box-sizing: border-box; -webkit-print-color-adjust: exact; print-color-adjust: exact; }
        body { margin: 0; background: #e9a25a; font-family: 'Hind Siliguri', sans-serif; color: var(--ink); }
        .fig { font-family: 'Lato', 'Hind Siliguri', sans-serif; font-weight: 700; font-variant-numeric: tabular-nums; }

        .memo { position: relative; width: 148mm; height: 210mm; margin: 0 auto 30px; background: #fff; overflow: hidden;
                display: flex; flex-direction: column; padding: 0 8mm 7mm; box-shadow: 0 24px 50px -18px rgba(0,0,0,.45); }
        /* The orange corner at the foot, as on the pad */
        .memo::after { content: ""; position: absolute; right: 0; bottom: 0; width: 34mm; height: 5mm; background: var(--orange);
                       clip-path: polygon(14% 0, 100% 0, 100% 100%, 0 100%); }

        /* ── Header ─────────────────────────────────────────── */
        .top { display: flex; gap: 4mm; align-items: flex-start; }
        .tab { margin-left: -8mm; width: 33mm; height: 21mm; background: var(--dark); color: #fff; flex-shrink: 0;
               clip-path: polygon(0 0, 100% 0, 84% 100%, 0 100%); display: grid; place-items: center; padding-right: 5mm; padding-left: 4mm; }
        .tab .logo { width: 13mm; height: 13mm; display: grid; place-items: center; border: 1.2px solid rgba(255,255,255,.6); border-radius: 1.5mm;
                     font: 900 15px 'Lato', sans-serif; overflow: hidden; }
        .tab .logo img { width: 100%; height: 100%; object-fit: contain; background: #fff; }
        .brand { flex: 1; padding-top: 2.5mm; }
        .brand::before { content: ""; display: block; height: 1.6mm; background: var(--orange); margin: -2.5mm -8mm 2.2mm -10mm; }
        .name-bn { font-size: 25px; font-weight: 700; line-height: 1.05; color: var(--orange); }
        .name-en { font: 900 11px 'Lato', sans-serif; color: var(--dark); letter-spacing: .1em; text-transform: uppercase; }
        .line { font-size: 10px; color: var(--muted); margin-top: .5mm; }
        .contact { display: grid; row-gap: .2mm; margin-top: 1mm; font-size: 9.5px; }
        .contact div { display: flex; gap: 1.6mm; align-items: center; }
        .contact svg { width: 2.6mm; height: 2.6mm; fill: var(--orange); flex-shrink: 0; }

        /* ── Memo no., date and the customer lines ──────────── */
        .meta { display: flex; justify-content: space-between; align-items: center; margin-top: 3mm; font-size: 11px; }
        .meta .no b { margin-left: 1mm; }
        .meta .title { font-weight: 700; font-size: 12px; background: var(--dark); color: #fff; padding: .4mm 4mm; border-radius: 99px; }
        .meta .date { display: flex; border: 1px solid var(--rule); }
        .meta .date span { background: var(--orange); color: #fff; font-weight: 700; padding: .3mm 3mm; }
        .meta .date b { padding: .3mm 3mm; }
        .lines { margin-top: 2.5mm; display: grid; grid-template-columns: 1fr 44mm; column-gap: 4mm; row-gap: 2mm; font-size: 11px; }
        .lines div { display: flex; gap: 1.5mm; align-items: baseline; }
        .lines label { font-weight: 600; white-space: nowrap; }
        .lines span { flex: 1; border-bottom: 1px dotted var(--rule); padding: 0 1mm; min-height: 4.6mm; font-size: 11.5px; }
        .lines .who { font-weight: 700; }
        .lines .full { grid-column: span 2; }

        /* ── The ruled sheet ────────────────────────────────── */
        .sheet { flex: 1; display: flex; flex-direction: column; margin-top: 3.5mm; border: 1px solid var(--rule); }
        .cols { display: grid; grid-template-columns: 9% 46% 11% 15% 19%; }
        .head { background: var(--orange); color: #fff; font-size: 10.5px; font-weight: 600; }
        .head div { padding: 1.2mm 1.5mm; }
        .head div + div { border-left: 1px solid rgba(255,255,255,.55); }
        .body { position: relative; flex: 1; }
        .vline { position: absolute; top: 0; bottom: 0; border-left: 1px solid var(--soft); }
        .row { font-size: 11.5px; border-bottom: 1px dotted #d6d6d6; }
        .row div { padding: 1.5mm; }
        .c { text-align: center; } .r { text-align: right; }
        .row .item { font-weight: 600; }
        .row .size { margin-left: 1mm; color: var(--orange); font-weight: 700; font-size: 10px; }
        .row .lot { display: block; font-size: 9px; color: var(--muted); line-height: 1.25; }

        .foot { display: grid; grid-template-columns: 66% 34%; border-top: 1px solid var(--rule); }
        .words { padding: 1.5mm 2mm; font-size: 10px; color: var(--muted); border-right: 1px solid var(--rule); }
        .words p { margin: .5mm 0 0; font-size: 11.5px; font-weight: 600; color: var(--ink); line-height: 1.4; }
        .sums div { display: grid; grid-template-columns: 44% 56%; font-size: 11px; }
        .sums div + div { border-top: 1px solid var(--soft); }
        .sums span { padding: .9mm 1.5mm; } .sums span + span { border-left: 1px solid var(--soft); text-align: right; }
        .sums .grand { background: var(--orange); color: #fff; font-weight: 700; }
        .sums .grand span + span { border-left-color: rgba(255,255,255,.55); font-size: 12.5px; }
        .sums .due span + span { color: #c2410c; }

        .sign { display: flex; justify-content: space-between; margin-top: 11mm; font-size: 10.5px; }
        .sign div { width: 36mm; border-top: 1px solid var(--rule); padding-top: .8mm; text-align: center; }
        .thanks { position: absolute; left: 8mm; bottom: 1.2mm; font-size: 9.5px; color: var(--muted); }

        @media print {
            body { background: #fff; }
            .memo { margin: 0; box-shadow: none; height: 209.5mm; }
        }
    </style>
</head>
<body>
    @include('admin.sales-orders.memos._toolbar')

    <article class="memo">
        <header class="top">
            <div class="tab">
                <span class="logo">@if ($company->logo_url)<img src="{{ $company->logo_url }}" alt="">@else{{ $initials }}@endif</span>
            </div>
            <div class="brand">
                <div class="name-bn">{{ $nameBn }}</div>
                @if ($company->name_bn)<div class="name-en">{{ $company->name }}</div>@endif
                @if ($company->business_line)<div class="line">{{ $company->business_line }}</div>@endif
                <div class="contact">
                    @if ($company->proprietor)<div>{!! $icon['user'] !!}<span>প্রোঃ {{ $company->proprietor }}</span></div>@endif
                    @if ($company->address)<div>{!! $icon['pin'] !!}<span>{{ $company->address }}</span></div>@endif
                    @if ($company->phone)<div>{!! $icon['phone'] !!}<span>{{ $company->phone }}</span></div>@endif
                </div>
            </div>
        </header>

        <div class="meta">
            <div class="no">মেমো নংঃ<b class="fig">{{ $order->order_no }}</b></div>
            <div class="title">ক্যাশ মেমো</div>
            <div class="date"><span>তারিখ</span><b class="fig">{{ $order->order_date->format('d/m/Y') }}</b></div>
        </div>

        <div class="lines">
            <div class="full"><label>নামঃ</label><span class="who">{{ $order->party->name }}</span></div>
            <div><label>ঠিকানাঃ</label><span>{{ $order->party->address }}</span></div>
            <div><label>মোবাইলঃ</label><span class="fig">{{ $order->party->phone }}</span></div>
        </div>

        <section class="sheet">
            <div class="cols head">
                <div class="c">সংখ্যা</div><div>মালের বিবরণ</div><div class="c">পিছ</div><div class="c">দর</div><div class="c">টাকা</div>
            </div>
            <div class="body">
                @foreach ([9, 55, 66, 81] as $at)<span class="vline" style="left:{{ $at }}%" aria-hidden="true"></span>@endforeach
                @foreach ($order->items as $i => $item)
                <div class="cols row">
                    <div class="c fig">{{ $i + 1 }}</div>
                    <div>
                        <span class="item">{{ $item->product->name }}</span>@if ($item->productVariant)<span class="size">{{ $item->productVariant->label }}</span>@endif
                        @if ($item->lot)<span class="lot">{{ $item->lot->lot_no }}</span>@endif
                    </div>
                    <div class="c fig">{{ $qty($item->quantity) }}</div>
                    <div class="r fig">{{ $money($item->unit_price) }}</div>
                    <div class="r fig">{{ $money($item->line_total) }}</div>
                </div>
                @endforeach
            </div>
            <div class="foot">
                <div class="words">
                    টাকা (কথায়)
                    <p>{{ \App\Support\AmountInWords::bangla((float) $order->total) }}</p>
                </div>
                <div class="sums">
                    @if ($discount > 0)
                    <div><span>মোট</span><span class="fig">{{ $money($order->subtotal) }}</span></div>
                    <div><span>ছাড়</span><span class="fig">{{ $money($discount) }}</span></div>
                    <div class="grand"><span>সর্বমোট</span><span class="fig">{{ $money($order->total) }}</span></div>
                    @else
                    <div class="grand"><span>মোট</span><span class="fig">{{ $money($order->total) }}</span></div>
                    @endif
                    <div><span>জমা</span><span class="fig">{{ $money($paid) }}</span></div>
                    <div class="due"><span>বাকি</span><span class="fig">{{ $money($due) }}</span></div>
                </div>
            </div>
        </section>

        <section class="sign">
            <div>ক্রেতার স্বাক্ষর</div>
            <div>বিক্রেতার স্বাক্ষর</div>
        </section>
        <p class="thanks">আমাদের সাথে কেনাকাটার জন্য ধন্যবাদ</p>
    </article>
</body>
</html>
