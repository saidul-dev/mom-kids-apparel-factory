{{-- Memo 4 — Nakshi kantha: a hand-stitched frame and a lotus medallion, the way a kantha quilt is sewn. --}}
@php
    $qty = fn ($v) => rtrim(rtrim(number_format((float) $v, 4), '0'), '.') ?: '0';
    $money = fn ($v) => number_format((float) $v, 2);
    $paid = $order->paidAmount();
    $due = $order->dueAmount();
    $discount = (float) $order->discount;
    $nameBn = $company->name_bn ?: $company->name;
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
    <link href="https://fonts.bunny.net/css?family=hind-siliguri:400,500,600,700|tiro-bangla:400,400i&display=swap" rel="stylesheet" />
    <style>
        :root {
            --indigo: #1e2b63;   /* the quilt's ground thread: text, table head */
            --madder: #b3312b;   /* red thread: outer stitch, the seal */
            --marigold: #dc9a1c; /* yellow thread: petals, rules */
            --leaf: #2f7a52;     /* green thread: paid */
            --muted: #6a6f8c;
            --wash: #f7f3ec;     /* the cotton of the quilt, used only inside boxes */
        }
        @page { size: A5 portrait; margin: 0; }
        * { box-sizing: border-box; -webkit-print-color-adjust: exact; print-color-adjust: exact; }
        body { margin: 0; background: #d9d6e6; font-family: 'Hind Siliguri', sans-serif; color: var(--indigo); }
        .fig { font-variant-numeric: tabular-nums lining-nums; font-weight: 600; }

        .memo { position: relative; width: 148mm; min-height: 210mm; margin: 0 auto 30px; background: #fff;
                padding: 9mm 12mm 8.5mm; display: flex; flex-direction: column; box-shadow: 0 24px 50px -18px rgba(30,43,99,.45); }
        /* Three rows of running stitch, red, yellow, blue, as a kantha border is sewn */
        .memo::before, .memo::after, .frame { content: ""; position: absolute; pointer-events: none; border-radius: 2.5mm; }
        .memo::before { inset: 3.5mm; border: 1.6px dashed var(--madder); }
        .frame        { inset: 5.2mm; border: 1.3px dashed var(--marigold); }
        .memo::after  { inset: 6.9mm; border: 1.6px dashed var(--indigo); }
        .corner { position: absolute; width: 7mm; height: 7mm; }
        .corner.tl { top: 2.3mm; left: 2.3mm; } .corner.tr { top: 2.3mm; right: 2.3mm; }
        .corner.bl { bottom: 2.3mm; left: 2.3mm; } .corner.br { bottom: 2.3mm; right: 2.3mm; }

        /* ── Masthead, centred under the lotus ──────────────── */
        .head { text-align: center; }
        .lotus { width: 19mm; height: 19mm; display: block; margin: 0 auto 1mm; }
        .bismillah { font-size: 10px; color: var(--muted); }
        .name-bn { font: 400 33px/1.12 'Tiro Bangla', 'Hind Siliguri', serif; margin-top: .5mm; }
        .name-en { font: italic 400 15px/1.2 'Tiro Bangla', Georgia, serif; color: var(--madder); letter-spacing: .04em; }
        .line { font-size: 11px; margin-top: 1.2mm; }
        .contact { font-size: 10.5px; line-height: 1.55; margin-top: 1mm; color: #3b4470; }
        .contact b { font-weight: 600; color: var(--indigo); }

        .title { display: flex; align-items: center; gap: 3mm; margin: 3mm 0 0; }
        .title::before, .title::after { content: ""; flex: 1; border-top: 1.4px dashed var(--marigold); }
        .title span { background: var(--madder); color: #fff; font-size: 13px; font-weight: 700; padding: .8mm 6mm; border-radius: 99px;
                      outline: 1.2px dashed rgba(255,255,255,.85); outline-offset: -1.3mm; }

        /* ── Customer, then memo facts ──────────────────────── */
        .facts { display: grid; grid-template-columns: 1fr 40mm; gap: 5mm; margin-top: 3.5mm; }
        .fill { display: grid; grid-template-columns: auto 1fr; column-gap: 2mm; row-gap: 1.6mm; align-items: end; font-size: 11px; }
        .fill dt { color: var(--muted); }
        .fill dd { margin: 0; border-bottom: 1.2px dotted #a9adc6; padding-bottom: .3mm; font-size: 12px; }
        .fill dd.who { font-size: 14px; font-weight: 700; }
        .side { background: var(--wash); border-radius: 2mm; padding: 2.2mm 3mm; font-size: 11px; display: grid; grid-template-columns: auto 1fr; column-gap: 2mm; row-gap: .8mm; margin: 0; }
        .side dt { color: var(--muted); } .side dd { margin: 0; text-align: right; }
        .status { font-size: 10px; font-weight: 700; padding: 0 2mm; border-radius: 99px; color: #fff; }
        .status.paid { background: var(--leaf); } .status.partial { background: var(--marigold); } .status.due { background: var(--madder); }

        /* ── Items ──────────────────────────────────────────── */
        .items { flex: 1; margin-top: 4mm; }
        table { width: 100%; border-collapse: separate; border-spacing: 0; table-layout: fixed; }
        col.c1 { width: 9%; } col.c2 { width: 46%; } col.c3 { width: 11%; } col.c4 { width: 15%; } col.c5 { width: 19%; }
        thead th { background: var(--indigo); color: #fff; font-size: 11px; font-weight: 600; text-align: left; padding: 1.6mm 2mm; }
        thead th:first-child { border-radius: 2mm 0 0 2mm; } thead th:last-child { border-radius: 0 2mm 2mm 0; }
        th.c, td.c { text-align: center; } th.r, td.r { text-align: right; }
        tbody td { padding: 2mm; border-bottom: 1.2px dashed #c9cbe0; font-size: 12px; vertical-align: top; }
        td .item { font-weight: 600; }
        td .size { font-size: 10.5px; color: var(--madder); font-weight: 600; margin-left: 1mm; }
        td .lot { display: block; font-size: 9.5px; color: var(--muted); }

        /* ── Words and totals ───────────────────────────────── */
        .close { display: grid; grid-template-columns: 1fr 50mm; gap: 5mm; margin-top: 4mm; align-items: start; }
        .words { font-size: 11px; color: var(--muted); }
        .words p { margin: .6mm 0 0; font: 400 13.5px/1.45 'Tiro Bangla', serif; color: var(--indigo); }
        .sums { border: 1.4px dashed var(--indigo); border-radius: 2.5mm; padding: 1.8mm 3mm; background: var(--wash); }
        .sums .row { display: flex; justify-content: space-between; font-size: 11.5px; padding: .5mm 0; }
        .sums .grand { border-top: 1.4px dashed var(--marigold); border-bottom: 1.4px dashed var(--marigold); margin: 1mm 0; padding: 1.2mm 0; align-items: center; }
        .sums .grand span:first-child { font-weight: 700; font-size: 12.5px; }
        .sums .grand .fig { font-size: 18px; font-weight: 700; color: var(--madder); }
        .sums .due .fig { color: var(--madder); }

        .sign { display: flex; justify-content: space-between; margin-top: 11mm; font-size: 11px; color: var(--muted); }
        .sign div { width: 38mm; border-top: 1.4px dashed var(--indigo); padding-top: 1mm; text-align: center; }
        .thanks { text-align: center; margin: 3mm 0 0; font: italic 400 12.5px 'Tiro Bangla', serif; color: var(--madder); }

        @media print {
            body { background: #fff; }
            .memo { margin: 0; box-shadow: none; min-height: 209.5mm; }
        }
    </style>
</head>
<body>
    @include('admin.sales-orders.memos._toolbar')

    @php
        // One stitched lotus bud for each corner of the frame.
        $bud = '<svg viewBox="-10 -10 20 20" aria-hidden="true"><g fill="none" stroke-width="1.4" stroke-dasharray="2 1.4">'
             . '<path d="M0 7 C-7 1 -4 -5 0 -8 C4 -5 7 1 0 7Z" stroke="#b3312b"/>'
             . '<path d="M0 4 C-3 1 -2 -3 0 -4.5 C2 -3 3 1 0 4Z" stroke="#dc9a1c"/></g></svg>';
    @endphp

    <article class="memo">
        <div class="frame" aria-hidden="true"></div>
        <span class="corner tl" style="transform:rotate(-45deg)">{!! $bud !!}</span>
        <span class="corner tr" style="transform:rotate(45deg)">{!! $bud !!}</span>
        <span class="corner bl" style="transform:rotate(-135deg)">{!! $bud !!}</span>
        <span class="corner br" style="transform:rotate(135deg)">{!! $bud !!}</span>

        <header class="head">
            <svg class="lotus" viewBox="-50 -50 100 100" aria-hidden="true">
                <g fill="none" stroke-linecap="round">
                    <circle r="46" stroke="#1e2b63" stroke-width="1.6" stroke-dasharray="3.2 2.4"/>
                    <circle r="41" stroke="#dc9a1c" stroke-width="1.4" stroke-dasharray="2.2 2.2"/>
                    @for ($a = 0; $a < 360; $a += 45)
                        <path transform="rotate({{ $a }})" d="M0 -6 C-11 -16 -9 -30 0 -37 C9 -30 11 -16 0 -6Z" fill="#fbe9c7" stroke="#b3312b" stroke-width="1.6" stroke-dasharray="3 1.8"/>
                    @endfor
                    @for ($a = 22.5; $a < 360; $a += 45)
                        <path transform="rotate({{ $a }})" d="M0 -8 C-5 -14 -4 -22 0 -25 C4 -22 5 -14 0 -8Z" fill="#dde3f5" stroke="#1e2b63" stroke-width="1.3" stroke-dasharray="2 1.5"/>
                    @endfor
                    <circle r="8" fill="#b3312b"/>
                    <circle r="5" stroke="#fff" stroke-width="1.2" stroke-dasharray="1.6 1.2"/>
                </g>
            </svg>
            <div class="bismillah">বিস্‌মিল্লাহির রাহ্‌মানির রাহিম</div>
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
        </header>

        <div class="title"><span>ক্যাশ মেমো</span></div>

        <section class="facts">
            <dl class="fill" style="margin:0">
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
                টাকা (কথায়)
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
        <p class="thanks">আমাদের সাথে কেনাকাটার জন্য ধন্যবাদ</p>
    </article>
</body>
</html>
