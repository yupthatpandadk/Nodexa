<?php

namespace Pterodactyl\Services\Nodexa;

use Illuminate\Support\Carbon;

/**
 * Builds a one-page A4 PDF of an invoice without external libraries. Uses the
 * standard Helvetica fonts (WinAnsi encoding), so Danish letters work and no
 * font files are embedded. Long item lists continue on extra pages.
 */
class InvoicePdf
{
    private const W = 595.28;
    private const H = 841.89;
    private const M = 50;

    /** @var string[] content stream per page */
    private array $pages = [];
    private string $page = '';

    /**
     * @param object $invoice row from nodexa_invoices
     * @param iterable<object> $items rows from nodexa_invoice_items
     * @param object $customer user row (name_first, name_last, username, email)
     * @param array{name: string, pay_to: string, footer: string} $company
     */
    /**
     * @param array{title?: string, statuses?: array<string, string>, to?: string, date_label?: string, date?: mixed, due_label?: string, due?: mixed, notes?: ?string, footer?: string} $doc
     *        Overrides used to render other documents, such as quotes.
     */
    public function render(object $invoice, iterable $items, object $customer, array $company, array $doc = []): string
    {
        $this->pages = [];
        $this->page = '';
        $money = fn ($v) => number_format((float) $v, 2, ',', '.') . ' ' . ($invoice->currency ?: 'DKK');
        $date = fn ($v) => $v ? Carbon::parse($v)->format('d.m.Y') : '–';
        $statusLabels = array_merge(['unpaid' => 'UBETALT', 'overdue' => 'FORFALDEN', 'paid' => 'BETALT', 'cancelled' => 'ANNULLERET', 'refunded' => 'REFUNDERET'], $doc['statuses'] ?? []);

        // Header
        $this->text(self::M, 790, $company['name'], 22, true);
        $y = 770;
        foreach ($this->lines($company['pay_to']) as $line) {
            $this->text(self::M, $y, $line, 9, false, [0.35, 0.35, 0.38]);
            $y -= 12;
        }

        $this->textRight(self::W - self::M, 790, $doc['title'] ?? 'FAKTURA', 22, true);
        $this->textRight(self::W - self::M, 770, $invoice->number, 10);
        $status = $statusLabels[$invoice->status] ?? strtoupper((string) $invoice->status);
        $color = match ($invoice->status) {
            'paid', 'accepted' => [0.09, 0.55, 0.3],
            'overdue', 'declined' => [0.75, 0.15, 0.15],
            'unpaid', 'sent' => [0.8, 0.45, 0.05],
            default => [0.4, 0.4, 0.45],
        };
        $this->textRight(self::W - self::M, 752, $status, 12, true, $color);

        $y = min($y, 735) - 10;
        $this->line(self::M, $y, self::W - self::M, $y, 0.6);

        // Billed to + dates
        $y -= 22;
        $this->text(self::M, $y, $doc['to'] ?? 'FAKTURERES TIL', 8, true, [0.4, 0.4, 0.45]);
        $this->text(330, $y, $doc['date_label'] ?? 'FAKTURADATO', 8, true, [0.4, 0.4, 0.45]);
        $this->text(440, $y, $doc['due_label'] ?? 'FORFALDSDATO', 8, true, [0.4, 0.4, 0.45]);
        $name = trim(($customer->name_first ?? '') . ' ' . ($customer->name_last ?? '')) ?: ($customer->username ?? '');
        $this->text(self::M, $y - 15, $name, 11, true);
        $this->text(self::M, $y - 29, (string) ($customer->email ?? ''), 10);
        $this->text(330, $y - 15, $date(array_key_exists('date', $doc) ? $doc['date'] : $invoice->created_at), 11);
        $this->text(440, $y - 15, $date(array_key_exists('due', $doc) ? $doc['due'] : ($invoice->due_at ?? null)), 11);
        if ($invoice->status === 'paid' && $invoice->paid_at) {
            $this->text(330, $y - 31, 'BETALT', 8, true, [0.4, 0.4, 0.45]);
            $this->text(330, $y - 44, $date($invoice->paid_at), 11);
        }

        // Items
        $y -= 80;
        $this->rect(self::M, $y - 6, self::W - 2 * self::M, 22, [0.95, 0.95, 0.96]);
        $this->text(self::M + 8, $y, 'BESKRIVELSE', 8, true, [0.35, 0.35, 0.4]);
        $this->textRight(380, $y, 'ANTAL', 8, true, [0.35, 0.35, 0.4]);
        $this->textRight(462, $y, 'PRIS', 8, true, [0.35, 0.35, 0.4]);
        $this->textRight(self::W - self::M - 8, $y, 'BELØB', 8, true, [0.35, 0.35, 0.4]);
        $y -= 26;

        foreach ($items as $item) {
            $wrapped = $this->wrap((string) $item->description, 260, 10);
            if ($y - 14 * count($wrapped) < 140) {
                $this->newPage();
                $y = 790;
            }
            $qty = rtrim(rtrim(number_format((float) $item->quantity, 2, ',', '.'), '0'), ',');
            $this->textRight(380, $y, $qty, 10);
            $this->textRight(462, $y, $money($item->unit_price), 10);
            $this->textRight(self::W - self::M - 8, $y, $money($item->total), 10);
            foreach ($wrapped as $i => $line) {
                $this->text(self::M + 8, $y - 14 * $i, $line, 10);
            }
            $y -= 14 * count($wrapped) + 8;
            $this->line(self::M, $y + 4, self::W - self::M, $y + 4, 0.3, [0.85, 0.85, 0.87]);
            $y -= 6;
        }

        // Totals
        $y -= 8;
        $rows = [['Subtotal', $money($invoice->subtotal)]];
        if ((float) ($invoice->discount ?? 0) > 0) {
            $rows[] = ['Rabat', '− ' . $money($invoice->discount)];
        }
        if ((float) ($invoice->tax ?? 0) > 0) {
            $rows[] = ['Moms', $money($invoice->tax)];
        }
        foreach ($rows as [$label, $value]) {
            $this->text(370, $y, $label, 10, false, [0.35, 0.35, 0.4]);
            $this->textRight(self::W - self::M - 8, $y, $value, 10);
            $y -= 17;
        }
        $this->line(370, $y + 9, self::W - self::M, $y + 9, 0.6);
        $y -= 6;
        $this->text(370, $y, 'Total', 12, true);
        $this->textRight(self::W - self::M - 8, $y, $money($invoice->total), 12, true);
        if (!empty($doc['vat'])) {
            foreach ([['Heraf moms ' . InvoiceSettings::rateLabel($doc['vat']['rate']), $money($doc['vat']['vat'])], ['Beløb uden moms', $money($doc['vat']['net'])]] as [$label, $value]) {
                $y -= 15;
                $this->text(370, $y, $label, 9, false, [0.35, 0.35, 0.4]);
                $this->textRight(self::W - self::M - 8, $y, $value, 9, false, [0.35, 0.35, 0.4]);
            }
        }

        if ($invoice->status === 'paid') {
            $methods = ['stripe' => 'kort (Stripe)', 'wallet' => 'Wallet-kredit', 'manual' => 'manuel betaling', 'bank_transfer' => 'bankoverførsel', 'discount' => 'rabat'];
            $y -= 34;
            $this->text(self::M, $y, 'Betalt ' . $date($invoice->paid_at) . ' med ' . ($methods[$invoice->payment_method] ?? ($invoice->payment_method ?: 'ukendt metode')) . '.', 10, false, [0.09, 0.55, 0.3]);
        }

        if (!empty($doc['notes'])) {
            $y -= 34;
            $this->text(self::M, $y, 'BEMÆRKNINGER', 8, true, [0.4, 0.4, 0.45]);
            $y -= 15;
            foreach ($this->lines((string) $doc['notes']) as $paragraph) {
                foreach ($this->wrap($paragraph, self::W - 2 * self::M, 10) as $line) {
                    if ($y < 90) {
                        $this->newPage();
                        $y = 790;
                    }
                    $this->text(self::M, $y, $line, 10);
                    $y -= 14;
                }
            }
        }

        // Footer
        $footer = $company['footer'] !== '' ? $company['footer'] : ($doc['footer'] ?? 'Tak for din betaling.');
        $fy = 60;
        foreach (array_slice($this->lines($footer), 0, 3) as $line) {
            $this->textCenter(self::W / 2, $fy, $line, 8, false, [0.45, 0.45, 0.5]);
            $fy -= 11;
        }

        return $this->build();
    }

