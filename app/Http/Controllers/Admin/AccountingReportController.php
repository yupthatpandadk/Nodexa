<?php

namespace Pterodactyl\Http\Controllers\Admin;

use Carbon\CarbonImmutable;
use Illuminate\View\View;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Pterodactyl\Http\Controllers\Controller;
use Pterodactyl\Services\Nodexa\AccountingReportService;

class AccountingReportController extends Controller
{
    public function __construct(private AccountingReportService $reports)
    {
    }

    public function index(Request $request): View
    {
        [$key, $from, $to] = $this->period($request);

        return view('admin.accounting.index', [
            'report' => $this->reports->report($from, $to),
            'entries' => array_reverse(array_slice($this->reports->entries($from, $to), -50)),
            'from' => $from,
            'to' => $to,
            'preset' => $key,
            'presets' => AccountingReportService::presets(),
        ]);
    }

    public function export(Request $request): Response
    {
        [, $from, $to] = $this->period($request);
        $name = 'regnskab-' . $from->format('Y-m') . '-til-' . $to->format('Y-m') . '.csv';

        return response($this->reports->csv($from, $to), 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="' . $name . '"',
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    /** @return array{0: string, 1: CarbonImmutable, 2: CarbonImmutable} */
    private function period(Request $request): array
    {
        $presets = AccountingReportService::presets();
        $from = $request->query('from');
        $to = $request->query('to');
        $month = fn ($v) => is_string($v) && preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $v) ? CarbonImmutable::createFromFormat('!Y-m', $v) : null;
        if (($f = $month($from)) && ($t = $month($to))) {
            if ($t < $f) {
                [$f, $t] = [$t, $f];
            }
            if ($f->diffInMonths($t) > 36) {
                $f = $t->subMonths(36);
            }

            return ['custom', $f->startOfMonth(), $t->endOfMonth()];
        }
        $key = array_key_exists((string) $request->query('period'), $presets) ? (string) $request->query('period') : 'year';

        return [$key, $presets[$key][1], $presets[$key][2]];
    }
}
