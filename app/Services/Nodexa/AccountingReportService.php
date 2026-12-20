<?php

namespace Pterodactyl\Services\Nodexa;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Accounting figures for a period: revenue and VAT per month (for the VAT
 * return), outstanding invoices, MRR and subscription movement, plus rows
 * for a CSV export that e-conomic and Dinero can import.
 *
 * Revenue counts paid invoices and paid first orders (checkouts) on the day
 * they were paid, minus credit notes on the day they were issued. Prices
 * include VAT; VAT frozen on an invoice is used when present.
 */
class AccountingReportService
{
    public const METHOD_LABELS = ['stripe' => 'Stripe (kort, MobilePay, PayPal)', 'wallet' => 'Wallet-kredit', 'manual' => 'Manuel', 'bank_transfer' => 'Bankoverførsel', 'discount' => 'Rabat (100 %)'];

    /** Named periods: key => [label, from, to]. */
    public static function presets(?CarbonImmutable $now = null): array
    {
        $now = $now ?? CarbonImmutable::now();
        $quarter = $now->firstOfQuarter();
        $half = $now->month <= 6 ? $now->startOfYear() : $now->startOfYear()->addMonths(6);

        return [
            'month' => ['Denne måned', $now->startOfMonth(), $now->endOfMonth()],
            'last_month' => ['Sidste måned', $now->subMonthNoOverflow()->startOfMonth(), $now->subMonthNoOverflow()->endOfMonth()],
            'quarter' => ['Dette kvartal', $quarter, $quarter->addMonths(3)->subDay()->endOfDay()],
            'last_quarter' => ['Sidste kvartal', $quarter->subMonths(3), $quarter->subDay()->endOfDay()],
            'half' => ['Dette halvår', $half, $half->addMonths(6)->subDay()->endOfDay()],
            'year' => ['I år', $now->startOfYear(), $now->endOfYear()],
            'last_year' => ['Sidste år', $now->subYear()->startOfYear(), $now->subYear()->endOfYear()],
        ];
    }

    /** All sales and credit documents in the period, oldest first. */
    public function entries(CarbonImmutable $from, CarbonImmutable $to): array
    {
        $rows = [];
        $users = [];
        $invoices = DB::table('nodexa_invoices')->whereIn('status', ['paid', 'refunded'])->whereNotNull('paid_at')
            ->whereBetween('paid_at', [$from, $to])->where('total', '>', 0)
            ->get(['id', 'user_id', 'number', 'total', 'currency', 'payment_method', 'paid_at', 'vat_rate', 'vat_amount']);
        foreach ($invoices as $i) {
            $vat = InvoiceSettings::vat((float) $i->total, $i->vat_amount !== null ? (float) $i->vat_amount : null, $i->vat_rate !== null ? (float) $i->vat_rate : null);
            $rows[] = $this->row('Faktura', $i->number, $i->user_id, $i->paid_at, (float) $i->total, $vat['vat'] ?? 0.0, $i->currency, $i->payment_method, 'invoice', $i->id);
        }
        $checkouts = DB::table('nodexa_cart_checkouts')->whereIn('status', ['paid', 'completed'])->whereNotNull('paid_at')
            ->whereBetween('paid_at', [$from, $to])->where('total', '>', 0)
            ->get(['id', 'user_id', 'number', 'total', 'currency', 'payment_method', 'paid_at']);
        foreach ($checkouts as $c) {
            $vat = InvoiceSettings::vat((float) $c->total);
            $rows[] = $this->row('Ordre', $c->number, $c->user_id, $c->paid_at, (float) $c->total, $vat['vat'] ?? 0.0, $c->currency, $c->payment_method, 'checkout', $c->id);
        }
        if (Schema::hasTable('nodexa_credit_notes')) {
            $notes = DB::table('nodexa_credit_notes')->whereBetween('created_at', [$from, $to])
                ->get(['id', 'user_id', 'number', 'total', 'currency', 'refund_method', 'created_at', 'vat_amount']);
            foreach ($notes as $n) {
                $rows[] = $this->row('Kreditnota', $n->number, $n->user_id, $n->created_at, -(float) $n->total, -(float) ($n->vat_amount ?? 0), $n->currency, $n->refund_method, 'credit_note', $n->id);
            }
        }
        $ids = array_values(array_unique(array_column($rows, 'user_id')));
        foreach (array_chunk($ids, 500) as $chunk) {
            foreach (DB::table('users')->whereIn('id', $chunk)->get(['id', 'email', 'username', 'name_first', 'name_last']) as $u) {
                $users[$u->id] = $u;
            }
        }
        foreach ($rows as &$row) {
            $u = $users[$row['user_id']] ?? null;
            $row['customer'] = $u ? (trim(($u->name_first ?? '') . ' ' . ($u->name_last ?? '')) ?: $u->username) : 'Slettet kunde';
            $row['email'] = $u->email ?? '';
        }
        unset($row);
        usort($rows, fn ($a, $b) => [$a['date'], $a['number']] <=> [$b['date'], $b['number']]);

        return $rows;
    }