    // ------------------------------------------------------------- drawing

    private function text(float $x, float $y, string $text, float $size, bool $bold = false, array $rgb = [0.1, 0.1, 0.12]): void
    {
        $this->page .= sprintf("BT %.3F %.3F %.3F rg /%s %.1F Tf %.2F %.2F Td (%s) Tj ET\n",
            $rgb[0], $rgb[1], $rgb[2], $bold ? 'F2' : 'F1', $size, $x, $y, $this->escape($this->encode($text)));
    }

    private function textRight(float $x, float $y, string $text, float $size, bool $bold = false, array $rgb = [0.1, 0.1, 0.12]): void
    {
        $this->text($x - $this->width($text, $size, $bold), $y, $text, $size, $bold, $rgb);
    }

    private function textCenter(float $x, float $y, string $text, float $size, bool $bold = false, array $rgb = [0.1, 0.1, 0.12]): void
    {
        $this->text($x - $this->width($text, $size, $bold) / 2, $y, $text, $size, $bold, $rgb);
    }

    private function line(float $x1, float $y1, float $x2, float $y2, float $width, array $rgb = [0.75, 0.75, 0.78]): void
    {
        $this->page .= sprintf("%.3F %.3F %.3F RG %.2F w %.2F %.2F m %.2F %.2F l S\n", $rgb[0], $rgb[1], $rgb[2], $width, $x1, $y1, $x2, $y2);
    }

