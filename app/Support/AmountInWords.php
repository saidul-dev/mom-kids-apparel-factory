<?php

namespace App\Support;

/**
 * Spells out a decimal amount for the "in words" line on a printed
 * financial voucher (Payment / Collection) — e.g. 5596.67 becomes
 * "Five Thousand Five Hundred Ninety Six and 67/100". Standard
 * international (thousand/million) grouping, matching the
 * number_format() grouping already used everywhere else in the app.
 */
class AmountInWords
{
    private const ONES = [
        '', 'One', 'Two', 'Three', 'Four', 'Five', 'Six', 'Seven', 'Eight', 'Nine',
        'Ten', 'Eleven', 'Twelve', 'Thirteen', 'Fourteen', 'Fifteen', 'Sixteen',
        'Seventeen', 'Eighteen', 'Nineteen',
    ];

    private const TENS = [
        '', '', 'Twenty', 'Thirty', 'Forty', 'Fifty', 'Sixty', 'Seventy', 'Eighty', 'Ninety',
    ];

    private const SCALES = ['', ' Thousand', ' Million', ' Billion'];

    public static function convert(float $amount, string $currencyLabel = 'Taka'): string
    {
        $amount = round(abs($amount), 2);
        $whole = (int) floor($amount);
        $fraction = (int) round(($amount - $whole) * 100);

        $words = $whole === 0 ? 'Zero' : self::spellInteger($whole);

        return trim("{$currencyLabel} {$words} and {$fraction}/100 Only");
    }

    private static function spellInteger(int $number): string
    {
        if ($number === 0) {
            return '';
        }

        $groups = [];
        while ($number > 0) {
            $groups[] = $number % 1000;
            $number = intdiv($number, 1000);
        }

        $parts = [];
        foreach (array_reverse($groups, true) as $index => $group) {
            if ($group === 0) {
                continue;
            }
            $parts[] = self::spellHundreds($group).self::SCALES[$index];
        }

        return trim(implode(' ', $parts));
    }

    private static function spellHundreds(int $number): string
    {
        $parts = [];

        if ($number >= 100) {
            $parts[] = self::ONES[intdiv($number, 100)].' Hundred';
            $number %= 100;
        }

        if ($number >= 20) {
            $tens = self::TENS[intdiv($number, 10)];
            $ones = self::ONES[$number % 10];
            $parts[] = trim($tens.' '.$ones);
        } elseif ($number > 0) {
            $parts[] = self::ONES[$number];
        }

        return implode(' ', $parts);
    }

    private const BN_UPTO_99 = [
        'শূন্য', 'এক', 'দুই', 'তিন', 'চার', 'পাঁচ', 'ছয়', 'সাত', 'আট', 'নয়',
        'দশ', 'এগারো', 'বারো', 'তেরো', 'চৌদ্দ', 'পনেরো', 'ষোল', 'সতেরো', 'আঠারো', 'উনিশ',
        'বিশ', 'একুশ', 'বাইশ', 'তেইশ', 'চব্বিশ', 'পঁচিশ', 'ছাব্বিশ', 'সাতাশ', 'আটাশ', 'ঊনত্রিশ',
        'ত্রিশ', 'একত্রিশ', 'বত্রিশ', 'তেত্রিশ', 'চৌত্রিশ', 'পঁয়ত্রিশ', 'ছত্রিশ', 'সাঁইত্রিশ', 'আটত্রিশ', 'ঊনচল্লিশ',
        'চল্লিশ', 'একচল্লিশ', 'বিয়াল্লিশ', 'তেতাল্লিশ', 'চুয়াল্লিশ', 'পঁয়তাল্লিশ', 'ছেচল্লিশ', 'সাতচল্লিশ', 'আটচল্লিশ', 'ঊনপঞ্চাশ',
        'পঞ্চাশ', 'একান্ন', 'বায়ান্ন', 'তিপ্পান্ন', 'চুয়ান্ন', 'পঞ্চান্ন', 'ছাপ্পান্ন', 'সাতান্ন', 'আটান্ন', 'ঊনষাট',
        'ষাট', 'একষট্টি', 'বাষট্টি', 'তেষট্টি', 'চৌষট্টি', 'পঁয়ষট্টি', 'ছেষট্টি', 'সাতষট্টি', 'আটষট্টি', 'ঊনসত্তর',
        'সত্তর', 'একাত্তর', 'বাহাত্তর', 'তিয়াত্তর', 'চুয়াত্তর', 'পঁচাত্তর', 'ছিয়াত্তর', 'সাতাত্তর', 'আটাত্তর', 'ঊনআশি',
        'আশি', 'একাশি', 'বিরাশি', 'তিরাশি', 'চুরাশি', 'পঁচাশি', 'ছিয়াশি', 'সাতাশি', 'অষ্টাশি', 'ঊননব্বই',
        'নব্বই', 'একানব্বই', 'বিরানব্বই', 'তিরানব্বই', 'চুরানব্বই', 'পঁচানব্বই', 'ছিয়ানব্বই', 'সাতানব্বই', 'আটানব্বই', 'নিরানব্বই',
    ];

    /**
     * The amount in Bangla words for the cash memo, counted in
     * crore/lakh/thousand/hundred — e.g. 12600 becomes
     * "বারো হাজার ছয় শত টাকা মাত্র"; paisa are added when there are any.
     */
    public static function bangla(float $amount): string
    {
        $amount = round(abs($amount), 2);
        $whole = (int) floor($amount);
        $paisa = (int) round(($amount - $whole) * 100);

        $words = $whole === 0 ? self::BN_UPTO_99[0] : self::banglaInteger($whole);
        $text = "{$words} টাকা";

        if ($paisa > 0) {
            $text .= ' '.self::BN_UPTO_99[$paisa].' পয়সা';
        }

        return $text.' মাত্র';
    }

    private static function banglaInteger(int $number): string
    {
        $parts = [];

        if ($number >= 10000000) {
            $parts[] = self::banglaInteger(intdiv($number, 10000000)).' কোটি';
            $number %= 10000000;
        }

        foreach ([100000 => 'লক্ষ', 1000 => 'হাজার', 100 => 'শত'] as $size => $name) {
            if ($number >= $size) {
                $parts[] = self::BN_UPTO_99[intdiv($number, $size)].' '.$name;
                $number %= $size;
            }
        }

        if ($number > 0) {
            $parts[] = self::BN_UPTO_99[$number];
        }

        return implode(' ', $parts);
    }
}
