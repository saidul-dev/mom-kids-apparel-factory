@php
    $qty = fn ($v) => rtrim(rtrim(number_format((float) $v, 4), '0'), '.') ?: '0';
    $money = fn ($v) => number_format((float) $v, 2);
    $paid = $order->paidAmount();
    $due = $order->dueAmount();
    $discount = (float) $order->discount;
    $nameBn = $company->name_bn ?: $company->name;
    $pcs = $order->items->sum(fn ($i) => (float) $i->quantity);
    $status = $order->paymentStatus();
    $statusLabel = ['paid' => 'পরিশোধিত', 'partial' => 'আংশিক পরিশোধ', 'due' => 'বাকি'][$status];
@endphp
<!DOCTYPE html>
<html lang="bn">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ __('Cash Memo') }} — {{ $order->order_no }}</title>
    <link rel="preconnect" href="https://fonts.bunny.net">
    <link href="https://fonts.bunny.net/css?family=hind-siliguri:400,500,600,700|tiro-bangla:400,400i|figtree:500,600,700,800&display=swap" rel="stylesheet" />
    <style>
        :root {
            --ink: #123a40;      /* deep teal: text, table rules */
            --tape: #f3c843;     /* tailor's tape */
            --thread: #c8442f;   /* stitch lines, the due figure */
            --muted: #5f7a7d;
            --hair: #dbe5e4;
            --tint: #eef5f4;
            --paper: #ffffff;
        }
        @page { size: A5 portrait; margin: 0; }
        * { box-sizing: border-box; -webkit-print-color-adjust: exact; print-color-adjust: exact; }
        body { margin: 0; background: #cfdcdb; font-family: 'Hind Siliguri', sans-serif; color: var(--ink); }
        .fig { font-family: 'Figtree', sans-serif; font-variant-numeric: tabular-nums; }

        .memo { position: relative; width: 148mm; min-height: 210mm; margin: 0 auto 30px; background: var(--paper);
                display: flex; flex-direction: column; box-shadow: 0 24px 50px -18px rgba(18,58,64,.45); overflow: hidden; }

        /* ── The tape: the one ornament ─────────────────────── */
        .tape { position: relative; height: 10mm; background: var(--tape); border-bottom: 1px solid #c9a22a;
                background-image:
                    repeating-linear-gradient(90deg, var(--ink) 0 .3mm, transparent .3mm 10mm),
                    repeating-linear-gradient(90deg, var(--ink) 0 .2mm, transparent .2mm 5mm),
                    repeating-linear-gradient(90deg, rgba(18,58,64,.75) 0 .15mm, transparent .15mm 1mm);
                background-size: 100% 4.2mm, 100% 2.8mm, 100% 1.6mm;
                background-repeat: no-repeat; background-position: 4mm 0, 4mm 0, 4mm 0; }
        .tape .cm { position: absolute; bottom: 1mm; left: 4mm; right: 0; display: flex; }
        .tape .cm span { width: 10mm; flex-shrink: 0; font: 700 7.5px 'Figtree', sans-serif; color: var(--ink); text-indent: -.6mm; }

        /* ── Hang-tag on a thread from the tape ─────────────── */
        .tag { position: absolute; top: 10mm; right: 9mm; width: 27mm; z-index: 2; text-align: center; }
        .tag .string { width: 0; height: 7mm; margin: 0 auto; border-left: 1.2px solid var(--thread); }
        .tag .card { position: relative; background: var(--ink); color: #fff; padding: 6mm 2mm 3mm;
                     clip-path: polygon(50% 0, 100% 14%, 100% 100%, 0 100%, 0 14%); }
        .tag .card::before { content: ""; position: absolute; top: 2.2mm; left: 50%; width: 2.6mm; height: 2.6mm; margin-left: -1.3mm;
                             border-radius: 50%; background: var(--paper); box-shadow: 0 0 0 .6mm var(--tape); }
        .tag .t1 { font-size: 12.5px; font-weight: 700; line-height: 1.2; }
        .tag .t2 { font-size: 10px; font-weight: 600; color: var(--tape); margin-top: .8mm; }

        /* ── Masthead ───────────────────────────────────────── */
        .head { padding: 3.5mm 40mm 0 9mm; }
        .bismillah { font-size: 10px; color: var(--muted); }
        .name-bn { font: 400 38px/1.15 'Tiro Bangla', 'Hind Siliguri', serif; margin-top: 1.5mm; }
        .name-en { font: italic 400 17px/1.1 'Tiro Bangla', Georgia, serif; color: var(--muted); }
        .line { font-size: 11px; margin-top: 1.5mm; line-height: 1.4; }
        .contact { display: grid; grid-template-columns: auto 1fr; column-gap: 3mm; row-gap: .5mm; margin-top: 2.5mm; font-size: 10.5px; }
        .contact .k { color: var(--muted); }

        .stitch { margin: 4.5mm 9mm 0; border-top: 1.6px dashed var(--thread); opacity: .85; }

        /* ── Customer and memo facts ────────────────────────── */
        .facts { display: grid; grid-template-columns: 1fr 42mm; gap: 6mm; padding: 4mm 9mm 0; }
        .facts dl { margin: 0; display: grid; grid-template-columns: auto 1fr; column-gap: 2.5mm; row-gap: 1mm; align-items: baseline; }
        .facts dt { font-size: 10.5px; color: var(--muted); }
        .facts dd { margin: 0; font-size: 12px; }
        .facts .who { font-size: 15px; font-weight: 700; }
        .facts .side { background: var(--tint); border-radius: 2mm; padding: 2.5mm 3mm; }
        .facts .side dd { font-weight: 600; }
        .status { display: inline-block; font-size: 10.5px; font-weight: 700; padding: 0 2mm; border-radius: 99px; color: #fff; }
        .status.paid { background: #2f7a4f; } .status.partial { background: #b07a12; } .status.due { background: var(--thread); }

        /* ── Items ──────────────────────────────────────────── */
        .items { flex: 1; padding: 5mm 9mm 0; }
        table { width: 100%; border-collapse: collapse; table-layout: fixed; }
        col.c1 { width: 8%; } col.c2 { width: 47%; } col.c3 { width: 12%; } col.c4 { width: 14%; } col.c5 { width: 19%; }
        thead th { font-size: 11px; font-weight: 600; text-align: left; padding: 0 1.5mm 1.5mm; border-bottom: 2px solid var(--ink); }
        th.c, td.c { text-align: center; } th.r, td.r { text-align: right; }
        tbody td { padding: 2mm 1.5mm; border-bottom: 1px solid var(--hair); font-size: 12px; vertical-align: top; }
        td .item { font-weight: 600; }
        td .size { margin-left: 1.5mm; font-size: 10.5px; font-weight: 600; color: var(--muted); }
        td .lot { display: block; font: 500 9.5px 'Figtree', sans-serif; color: var(--muted); margin-top: .3mm; }
        td.fig { font-weight: 600; }
        .count { margin-top: 1.8mm; font-size: 10.5px; color: var(--muted); }

        /* ── Totals ─────────────────────────────────────────── */
        .close { display: grid; grid-template-columns: 1fr 48mm; gap: 6mm; padding: 4mm 9mm 0; align-items: start; }
        .words { border-left: 1.6px dashed var(--thread); padding-left: 3mm; }
        .words small { display: block; font-size: 10px; color: var(--muted); }
        .words p { margin: .6mm 0 0; font-size: 12px; font-weight: 600; line-height: 1.45; }
        .sums .row { display: flex; justify-content: space-between; padding: .7mm 0; font-size: 11.5px; }
        .sums .row .fig { font-weight: 600; }
        .sums .grand { margin-top: 1mm; background: var(--ink); color: #fff; padding: 2mm 3mm; border-radius: 1.5mm; align-items: center; }
        .sums .grand span:first-child { font-weight: 700; font-size: 12px; }
        .sums .grand .fig { font-size: 19px; font-weight: 800; color: var(--tape); }
        .sums .after { margin-top: 1mm; }
        .sums .due .fig { color: var(--thread); font-weight: 700; }

        /* ── Signatures and the button row ──────────────────── */
        .sign { display: flex; justify-content: space-between; padding: 14mm 9mm 0; font-size: 11px; color: var(--muted); }
        .sign div { width: 38mm; border-top: 1.4px dashed var(--ink); padding-top: 1mm; text-align: center; }
        .foot { display: flex; align-items: center; justify-content: space-between; padding: 6mm 9mm 5mm; }
        .foot p { margin: 0; font: italic 400 12px 'Tiro Bangla', serif; color: var(--muted); }
        .buttons { display: flex; gap: 2mm; }
        .buttons i { width: 4.2mm; height: 4.2mm; border-radius: 50%; display: block;
                     background-image:
                        radial-gradient(circle at 38% 38%, #fff 0 .28mm, transparent .32mm),
                        radial-gradient(circle at 62% 38%, #fff 0 .28mm, transparent .32mm),
                        radial-gradient(circle at 38% 62%, #fff 0 .28mm, transparent .32mm),
                        radial-gradient(circle at 62% 62%, #fff 0 .28mm, transparent .32mm);
                     box-shadow: inset 0 0 0 .35mm rgba(0,0,0,.18); }

        @media print {
            body { background: #fff; }
            .memo { margin: 0; box-shadow: none; min-height: 209.5mm; }
        }
    </style>
</head>
<body>
    @include('admin.sales-orders.memos._toolbar')

    <article class="memo">
        <div class="tape" aria-hidden="true">
            <div class="cm">@for ($cm = 0; $cm <= 14; $cm++)<span>{{ $cm }}</span>@endfor</div>
        </div>

        <div class="tag">
            <div class="string"></div>
            <div class="card">
                <div class="t1">ক্যাশ মেমো</div>
                <div class="t2 fig">{{ $order->order_no }}</div>
            </div>
        </div>

        <header class="head">
            <div class="bismillah">বিস্‌মিল্লাহির রাহ্‌মানির রাহিম</div>
            <div class="name-bn">{{ $nameBn }}</div>
            @if ($company->name_bn)
                <div class="name-en">{{ $company->name }}</div>
            @endif
            @if ($company->business_line)
                <div class="line">{{ $company->business_line }}</div>
            @endif
            <div class="contact">
                @if ($company->proprietor)<span class="k">প্রোঃ</span><span>{{ $company->proprietor }}</span>@endif
                @if ($company->address)<span class="k">ঠিকানা</span><span>{{ $company->address }}</span>@endif
                @if ($company->phone)<span class="k">মোবাইল</span><span>{{ $company->phone }}</span>@endif
            </div>
        </header>

        <div class="stitch"></div>

        <section class="facts">
            <dl>
                <dt>নামঃ</dt><dd class="who">{{ $order->party->name }}</dd>
                <dt>ঠিকানাঃ</dt><dd>{{ $order->party->address ?: '—' }}</dd>
                @if ($order->party->phone)<dt>ফোনঃ</dt><dd class="fig">{{ $order->party->phone }}</dd>@endif
            </dl>
            <dl class="side">
                <dt>মেমো নং</dt><dd class="fig">{{ $order->order_no }}</dd>
                <dt>তারিখ</dt><dd class="fig">{{ $order->order_date->format('d/m/Y') }}</dd>
                <dt>অবস্থা</dt><dd><span class="status {{ $status }}">{{ $statusLabel }}</span></dd>
            </dl>
        </section>

        <section class="items">
            <table>
                <colgroup><col class="c1"><col class="c2"><col class="c3"><col class="c4"><col class="c5"></colgroup>
                <thead>
                    <tr><th class="c">সংখ্যা</th><th>মালের বিবরণ</th><th class="c">পিছ</th><th class="r">দর</th><th class="r">টাকা</th></tr>
                </thead>
                <tbody>
                    @foreach ($order->items as $i => $item)
                    <tr>
                        <td class="c fig">{{ $i + 1 }}</td>
                        <td>
                            <span class="item">{{ $item->product->name }}</span>@if ($item->productVariant)<span class="size">· {{ $item->productVariant->label }}</span>@endif
                            @if ($item->lot)<span class="lot">{{ $item->lot->lot_no }}</span>@endif
                        </td>
                        <td class="c fig">{{ $qty($item->quantity) }}</td>
                        <td class="r fig">{{ $money($item->unit_price) }}</td>
                        <td class="r fig">{{ $money($item->line_total) }}</td>
                    </tr>
                    @endforeach
                </tbody>
            </table>
            <div class="count">মোট পিছ <span class="fig" style="font-weight:700;color:var(--ink)">{{ $qty($pcs) }}</span></div>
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
                <div class="row after"><span>জমা</span><span class="fig">{{ $money($paid) }}</span></div>
                <div class="row due"><span>বাকি</span><span class="fig">{{ $money($due) }}</span></div>
                @endif
            </div>
        </section>

        <section class="sign">
            <div>ক্রেতার স্বাক্ষর</div>
            <div>বিক্রেতার স্বাক্ষর</div>
        </section>

        <footer class="foot">
            <p>আমাদের সাথে কেনাকাটার জন্য ধন্যবাদ</p>
            <div class="buttons" aria-hidden="true">
                <i style="background-color:#c8442f"></i><i style="background-color:#4f8a5b"></i><i style="background-color:#3f7fb0"></i><i style="background-color:#b06a96"></i><i style="background-color:#123a40"></i>
            </div>
        </footer>
    </article>
</body>
</html>
