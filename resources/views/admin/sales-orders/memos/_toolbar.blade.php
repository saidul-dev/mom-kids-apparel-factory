{{-- Back, switch between the memo designs, and print. Not printed. --}}
<style>
    .memo-toolbar { display: flex; flex-wrap: wrap; justify-content: center; align-items: center; gap: 10px; padding: 14px; font-family: 'Hind Siliguri', 'Figtree', sans-serif; }
    .memo-toolbar a, .memo-toolbar button { font: 600 14px 'Hind Siliguri', 'Figtree', sans-serif; border-radius: 8px; padding: 8px 18px; cursor: pointer; text-decoration: none; border: 1px solid #c3bfd0; background: #fff; color: #33224f; }
    .memo-toolbar .designs { display: inline-flex; border-radius: 9px; padding: 3px; background: #fff; border: 1px solid #c3bfd0; }
    .memo-toolbar .designs a { border: 0; padding: 6px 14px; border-radius: 7px; }
    .memo-toolbar .designs a[aria-current="page"] { background: #33224f; color: #fff; }
    .memo-toolbar button { background: #33224f; color: #fff; border-color: #33224f; }
    .memo-toolbar :focus-visible { outline: 2px solid #b8913a; outline-offset: 2px; }
    @media print { .memo-toolbar { display: none !important; } }
</style>
<nav class="memo-toolbar">
    <a href="{{ route('sales-orders.show', $order) }}">{{ __('Back') }}</a>
    <span class="designs">
        @foreach ([1, 2, 3, 4, 5, 6, 7] as $d)
        <a href="{{ route('sales-orders.print', [$order, $d]) }}" @if ($d === $design) aria-current="page" @endif>{{ __('Memo') }} {{ $d }}</a>
        @endforeach
    </span>
    <button type="button" onclick="window.print()">{{ __('Print') }}</button>
</nav>
