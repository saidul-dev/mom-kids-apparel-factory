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
    // Initials for the monogram when no logo is uploaded: "Meri Fashion" → "MF".
    $initials = collect(preg_split('/\s+/', trim($company->name)))->filter()->take(2)
        ->map(fn ($w) => mb_strtoupper(mb_substr($w, 0, 1)))->implode('');
@endphp
<!DOCTYPE html>
<html lang="bn">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ __('Cash Memo') }} — {{ $order->order_no }}</title>
    <link rel="preconnect" href="https://fonts.bunny.net">
    <link href="https://fonts.bunny.net/css?family=hind-siliguri:400,500,600,700|galada:400|cormorant-garamond:500,600,700,500i,600i|playfair-display:500,600,700&display=swap" rel="stylesheet" />
    <style>
        :root {
            --aubergine: #2a1840;
            --ink: #33224f;
            --muted: #7a6f8c;
            --hair: #e6e0ee;
            --gold: #b8913a;
            --gold-lt: #ecd998;
            --gold-dk: #7d5f1c;
            --ivory: #fbf6e9;
            --paper: #ffffff;
            --foil: linear-gradient(100deg, var(--gold-dk) 0%, var(--gold) 22%, var(--gold-lt) 45%, var(--gold) 62%, var(--gold-dk) 100%);
        }
        @page { size: A5 portrait; margin: 0; }
        * { box-sizing: border-box; -webkit-print-color-adjust: exact; print-color-adjust: exact; }
        body { margin: 0; background: #cfc9d8; font-family: 'Hind Siliguri', sans-serif; color: var(--ink); }
        .fig { font-family: 'Playfair Display', Georgia, serif; font-variant-numeric: lining-nums tabular-nums; }

        .toolbar { display: flex; justify-content: center; gap: 10px; padding: 14px; }
        .toolbar a, .toolbar button { font: 600 14px 'Hind Siliguri', sans-serif; border-radius: 8px; padding: 8px 20px; cursor: pointer; text-decoration: none; }
        .toolbar a { background: #fff; color: var(--ink); border: 1px solid #bdb5cb; }
        .toolbar button { background: var(--aubergine); color: var(--ivory); border: 0; }
        .toolbar :focus-visible { outline: 2px solid var(--gold); outline-offset: 2px; }

        .memo { position: relative; width: 148mm; min-height: 210mm; margin: 0 auto 30px; background: var(--paper);
                display: flex; flex-direction: column; box-shadow: 0 24px 50px -18px rgba(42,24,64,.45); }

        /* ── Masthead ───────────────────────────────────────── */
        .head { position: relative; background: var(--aubergine); color: var(--ivory); padding: 6mm 9mm 9mm; overflow: hidden; }
        .head::before { /* banknote linework */
            content: ""; position: absolute; inset: 0; opacity: .5;
            background-image:
                repeating-radial-gradient(ellipse at 0% 130%, transparent 0 7px, rgba(184,145,58,.16) 7px 7.6px),
                repeating-radial-gradient(ellipse at 100% -40%, transparent 0 7px, rgba(184,145,58,.12) 7px 7.6px);
        }
        .head > * { position: relative; }
        .bismillah { text-align: center; font-size: 10px; letter-spacing: .3px; color: var(--gold-lt); opacity: .9; }
        .brand { display: flex; align-items: center; gap: 5mm; margin-top: 2.5mm; }
        .mark { width: 19mm; height: 19mm; flex-shrink: 0; border-radius: 50%; display: grid; place-items: center;
                background: var(--foil); padding: .7mm; }
        .mark > div { width: 100%; height: 100%; border-radius: 50%; background: var(--aubergine); display: grid; place-items: center; overflow: hidden;
                      border: .5px solid rgba(236,217,152,.6); }
        .mark img { width: 78%; height: 78%; object-fit: contain; }
        .mark span { font: 600 24px/1 'Cormorant Garamond', serif; letter-spacing: 1px; color: var(--gold-lt); }
        .names { min-width: 0; }
        .name-bn { font: 400 40px/1.12 'Galada', 'Hind Siliguri', sans-serif; color: var(--ivory); }
        .name-en { font: italic 600 18px/1.1 'Cormorant Garamond', serif; letter-spacing: 2.5px; margin-top: .4mm;
                   background: var(--foil); -webkit-background-clip: text; background-clip: text; color: transparent; }
        .line { font-size: 10.5px; color: #d9d0e6; margin-top: 1.4mm; line-height: 1.35; }
        .rule { height: .4mm; background: var(--foil); margin: 3.5mm 0 2.5mm; opacity: .9; }
        .contact { display: grid; grid-template-columns: auto 1fr; column-gap: 4mm; row-gap: .6mm; font-size: 10.5px; color: #e9e2f1; padding-right: 30mm; }
        .contact .k { color: var(--gold-lt); }

        /* ── Rosette seal: the one ornament ─────────────────── */
        .seal { position: absolute; right: 7mm; top: 37mm; width: 30mm; height: 30mm; z-index: 2; }
        .seal svg { width: 100%; height: 100%; display: block; filter: drop-shadow(0 2px 3px rgba(42,24,64,.35)); }
        .seal .txt { position: absolute; inset: 0; display: flex; flex-direction: column; align-items: center; justify-content: center; text-align: center; }
        .seal .t1 { font-size: 11.5px; font-weight: 700; color: var(--ivory); line-height: 1.1; }
        .seal .t2 { font: 500 9.5px 'Playfair Display', serif; letter-spacing: .6px; color: var(--gold-lt); margin-top: .6mm; }

        /* ── Bill to / memo facts ───────────────────────────── */
        .facts { display: grid; grid-template-columns: 1fr auto; gap: 6mm; padding: 7mm 9mm 0; }
        .to small, .meta small { display: block; font-size: 9.5px; color: var(--muted); }
        .to .who { font-size: 15px; font-weight: 700; line-height: 1.25; margin-top: .4mm; }
        .to .where { font-size: 11px; color: var(--ink); margin-top: .4mm; line-height: 1.4; }
        .to dl { margin: 0; display: grid; grid-template-columns: auto 1fr; column-gap: 2mm; }
        .to dt { color: var(--muted); font-size: 11px; } .to dd { margin: 0; }
        .meta { display: grid; grid-template-columns: auto auto; column-gap: 5mm; row-gap: 1.4mm; align-content: start; text-align: right; padding-right: 30mm; }
        .meta .v { font: 500 12.5px 'Playfair Display', serif; }
        .pill { display: inline-block; font-size: 10.5px; font-weight: 600; padding: .2mm 2.5mm; border-radius: 99px; border: 1px solid currentColor; }
        .pill.paid { color: #2f7a4f; } .pill.partial { color: #a06b12; } .pill.due { color: #a33a3a; }

        /* ── Items ──────────────────────────────────────────── */
        .items { flex: 1; padding: 6mm 9mm 0; display: flex; flex-direction: column; }
        table { width: 100%; border-collapse: collapse; table-layout: fixed; }
        col.c1 { width: 8%; } col.c2 { width: 47%; } col.c3 { width: 12%; } col.c4 { width: 14%; } col.c5 { width: 19%; }
        thead th { font-size: 10.5px; font-weight: 600; color: var(--muted); text-align: left; padding: 0 1.5mm 1.6mm; border-bottom: 1.2px solid var(--ink); }
        thead th.r, td.r { text-align: right; } thead th.c, td.c { text-align: center; }
        tbody td { padding: 2.2mm 1.5mm; border-bottom: 1px solid var(--hair); vertical-align: top; font-size: 12px; }
        tbody tr:nth-child(even) td { background: #fbf9fd; }
        td .item { font-weight: 600; }
        td .size { display: inline-block; margin-left: 1.5mm; font-size: 10px; font-weight: 600; color: var(--aubergine); background: #f1ebf7; border-radius: 3px; padding: 0 1.4mm; }
        td .lot { display: block; font: 400 9.5px 'Playfair Display', serif; letter-spacing: .3px; color: var(--muted); margin-top: .3mm; }
        td.fig { font-size: 12.5px; font-weight: 500; }
        .count { margin-top: 2mm; font-size: 10.5px; color: var(--muted); }

        /* ── Totals ─────────────────────────────────────────── */
        .close { display: grid; grid-template-columns: 1fr 46mm; gap: 7mm; padding: 4mm 9mm 0; align-items: end; }
        .words small { display: block; font-size: 9.5px; color: var(--muted); }
        .words p { margin: .6mm 0 0; font-size: 12px; font-weight: 600; line-height: 1.45; }
        .sums .row { display: flex; justify-content: space-between; align-items: baseline; padding: .8mm 0; font-size: 11.5px; }
        .sums .row .fig { font-size: 12.5px; font-weight: 500; }
        .sums .grand { margin-top: 1.4mm; padding-top: 2mm; border-top: .5mm solid transparent; border-image: var(--foil) 1; }
        .sums .grand span:first-child { font-size: 12px; font-weight: 700; }
        .sums .grand .fig { font-size: 21px; font-weight: 700; color: var(--aubergine); line-height: 1; }
        .sums .after { margin-top: 1.4mm; padding-top: 1.2mm; border-top: 1px dashed var(--hair); }

        /* ── Signatures and ribbon ──────────────────────────── */
        .sign { display: flex; justify-content: space-between; padding: 13mm 9mm 0; font-size: 11px; color: var(--muted); }
        .sign div { width: 38mm; border-top: 1px solid var(--ink); padding-top: 1mm; text-align: center; }
        .thanks { text-align: center; font: italic 500 12px 'Cormorant Garamond', serif; color: var(--muted); padding: 5mm 9mm 3mm; letter-spacing: .3px; }
        .ribbon { display: flex; height: 2mm; } .ribbon i { flex: 1; }

        @media print {
            body { background: #fff; }
            .toolbar { display: none; }
            .memo { margin: 0; box-shadow: none; width: 148mm; min-height: 209.5mm; }
        }
    </style>
</head>
<body>
    @include('admin.sales-orders.memos._toolbar')

    <article class="memo">
        <header class="head">
            <div class="bismillah">বিস্‌মিল্লাহির রাহ্‌মানির রাহিম</div>

            <div class="brand">
                <div class="mark"><div>
                    @if ($company->logo_url)
                        <img src="{{ $company->logo_url }}" alt="">
                    @else
                        <span>{{ $initials }}</span>
                    @endif
                </div></div>
                <div class="names">
                    <div class="name-bn">{{ $nameBn }}</div>
                    @if ($company->name_bn)
                        <div class="name-en">{{ $company->name }}</div>
                    @endif
                    @if ($company->business_line)
                        <div class="line">{{ $company->business_line }}</div>
                    @endif
                </div>
            </div>

            <div class="rule"></div>

            <div class="contact">
                @if ($company->proprietor)<span class="k">প্রোঃ</span><span>{{ $company->proprietor }}</span>@endif
                @if ($company->address)<span class="k">ঠিকানা</span><span>{{ $company->address }}</span>@endif
                @if ($company->phone)<span class="k">মোবাইল</span><span>{{ $company->phone }}</span>@endif
            </div>
        </header>

        <!-- Rosette seal on the masthead's edge -->
        <div class="seal" aria-label="ক্যাশ মেমো {{ $order->order_no }}">
            <svg viewBox="0 0 120 120" xmlns="http://www.w3.org/2000/svg">
                <defs>
                    <linearGradient id="foil" x1="0" y1="0" x2="1" y2="1">
                        <stop offset="0" stop-color="#7d5f1c"/><stop offset=".3" stop-color="#b8913a"/>
                        <stop offset=".5" stop-color="#ecd998"/><stop offset=".7" stop-color="#b8913a"/><stop offset="1" stop-color="#7d5f1c"/>
                    </linearGradient>
                </defs>
                <circle cx="60" cy="60" r="58" fill="url(#foil)"/>
                <g fill="none" stroke="#2a1840" stroke-width=".45" opacity=".55">
                    @for ($a = 0; $a < 180; $a += 7.5)
                    <ellipse cx="60" cy="60" rx="54" ry="22" transform="rotate({{ $a }} 60 60)"/>
                    @endfor
                </g>
                <circle cx="60" cy="60" r="38" fill="#2a1840"/>
                <circle cx="60" cy="60" r="35" fill="none" stroke="url(#foil)" stroke-width=".8"/>
            </svg>
            <div class="txt">
                <div class="t1">ক্যাশ<br>মেমো</div>
                <div class="t2">{{ $order->order_no }}</div>
            </div>
        </div>

        <section class="facts">
            <div class="to">
                <small>ক্রেতা</small>
                <dl>
                    <dt>নামঃ</dt><dd class="who">{{ $order->party->name }}</dd>
                    <dt>ঠিকানাঃ</dt><dd class="where">{{ $order->party->address ?: '—' }}@if ($order->party->phone)<br><span class="fig" style="font-size:12.5px">{{ $order->party->phone }}</span>@endif</dd>
                </dl>
            </div>
            <div class="meta">
                <small>মেমো নং</small><span class="v">{{ $order->order_no }}</span>
                <small>তারিখ</small><span class="v">{{ $order->order_date->format('d / m / Y') }}</span>
                <small>অবস্থা</small><span><span class="pill {{ $status }}">{{ $statusLabel }}</span></span>
            </div>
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
            <div class="count">মোট পিছ <span class="fig" style="font-size:12.5px;font-weight:600">{{ $qty($pcs) }}</span></div>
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
                <div class="row"><span>বাকি</span><span class="fig" style="color:#a33a3a">{{ $money($due) }}</span></div>
                @endif
            </div>
        </section>

        <section class="sign">
            <div>ক্রেতার স্বাক্ষর</div>
            <div>বিক্রেতার স্বাক্ষর</div>
        </section>

        <p class="thanks">আমাদের সাথে কেনাকাটার জন্য ধন্যবাদ</p>

        <div class="ribbon"><i style="background:#b8433a"></i><i style="background:#4f8a5b"></i><i style="background:#3f7fb0"></i><i style="background:#b06a96"></i><i style="background:#2a1840"></i></div>
    </article>
</body>
</html>