    public function report(CarbonImmutable $from, CarbonImmutable $to): array
    {
        $entries = $this->entries($from, $to);
        $months = [];
        for ($m = $from->startOfMonth(); $m <= $to; $m = $m->addMonth()) {
            $months[$m->format('Y-m')] = ['label' => $m->locale('da')->isoFormat('MMMM YYYY'), 'invoices' => 0.0, 'orders' => 0.0, 'credits' => 0.0, 'total' => 0.0, 'vat' => 0.0, 'new' => 0, 'cancelled' => 0];
        }
        $methods = [];
        foreach ($entries as $e) {
            $key = substr($e['date'], 0, 7);
            if (!isset($months[$key])) {
                continue;
            }
            $bucket = ['Faktura' => 'invoices', 'Ordre' => 'orders', 'Kreditnota' => 'credits'][$e['type']];
            $months[$key][$bucket] += $e['total'];
            $months[$key]['total'] += $e['total'];
            $months[$key]['vat'] += $e['vat'];
            if ($e['type'] !== 'Kreditnota') {
                $method = $e['method'] ?: 'manual';
                $methods[$method] = ($methods[$method] ?? 0) + $e['total'];
            }
        }
        foreach (DB::table('nodexa_subscriptions')->whereBetween('created_at', [$from, $to])->pluck('created_at') as $date) {
            $key = substr((string) $date, 0, 7);
            if (isset($months[$key])) {
                $months[$key]['new']++;
            }
        }
        $cancelled = DB::table('nodexa_subscriptions')->where(fn ($q) => $q->whereBetween('cancellation_completed_at', [$from, $to])
            ->orWhere(fn ($q) => $q->whereNull('cancellation_completed_at')->where('status', 'cancelled')->whereBetween('updated_at', [$from, $to])))
            ->get(['cancellation_completed_at', 'updated_at']);
        foreach ($cancelled as $row) {
            $key = substr((string) ($row->cancellation_completed_at ?: $row->updated_at), 0, 7);
            if (isset($months[$key])) {
                $months[$key]['cancelled']++;
            }
        }
        arsort($methods);
        $sales = array_filter($entries, fn ($e) => $e['type'] !== 'Kreditnota');
        $credits = array_filter($entries, fn ($e) => $e['type'] === 'Kreditnota');
        $total = round(array_sum(array_column($entries, 'total')), 2);
        $vat = round(array_sum(array_column($entries, 'vat')), 2);

        return [
            'months' => $months,
            'methods' => $methods,
            'sales' => round(array_sum(array_column($sales, 'total')), 2),
            'sales_vat' => round(array_sum(array_column($sales, 'vat')), 2),
            'credits' => round(array_sum(array_column($credits, 'total')), 2),
            'credits_vat' => round(array_sum(array_column($credits, 'vat')), 2),
            'total' => $total,
            'vat' => $vat,
            'net' => round($total - $vat, 2),
            'count' => count($entries),
            'outstanding' => $this->outstanding(),
            'mrr' => $this->mrr(),
        ];
    }

    /** Unpaid invoices right now. */
    public function outstanding(): array
    {
        $rows = DB::table('nodexa_invoices')->whereIn('status', ['unpaid', 'overdue'])->get(['total', 'status', 'due_at']);
        $overdue = $rows->filter(fn ($r) => $r->status === 'overdue' || ($r->due_at && CarbonImmutable::parse($r->due_at)->isPast()));

        return ['count' => $rows->count(), 'total' => round((float) $rows->sum('total'), 2), 'overdue_count' => $overdue->count(), 'overdue_total' => round((float) $overdue->sum('total'), 2)];
    }

    /** Monthly recurring revenue of active subscriptions (yearly plans count 1/12). */
    public function mrr(): array
    {
        $rows = DB::table('nodexa_subscriptions')->whereIn('status', ['active', 'cancel_pending', 'past_due'])->get(['amount', 'interval', 'status']);
        $mrr = 0.0;
        foreach ($rows as $row) {
            $mrr += (float) $row->amount / QuoteService::intervalMonths($row->interval);
        }

        return ['mrr' => round($mrr, 2), 'arr' => round($mrr * 12, 2), 'active' => $rows->where('status', '!=', 'cancel_pending')->count(), 'ending' => $rows->where('status', 'cancel_pending')->count()];
    }

    /** CSV for bookkeeping: semicolon separated, Danish decimals, UTF-8 with BOM. */
    public function csv(CarbonImmutable $from, CarbonImmutable $to): string
    {
        $num = fn (float $v) => number_format($v, 2, ',', '');
        $cell = function (string $v): string {
            // Keep spreadsheet apps from running a cell as a formula.
            if ($v !== '' && in_array($v[0], ['=', '+', '-', '@', "\t", "\r"], true) && !is_numeric(str_replace(',', '.', $v))) {
                $v = "'" . $v;
            }

            return '"' . str_replace('"', '""', $v) . '"';
        };
        $out = "\xEF\xBB\xBF" . implode(';', array_map($cell, ['Dato', 'Bilag', 'Type', 'Kunde', 'E-mail', 'Beløb uden moms', 'Moms', 'Beløb inkl. moms', 'Valuta', 'Betaling'])) . "\r\n";
        foreach ($this->entries($from, $to) as $e) {
            $out .= implode(';', array_map($cell, [
                CarbonImmutable::parse($e['date'])->format('d-m-Y'), (string) $e['number'], $e['type'], $e['customer'], $e['email'],
                $num($e['total'] - $e['vat']), $num($e['vat']), $num($e['total']), (string) $e['currency'],
                self::METHOD_LABELS[$e['method']] ?? (CreditNoteService::METHODS[$e['method']] ?? (string) $e['method']),
            ])) . "\r\n";
        }

        return $out;
    }

    private function row(string $type, ?string $number, $userId, $date, float $total, float $vat, ?string $currency, ?string $method, string $ref, int $id): array
    {
        return [
            'type' => $type, 'number' => $number ?: '#' . $id, 'user_id' => (int) $userId, 'date' => (string) CarbonImmutable::parse($date)->format('Y-m-d H:i:s'),
            'total' => round($total, 2), 'vat' => round($vat, 2), 'currency' => strtoupper($currency ?: 'DKK'), 'method' => (string) $method, 'ref' => $ref, 'id' => $id,
        ];
    }
}
