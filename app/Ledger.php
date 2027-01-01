<?php

namespace App;

use App\Models\Trade;
use BcMath\Number as Decimal;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class Ledger
{
    public static function round(string|Decimal $value, int $places = 2): Decimal
    {
        return (new Decimal((string) $value))->round($places);
    }

    public function amounts(array $data): array
    {
        $gross = self::round(bcmul($data['price'], $data['quantity'], 6));
        $items = $data['mode'] == 'total' ? ['Total' => $data['fees']] : $data['items'];
        if ($data['mode'] == 'breakdown' && isset($data['other'])) {
            $items['Other - '.$data['label']] = $data['other'];
        }
        $fees = new Decimal(0);
        foreach ($items as $name => $amount) {
            $items[$name] = (string) self::round($amount ?? '0');
            $fees = $fees->add($items[$name]);
        }
        $net = $data['side'] == 'BUY' ? $gross->add($fees) : $gross->sub($fees);
        if ($net->compare(0) < 0) {
            throw ValidationException::withMessages(['fees' => 'Charges exceed sale proceeds.']);
        }

        return compact('gross', 'items', 'fees', 'net');
    }

    public function replay(int $owner, string $rate): array
    {
        $positions = [];
        $totals = array_fill_keys(['cost', 'market', 'estimated', 'liquidation', 'before', 'after', 'realized', 'paid'], new Decimal(0));
        $missing = 0;
        $trades = Trade::whereUserId($owner)->whereNull('voided_at')->with('security')->orderBy('day')->orderBy('sequence')->orderBy('id')->get();
        foreach ($trades as $trade) {
            $id = $trade->security_id;
            $p = $positions[$id] ?? ['symbol' => $trade->security->symbol, 'quantity' => 0, 'cost' => new Decimal(0), 'realized' => new Decimal(0)];
            $q = $trade->quantity;
            $totals['paid'] = $totals['paid']->add((string) $trade->fees, 2);
            if ($trade->side == 'BUY') {
                $p['quantity'] += $q;
                $p['cost'] = $p['cost']->add((string) $trade->net, 16);
            } else {
                if ($q > $p['quantity']) {
                    throw ValidationException::withMessages(['quantity' => "Insufficient {$p['symbol']} shares on $trade->day at sequence $trade->sequence."]);
                }
                $allocated = $q == $p['quantity'] ? $p['cost'] : $p['cost']->mul($q)->div($p['quantity'], 16);
                $p['realized'] = $p['realized']->add((string) $trade->net, 16)->sub($allocated, 16);
                $p['quantity'] -= $q;
                $p['cost'] = $p['cost']->sub($allocated, 16);
            }
            $positions[$id] = $p;
        }
        $quotes = DB::table('quotes')->whereIn('security_id', array_keys($positions))->orderBy('observed_at')->orderBy('id')->get()->keyBy('security_id');
        foreach ($positions as $id => &$p) {
            $q = $p['quantity'];
            $p['average'] = $q ? $p['cost']->div($q, 12) : null;
            $quote = $quotes->get($id);
            $p['price'] = $quote?->price;
            $p['observed'] = $quote?->observed_at;
            $p['type'] = $quote?->kind;
            if ($q && $quote) {
                $p['market'] = self::round(bcmul($quote->price, $q, 6));
                $p['estimated'] = self::round($p['market']->mul($rate)->div(100, 10));
                $p['liquidation'] = $p['market']->sub($p['estimated']);
                $p['before'] = $p['market']->sub($p['cost']);
                $p['after'] = $p['liquidation']->sub($p['cost']);
                $p['return'] = $p['cost']->compare(0) ? $p['after']->mul(100)->div($p['cost'], 10) : null;
            } elseif ($q) {
                $missing++;
            }
            foreach ($totals as $key => $value) {
                $totals[$key] = $value->add($p[$key] ?? 0);
            }
        }
        $totals['result'] = $totals['realized']->add($totals['after']);

        return compact('positions', 'totals', 'missing', 'trades');
    }
}
