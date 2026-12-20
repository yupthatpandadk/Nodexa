<?php

namespace Pterodactyl\Http\Controllers\Admin;

use Illuminate\View\View;
use Illuminate\Http\Request;
use Illuminate\Http\RedirectResponse;
use Prologue\Alerts\AlertsMessageBag;
use Pterodactyl\Http\Controllers\Controller;
use Pterodactyl\Services\Nodexa\EmailTemplates;
use Pterodactyl\Services\Nodexa\InvoiceMailService;

class MailTemplateController extends Controller
{
    public function __construct(private AlertsMessageBag $alert)
    {
    }

    public function index(): View
    {
        $templates = [];
        foreach (EmailTemplates::all() as $key => $template) {
            $stored = EmailTemplates::stored($key);
            $templates[$template['group']][$key] = $template + [
                'enabled' => EmailTemplates::enabled($key),
                'customised' => count(array_diff_key($stored, ['enabled' => 1])) > 0,
            ];
        }

        return view('admin.mail-templates.index', ['groups' => $templates]);
    }

    public function edit(string $template): View
    {
        $all = EmailTemplates::all();
        abort_unless(isset($all[$template]), 404);

        return view('admin.mail-templates.edit', [
            'key' => $template,
            'template' => $all[$template],
            'stored' => EmailTemplates::stored($template),
            'enabled' => EmailTemplates::enabled($template),
            'fields' => EmailTemplates::FIELDS[$all[$template]['layout']],
            'preview' => $this->preview($template),
        ]);
    }

    public function update(Request $request, string $template): RedirectResponse
    {
        $all = EmailTemplates::all();
        abort_unless(isset($all[$template]), 404);
        $rules = ['enabled' => 'nullable|boolean'];
        foreach (array_keys(EmailTemplates::FIELDS[$all[$template]['layout']]) as $field) {
            $rules[$field] = 'nullable|string|max:' . ($field === 'body' ? 5000 : 1000);
        }
        $data = $request->validate($rules);
        if (!empty($all[$template]['locked'])) {
            $data['enabled'] = true;
        }
        EmailTemplates::save($template, $data);
        $this->alert->success('Skabelonen er gemt.')->flash();

        return redirect()->route('admin.mail.templates.edit', $template);
    }

    public function reset(string $template): RedirectResponse
    {
        abort_unless(isset(EmailTemplates::all()[$template]), 404);
        EmailTemplates::reset($template);
        $this->alert->success('Skabelonen bruger nu standardteksten igen.')->flash();

        return redirect()->route('admin.mail.templates.edit', $template);
    }

    /** The mail rendered with example values, for the preview frame. */
    private function preview(string $key): string
    {
        $template = EmailTemplates::all()[$key];
        $sample = EmailTemplates::sample($key);
        $texts = EmailTemplates::render($key, $sample);
        try {
            if ($template['layout'] === 'message') {
                $body = $texts['body'];
                if (str_starts_with($key, 'ticket_')) {
                    $body = 'Hej ' . $sample['fornavn'] . ",\n\n" . $body . "\n\n" . url('/client/tickets/1') . "\n\nDu kan svare direkte på denne mail.";
                }

                return view('emails.nodexa-message', ['recipient' => $sample['navn'], 'body' => $body])->render();
            }
            if ($template['layout'] === 'vps') {
                return view('emails.nodexa-vps-ready', [
                    'texts' => $texts, 'name' => $sample['navn'], 'brand' => \Pterodactyl\Services\Nodexa\InvoiceSettings::get('company'),
                    'serviceId' => $sample['vps_id'], 'hostname' => $sample['hostname'], 'os' => $sample['os'], 'osUser' => 'root',
                    'password' => '••••••••••••', 'panel' => '#', 'logoUrl' => null,
                ])->render();
            }
            $mail = [
                'subject' => $texts['subject'],
                'preheader' => $texts['subject'],
                'badge' => ['text' => ['invoice_paid' => '✓ BETALT', 'invoice_overdue' => 'FORFALDEN', 'invoice_reminder' => 'FORFALDER SNART', 'quote' => 'NYT TILBUD'][$key] ?? 'NY FAKTURA', 'tone' => ['invoice_paid' => 'good', 'invoice_overdue' => 'bad', 'invoice_reminder' => 'warn'][$key] ?? 'info'],
                'heading' => $texts['heading'] ?? $texts['subject'],
                'intro' => $texts['intro'] ?? 'Vi har lavet et tilbud til dig. Se det igennem, og accepter eller afvis det i kundeområdet.',
                'outro' => $texts['outro'] ?? 'Accepterer du tilbuddet, får du en faktura med det samme.',
                'details' => $key === 'quote' ? ['Tilbudsnummer' => $sample['tilbudsnummer'], 'Pris i alt' => $sample['beløb'], 'Gælder til' => $sample['gyldig_til']] : ['Fakturanummer' => $sample['fakturanummer'], 'Beløb' => $sample['beløb'], 'Forfaldsdato' => $sample['forfaldsdato']],
                'items' => collect([(object) ['description' => 'Minecraft Stone · 1 måned', 'quantity' => 1, 'unit_price' => 149, 'total' => 149, 'billing_cycle' => 'monthly']]),
                'total' => $sample['beløb'],
                'money' => fn ($v) => number_format((float) $v, 2, ',', '.') . ' DKK',
                'cycles' => \Pterodactyl\Services\Nodexa\QuoteService::CYCLES,
                'button' => ['label' => $texts['button'] ?? 'Se fakturaen', 'url' => '#'],
            ];

            return view('emails.nodexa-billing', app(InvoiceMailService::class)->viewData($mail, $sample['navn']))->render();
        } catch (\Throwable $e) {
            report($e);

            return '<p style="font-family:sans-serif">Forhåndsvisningen kunne ikke vises.</p>';
        }
    }
}