    private function rect(float $x, float $y, float $w, float $h, array $rgb): void
    {
        $this->page .= sprintf("%.3F %.3F %.3F rg %.2F %.2F %.2F %.2F re f\n", $rgb[0], $rgb[1], $rgb[2], $x, $y, $w, $h);
    }

    private function newPage(): void
    {
        $this->pages[] = $this->page;
        $this->page = '';
    }

    /** @return string[] */
    private function lines(string $text): array
    {
        return array_values(array_filter(array_map('trim', preg_split('/\r\n|\r|\n/', $text) ?: []), fn ($l) => $l !== ''));
    }

    /** @return string[] */
    private function wrap(string $text, float $maxWidth, float $size): array
    {
        $out = [];
        $current = '';
        foreach (preg_split('/\s+/u', trim($text)) ?: [] as $word) {
            $candidate = $current === '' ? $word : $current . ' ' . $word;
            if ($current !== '' && $this->width($candidate, $size, false) > $maxWidth) {
                $out[] = $current;
                $current = $word;
            } else {
                $current = $candidate;
            }
        }
        if ($current !== '' || $out === []) {
            $out[] = $current;
        }

        return $out;
    }

    private function encode(string $text): string
    {
        $converted = @iconv('UTF-8', 'CP1252//TRANSLIT', $text);

        return $converted === false ? preg_replace('/[^\x20-\x7E]/', '?', $text) : $converted;
    }

    private function escape(string $text): string
    {
        return str_replace(['\\', '(', ')', "\r", "\n"], ['\\\\', '\\(', '\\)', '', ' '], $text);
    }

    private function width(string $text, float $size, bool $bold): float
    {
        $widths = $bold ? self::BOLD : self::REGULAR;
        $sum = 0;
        $encoded = $this->encode($text);
        for ($i = 0, $n = strlen($encoded); $i < $n; $i++) {
            $sum += $widths[ord($encoded[$i])] ?? 556;
        }

        return $sum * $size / 1000;
    }

    private function build(): string
    {
        $this->newPage();
        $objects = [];
        $objects[1] = '<< /Type /Catalog /Pages 2 0 R >>';
        $kids = [];
        $next = 5;
        $pageObjects = [];
        foreach ($this->pages as $content) {
            $pageId = $next++;
            $contentId = $next++;
            $kids[] = $pageId . ' 0 R';
            $pageObjects[$pageId] = sprintf('<< /Type /Page /Parent 2 0 R /MediaBox [0 0 %.2F %.2F] /Resources << /Font << /F1 3 0 R /F2 4 0 R >> >> /Contents %d 0 R >>', self::W, self::H, $contentId);
            $pageObjects[$contentId] = "<< /Length " . strlen($content) . " >>\nstream\n" . $content . "endstream";
        }
        $objects[2] = '<< /Type /Pages /Kids [' . implode(' ', $kids) . '] /Count ' . count($kids) . ' >>';
        $objects[3] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>';
        $objects[4] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold /Encoding /WinAnsiEncoding >>';
        $objects += $pageObjects;
        ksort($objects);

        $pdf = "%PDF-1.4\n%\xE2\xE3\xCF\xD3\n";
        $offsets = [];
        foreach ($objects as $id => $body) {
            $offsets[$id] = strlen($pdf);
            $pdf .= $id . " 0 obj\n" . $body . "\nendobj\n";
        }
        $xref = strlen($pdf);
        $pdf .= "xref\n0 " . (count($objects) + 1) . "\n0000000000 65535 f \n";
        foreach ($offsets as $offset) {
            $pdf .= sprintf("%010d 00000 n \n", $offset);
        }
        $pdf .= "trailer\n<< /Size " . (count($objects) + 1) . " /Root 1 0 R >>\nstartxref\n" . $xref . "\n%%EOF\n";

        return $pdf;
    }

