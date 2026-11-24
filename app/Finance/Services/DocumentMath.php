<?php

namespace App\Finance\Services;

use App\Finance\Models\TaxCode;
use App\Finance\Support\FinanceException;
use App\Finance\Support\Money;

/** Shared line arithmetic for quotes, invoices, purchase orders and bills. */
class DocumentMath
{
    /**
     * @param  list<array{description?:string, quantity?:mixed, unit_price?:mixed, unit_cost?:mixed, tax_code_id?:mixed, withholding_code_id?:mixed}>  $lines
     * @return array{lines:list<array>, subtotal:float, tax:float, withholding:float}
     */
    public static function compute(array $lines, string $priceKey = 'unit_price'): array
    {
        $codes = TaxCode::whereIn('id', array_filter(array_merge(
            array_column($lines, 'tax_code_id'),
            array_column($lines, 'withholding_code_id'),
        )))->get()->keyBy('id');

        $out = [];
        $subtotal = $tax = $wht = 0.0;
        foreach ($lines as $l) {
            if (trim((string) ($l['description'] ?? '')) === '') {
                continue;
            }
            $qty = (float) ($l['quantity'] ?? 1);
            $price = (float) ($l[$priceKey] ?? 0);
            if ($qty <= 0 || $price < 0) {
                throw new FinanceException('Quantities must be above zero and prices cannot be negative.');
            }
            $net = Money::round($qty * $price);
            $t = ! empty($l['tax_code_id']) && isset($codes[$l['tax_code_id']]) ? $codes[$l['tax_code_id']]->amountOn($net) : 0.0;
            $w = ! empty($l['withholding_code_id']) && isset($codes[$l['withholding_code_id']]) ? $codes[$l['withholding_code_id']]->amountOn($net) : 0.0;
            $out[] = array_merge($l, ['quantity' => $qty, $priceKey => $price, 'line_total' => $net, 'tax_amount' => $t, 'withholding_amount' => $w]);
            $subtotal += $net;
            $tax += $t;
            $wht += $w;
        }
        if (! $out) {
            throw new FinanceException('Add at least one line with a description.');
        }

        return ['lines' => $out, 'subtotal' => Money::round($subtotal), 'tax' => Money::round($tax), 'withholding' => Money::round($wht)];
    }
}
