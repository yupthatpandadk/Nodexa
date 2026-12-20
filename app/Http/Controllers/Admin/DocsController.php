<?php

namespace Pterodactyl\Http\Controllers\Admin;

use Illuminate\View\View;
use Illuminate\Http\RedirectResponse;
use Prologue\Alerts\AlertsMessageBag;
use Pterodactyl\Http\Controllers\Controller;
use Pterodactyl\Services\Nodexa\DocsLibrary;
use Pterodactyl\Services\Knowledgebase\KnowledgebaseRenderer;

class DocsController extends Controller
{
    public function __construct(private KnowledgebaseRenderer $renderer)
    {
    }

    public function show(?string $page = null): View
    {
        $pages = DocsLibrary::adminPages();
        abort_if($pages === [], 404);
        $page = $page ?? array_key_first($pages);
        abort_unless(isset($pages[$page]), 404);
        $keys = array_keys($pages);
        $index = array_search($page, $keys, true);

        return view('admin.docs', [
            'pages' => $pages,
            'current' => $pages[$page],
            'html' => $this->renderer->render($pages[$page]['body']),
            'previous' => $index > 0 ? $pages[$keys[$index - 1]] : null,
            'next' => $index < count($keys) - 1 ? $pages[$keys[$index + 1]] : null,
        ]);
    }

    /** Re-adds any missing built-in customer articles to the Vidensbase. */
    public function installCustomer(AlertsMessageBag $alert): RedirectResponse
    {
        $added = DocsLibrary::installCustomerDocs();
        $alert->success($added > 0 ? $added . ' kundeartikler er lagt i Vidensbasen.' : 'Alle kundeartikler findes allerede i Vidensbasen.')->flash();

        return redirect()->route('admin.docs', '13-support');
    }
}