    /** Helvetica glyph widths (1/1000 em), WinAnsi codes 32–255 that matter here. */
    private const REGULAR = [
        32 => 278, 33 => 278, 34 => 355, 35 => 556, 36 => 556, 37 => 889, 38 => 667, 39 => 191, 40 => 333, 41 => 333,
        42 => 389, 43 => 584, 44 => 278, 45 => 333, 46 => 278, 47 => 278, 48 => 556, 49 => 556, 50 => 556, 51 => 556,
        52 => 556, 53 => 556, 54 => 556, 55 => 556, 56 => 556, 57 => 556, 58 => 278, 59 => 278, 60 => 584, 61 => 584,
        62 => 584, 63 => 556, 64 => 1015, 65 => 667, 66 => 667, 67 => 722, 68 => 722, 69 => 667, 70 => 611, 71 => 778,
        72 => 722, 73 => 278, 74 => 500, 75 => 667, 76 => 556, 77 => 833, 78 => 722, 79 => 778, 80 => 667, 81 => 778,
        82 => 722, 83 => 667, 84 => 611, 85 => 722, 86 => 667, 87 => 944, 88 => 667, 89 => 667, 90 => 611, 91 => 278,
        92 => 278, 93 => 278, 94 => 469, 95 => 556, 96 => 333, 97 => 556, 98 => 556, 99 => 500, 100 => 556, 101 => 556,
        102 => 278, 103 => 556, 104 => 556, 105 => 222, 106 => 222, 107 => 500, 108 => 222, 109 => 833, 110 => 556,
        111 => 556, 112 => 556, 113 => 556, 114 => 333, 115 => 500, 116 => 278, 117 => 556, 118 => 500, 119 => 722,
        120 => 500, 121 => 500, 122 => 500, 123 => 334, 124 => 260, 125 => 334, 126 => 584, 128 => 556, 150 => 556,
        151 => 1000, 197 => 667, 198 => 1000, 216 => 778, 229 => 556, 230 => 889, 248 => 611, 233 => 556, 246 => 556, 252 => 556,
    ];

    private const BOLD = [
        32 => 278, 33 => 333, 34 => 474, 35 => 556, 36 => 556, 37 => 889, 38 => 722, 39 => 238, 40 => 333, 41 => 333,
        42 => 389, 43 => 584, 44 => 278, 45 => 333, 46 => 278, 47 => 278, 48 => 556, 49 => 556, 50 => 556, 51 => 556,
        52 => 556, 53 => 556, 54 => 556, 55 => 556, 56 => 556, 57 => 556, 58 => 333, 59 => 333, 60 => 584, 61 => 584,
        62 => 584, 63 => 611, 64 => 975, 65 => 722, 66 => 722, 67 => 722, 68 => 722, 69 => 667, 70 => 611, 71 => 778,
        72 => 722, 73 => 278, 74 => 556, 75 => 722, 76 => 611, 77 => 833, 78 => 722, 79 => 778, 80 => 667, 81 => 778,
        82 => 722, 83 => 667, 84 => 611, 85 => 722, 86 => 667, 87 => 944, 88 => 667, 89 => 667, 90 => 611, 91 => 333,
        92 => 278, 93 => 333, 94 => 584, 95 => 556, 96 => 333, 97 => 556, 98 => 611, 99 => 556, 100 => 611, 101 => 556,
        102 => 333, 103 => 611, 104 => 611, 105 => 278, 106 => 278, 107 => 556, 108 => 278, 109 => 889, 110 => 611,
        111 => 611, 112 => 611, 113 => 611, 114 => 389, 115 => 556, 116 => 333, 117 => 611, 118 => 556, 119 => 778,
        120 => 556, 121 => 556, 122 => 500, 123 => 389, 124 => 280, 125 => 389, 126 => 584, 128 => 556, 150 => 556,
        151 => 1000, 197 => 722, 198 => 1000, 216 => 778, 229 => 556, 230 => 889, 248 => 611, 233 => 556, 246 => 611, 252 => 611,
    ];
}
