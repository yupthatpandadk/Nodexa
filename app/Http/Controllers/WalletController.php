<?php

namespace Pterodactyl\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\View\View;
use Pterodactyl\Services\Nodexa\WalletService;
use Pterodactyl\Services\Nodexa\WalletUsagePolicy;

class WalletController extends Controller
{
    /** Wallet now lives on the billing page; old links keep working. */
    public function index(): \Illuminate\Http\RedirectResponse
    {
        return redirect()->to(route('store.client.billing') . '#kredit');
    }
}
