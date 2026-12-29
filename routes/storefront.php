<?php

use Illuminate\Support\Facades\Route;
use Pterodactyl\Http\Controllers\StorefrontController;
use Pterodactyl\Http\Controllers\SupportTicketController;
use Pterodactyl\Http\Controllers\KnowledgebaseController;
use Pterodactyl\Http\Controllers\StatusController;
use Pterodactyl\Http\Controllers\ClientHubController;
use Pterodactyl\Http\Controllers\CfxEupController;
use Pterodactyl\Http\Controllers\FlaxVpsController;
use Pterodactyl\Http\Controllers\CartController;
use Pterodactyl\Http\Controllers\WalletController;
use Pterodactyl\Http\Controllers\SubscriptionController;
use Pterodactyl\Http\Controllers\StripePaymentController;
use Pterodactyl\Http\Controllers\StripeWebhookController;

Route::post('/webhooks/stripe', [StripeWebhookController::class, 'handle'])->name('stripe.webhook');

Route::get('/csrf/refresh', function () {
    $response = response()
        ->json(['token' => csrf_token()])
        ->header('Cache-Control', 'no-store, no-cache, must-revalidate, max-age=0')
        ->header('Pragma', 'no-cache');

    // Older Nodexa installs may still have a host-only session cookie on a
    // subdomain. Once the shared .nordicnode.org cookie is active, expire the
    // old host-only cookie so the browser cannot send two competing sessions.
    $sessionDomain = strtolower(ltrim((string) config('session.domain'), '.'));
    $host = strtolower(request()->getHost());

    if ($sessionDomain !== '' && $host !== $sessionDomain && str_ends_with($host, '.' . $sessionDomain)) {
        // Construct an explicitly host-only expired cookie; CookieJar's default
        // domain fallback would otherwise expire the shared session cookie.
        $response->withCookie(new \Symfony\Component\HttpFoundation\Cookie(
            (string) config('session.cookie'), '', 1, '/', null, request()->isSecure(), true
        ));
    }

    return $response;
})->name('csrf.refresh');

Route::get('/', [StorefrontController::class, 'index'])->name('store.home');
Route::post('/currency', function (\Illuminate\Http\Request $request) {
    $code = strtoupper((string) $request->input('currency'));
    if (!array_key_exists($code, \Pterodactyl\Services\Nodexa\Currencies::enabled())) {
        $code = \Pterodactyl\Services\Nodexa\Currencies::BASE;
    }
    $request->session()->put(\Pterodactyl\Services\Nodexa\Currencies::COOKIE, $code);

    return back()->withCookie(cookie()->forever(\Pterodactyl\Services\Nodexa\Currencies::COOKIE, $code));
})->middleware('throttle:30,1')->name('store.currency');
Route::get('/status', [StatusController::class, 'index'])->name('store.status');
Route::get('/status.json', [StatusController::class, 'json'])->middleware('throttle:60,1')->name('store.status.json');
Route::post('/status/subscribe', [StatusController::class, 'subscribe'])->middleware('throttle:5,10')->name('store.status.subscribe');
Route::get('/status/confirm/{token}', [StatusController::class, 'confirm'])->where('token', '[A-Za-z0-9]{48}')->middleware('throttle:20,1')->name('store.status.confirm');
Route::get('/status/unsubscribe/{token}', [StatusController::class, 'unsubscribePage'])->where('token', '[A-Za-z0-9]{48}')->name('store.status.unsubscribe');
Route::post('/status/unsubscribe/{token}', [StatusController::class, 'unsubscribe'])->where('token', '[A-Za-z0-9]{48}')->middleware('throttle:20,1')->name('store.status.unsubscribe.confirm');
Route::get('/r/{code}', [ClientHubController::class, 'referral'])->name('store.referral');
Route::get('/hosting', [StorefrontController::class, 'hosting'])->name('store.hosting');
Route::get('/vps', [FlaxVpsController::class, 'index'])->name('store.vps');
Route::get('/vps/{product}', [FlaxVpsController::class, 'show'])->name('store.vps.product');
Route::get('/features', [StorefrontController::class, 'features'])->name('store.features');
Route::get('/about', [StorefrontController::class, 'about'])->name('store.about');
Route::get('/support', [StorefrontController::class, 'support'])->name('store.support');
Route::view('/docs', 'store.docs')->name('store.docs');
Route::get('/knowledgebase', [KnowledgebaseController::class, 'index'])->name('knowledgebase.index');
Route::get('/knowledgebase/search', [KnowledgebaseController::class, 'search'])->name('knowledgebase.search');
Route::get('/avatars/{filename}', [\Pterodactyl\Http\Controllers\ProfileAvatarController::class, 'show'])->where('filename', '[A-Za-z0-9._-]+')->name('store.avatar');
Route::get('/knowledgebase/media/{filename}', [KnowledgebaseController::class, 'media'])->where('filename', '[A-Za-z0-9._-]+')->name('knowledgebase.media');
Route::get('/knowledgebase/category/{category:slug}', [KnowledgebaseController::class, 'category'])->name('knowledgebase.category');
Route::get('/knowledgebase/article/{article:slug}', [KnowledgebaseController::class, 'article'])->name('knowledgebase.article');
Route::post('/knowledgebase/article/{article:slug}/feedback', [KnowledgebaseController::class, 'feedback'])->name('knowledgebase.feedback');
Route::get('/store', [StorefrontController::class, 'hosting'])->name('store.index');
Route::get('/store/{product:slug}', [StorefrontController::class, 'show'])->name('store.product');
Route::middleware(['auth.session', \Pterodactyl\Http\Middleware\RequireTwoFactorAuthentication::class])->group(function () {
    Route::get('/client/platform', [\Pterodactyl\Http\Controllers\PlatformController::class, 'customer'])->middleware('auth')->name('store.client.platform');
    // Nodexa AI uses the authenticated customer session and the same required 2FA policy as the panel.
    Route::middleware(['auth', \Pterodactyl\Http\Middleware\RequireTwoFactorAuthentication::class])->group(function () {
        Route::get('/client/ai', [\Pterodactyl\Http\Controllers\AiChatController::class, 'index'])->name('store.client.ai');
        Route::get('/client/ai/context', [\Pterodactyl\Http\Controllers\AiChatController::class, 'context'])
            ->middleware('throttle:30,1,nodexa-ai-context')->name('store.client.ai.context');
        Route::post('/client/ai/chat', [\Pterodactyl\Http\Controllers\AiChatController::class, 'send'])
            ->middleware('throttle:6,1,nodexa-ai')->name('store.client.ai.send');
        Route::post('/client/ai/global', [\Pterodactyl\Http\Controllers\AiChatController::class, 'globalScan'])
            ->middleware('throttle:60,1,nodexa-ai-global')->name('store.client.ai.global');
        Route::post('/client/ai/confirm', [\Pterodactyl\Http\Controllers\AiChatController::class, 'confirm'])
            ->middleware('throttle:6,1,nodexa-ai-confirm')->name('store.client.ai.confirm');
    });
    Route::get('/cart', [CartController::class, 'index'])->name('store.cart');
    Route::post('/cart/coupon', [CartController::class, 'applyCoupon'])->name('store.cart.coupon');
    Route::delete('/cart/coupon', [CartController::class, 'removeCoupon'])->name('store.cart.coupon.remove');
    Route::post('/cart/server/{product:slug}', [CartController::class, 'addServer'])->name('store.cart.add-server');
    Route::post('/cart/vps/{product}', [CartController::class, 'addVps'])->name('store.cart.add-vps');
    Route::delete('/cart/items/{item}', [CartController::class, 'remove'])->name('store.cart.remove');
    Route::delete('/cart', [CartController::class, 'clear'])->name('store.cart.clear');
    Route::get('/cart/checkout', [CartController::class, 'checkout'])->name('store.cart.checkout');
    Route::post('/cart/checkout', [CartController::class, 'place'])->middleware('auth')->name('store.cart.place');
    Route::get('/cart/orders/{checkout}', [CartController::class, 'order'])->middleware('auth')->name('store.cart.order');
    Route::delete('/cart/orders/{checkout}', [CartController::class, 'destroy'])->middleware('auth')->name('store.cart.order.remove');
    Route::post('/cart/orders/{checkout}/stripe', [StripePaymentController::class, 'pay'])->middleware('auth')->name('store.cart.stripe.pay');
    Route::post('/cart/orders/{checkout}/stripe/cancel', [StripePaymentController::class, 'cancel'])->middleware('auth')->name('store.cart.stripe.cancel');
    Route::post('/cart/orders/{checkout}/wallet', [CartController::class, 'payWallet'])->middleware('auth')->name('store.cart.wallet.pay');
    Route::get('/cart/orders/{checkout}/stripe/success', [StripePaymentController::class, 'success'])->middleware('auth')->name('store.cart.stripe.success');
    Route::get('/client', [StorefrontController::class, 'dashboard'])->middleware('auth')->name('store.client');
    Route::get('/client/servers', [StorefrontController::class, 'clientServers'])->middleware('auth')->name('store.client.servers');
    Route::get('/client/services', [\Pterodactyl\Http\Controllers\ClientServicesController::class, 'index'])->middleware('auth')->name('store.client.services');
    Route::get('/client/invoices', [\Pterodactyl\Http\Controllers\ClientInvoicesController::class, 'index'])->middleware('auth')->name('store.client.invoices');
    Route::get('/client/invoices/{invoice}', [\Pterodactyl\Http\Controllers\ClientInvoicesController::class, 'show'])->whereNumber('invoice')->middleware('auth')->name('store.client.invoices.show');
    Route::get('/client/invoices/{invoice}/credit-notes/{note}/pdf', [\Pterodactyl\Http\Controllers\ClientInvoicesController::class, 'creditNotePdf'])->whereNumber('invoice')->whereNumber('note')->middleware('auth')->name('store.client.invoices.credit-note');
    Route::get('/client/invoices/{invoice}/pdf', [\Pterodactyl\Http\Controllers\ClientInvoicesController::class, 'pdf'])->whereNumber('invoice')->middleware('auth')->name('store.client.invoices.pdf');
    Route::post('/client/invoices/{invoice}/pay/wallet', [\Pterodactyl\Http\Controllers\ClientInvoicesController::class, 'payWallet'])->whereNumber('invoice')->middleware(['auth', 'throttle:10,1'])->name('store.client.invoices.pay.wallet');
    Route::post('/client/invoices/{invoice}/pay/card', [\Pterodactyl\Http\Controllers\ClientInvoicesController::class, 'payCard'])->whereNumber('invoice')->middleware(['auth', 'throttle:10,1'])->name('store.client.invoices.pay.card');
    Route::post('/client/invoices/{invoice}/transfer', [\Pterodactyl\Http\Controllers\ClientInvoicesController::class, 'reportTransfer'])->whereNumber('invoice')->middleware(['auth', 'throttle:10,1'])->name('store.client.invoices.transfer');
    Route::post('/client/autopay/setup', [\Pterodactyl\Http\Controllers\ClientInvoicesController::class, 'autopaySetup'])->middleware(['auth', 'throttle:6,1'])->name('store.client.autopay.setup');
    Route::get('/client/autopay/return', [\Pterodactyl\Http\Controllers\ClientInvoicesController::class, 'autopayReturn'])->middleware(['auth', 'throttle:20,1'])->name('store.client.autopay.return');
    Route::post('/client/autopay/disable', [\Pterodactyl\Http\Controllers\ClientInvoicesController::class, 'autopayDisable'])->middleware(['auth', 'throttle:10,1'])->name('store.client.autopay.disable');
    Route::get('/client/invoices/{invoice}/stripe/success', [\Pterodactyl\Http\Controllers\ClientInvoicesController::class, 'cardReturn'])->whereNumber('invoice')->middleware(['auth', 'throttle:20,1'])->name('store.client.invoices.stripe.success');
    Route::get('/client/announcements', [\Pterodactyl\Http\Controllers\ClientExtrasController::class, 'announcements'])->middleware('auth')->name('store.client.announcements');
    Route::get('/client/announcements/{announcement}', [\Pterodactyl\Http\Controllers\ClientExtrasController::class, 'announcement'])->whereNumber('announcement')->middleware('auth')->name('store.client.announcements.show');
    Route::get('/client/emails', [\Pterodactyl\Http\Controllers\ClientExtrasController::class, 'emails'])->middleware('auth')->name('store.client.emails');
    Route::get('/client/emails/{email}', [\Pterodactyl\Http\Controllers\ClientExtrasController::class, 'email'])->whereNumber('email')->middleware('auth')->name('store.client.emails.show');
    Route::get('/client/emails/{email}/body', [\Pterodactyl\Http\Controllers\ClientExtrasController::class, 'emailBody'])->whereNumber('email')->middleware('auth')->name('store.client.emails.body');
    Route::get('/client/contacts', [\Pterodactyl\Http\Controllers\ClientExtrasController::class, 'contacts'])->middleware('auth')->name('store.client.contacts');
    Route::post('/client/contacts', [\Pterodactyl\Http\Controllers\ClientExtrasController::class, 'storeContact'])->middleware(['auth', 'throttle:20,1'])->name('store.client.contacts.store');
    Route::patch('/client/contacts/{contact}', [\Pterodactyl\Http\Controllers\ClientExtrasController::class, 'updateContact'])->whereNumber('contact')->middleware(['auth', 'throttle:20,1'])->name('store.client.contacts.update');
    Route::delete('/client/contacts/{contact}', [\Pterodactyl\Http\Controllers\ClientExtrasController::class, 'destroyContact'])->whereNumber('contact')->middleware('auth')->name('store.client.contacts.delete');
    Route::get('/client/domains', [\Pterodactyl\Http\Controllers\ClientDomainsController::class, 'index'])->middleware(['auth', 'throttle:40,1'])->name('store.client.domains');
    Route::post('/client/domains', [\Pterodactyl\Http\Controllers\ClientDomainsController::class, 'order'])->middleware(['auth', 'throttle:10,1'])->name('store.client.domains.order');
    Route::patch('/client/domains/{domain}', [\Pterodactyl\Http\Controllers\ClientDomainsController::class, 'update'])->whereNumber('domain')->middleware(['auth', 'throttle:20,1'])->name('store.client.domains.update');
    Route::get('/client/quotes', [\Pterodactyl\Http\Controllers\ClientExtrasController::class, 'quotes'])->middleware('auth')->name('store.client.quotes');
    Route::get('/client/quotes/{quote}', [\Pterodactyl\Http\Controllers\ClientExtrasController::class, 'quote'])->whereNumber('quote')->middleware('auth')->name('store.client.quotes.show');
    Route::get('/client/quotes/{quote}/pdf', [\Pterodactyl\Http\Controllers\ClientExtrasController::class, 'quotePdf'])->whereNumber('quote')->middleware('auth')->name('store.client.quotes.pdf');
    Route::post('/client/quotes/{quote}/accept', [\Pterodactyl\Http\Controllers\ClientExtrasController::class, 'acceptQuote'])->whereNumber('quote')->middleware(['auth', 'throttle:10,1'])->name('store.client.quotes.accept');
    Route::post('/client/quotes/{quote}/decline', [\Pterodactyl\Http\Controllers\ClientExtrasController::class, 'declineQuote'])->whereNumber('quote')->middleware(['auth', 'throttle:10,1'])->name('store.client.quotes.decline');
    Route::get('/client/services/{type}/{id}', [\Pterodactyl\Http\Controllers\ClientServicesController::class, 'show'])->whereIn('type', ['server', 'vps', 'eup'])->whereNumber('id')->middleware('auth')->name('store.client.services.show');
    Route::post('/client/services/server/{id}/upgrade', [\Pterodactyl\Http\Controllers\ClientServicesController::class, 'upgrade'])->whereNumber('id')->middleware(['auth', 'throttle:10,1'])->name('store.client.services.upgrade');
    Route::get('/client/billing', [StorefrontController::class, 'clientBilling'])->middleware('auth')->name('store.client.billing');
    Route::post('/client/billing/subscriptions/{subscription}/cancel', [SubscriptionController::class, 'cancel'])->whereNumber('subscription')->middleware('throttle:5,1')->middleware('auth')->name('store.client.subscription.cancel');
    Route::post('/client/billing/subscriptions/{subscription}/undo', [SubscriptionController::class, 'undo'])->whereNumber('subscription')->middleware('throttle:5,1')->middleware('auth')->name('store.client.subscription.undo');
    Route::get('/client/wallet', [WalletController::class, 'index'])->middleware('auth')->name('store.client.wallet');
    Route::get('/client/profile', [StorefrontController::class, 'clientProfile'])->middleware('auth')->name('store.client.profile');
    Route::post('/client/profile/avatar', [\Pterodactyl\Http\Controllers\ProfileAvatarController::class, 'update'])->middleware(['auth', 'throttle:10,1'])->name('store.client.profile.avatar');
    Route::delete('/client/profile/avatar', [\Pterodactyl\Http\Controllers\ProfileAvatarController::class, 'destroy'])->middleware(['auth', 'throttle:10,1'])->name('store.client.profile.avatar.destroy');
    Route::get('/client/eup-keys', [CfxEupController::class, 'index'])->middleware('auth')->name('store.client.eup-keys');
    Route::get('/client/vps', [FlaxVpsController::class, 'client'])->middleware('auth')->name('store.client.vps');
    Route::get('/client/vps/{service}', [FlaxVpsController::class, 'clientService'])->whereNumber('service')->middleware('auth')->name('store.client.vps.show');
    Route::get('/client/vps/{service}/backups', [FlaxVpsController::class, 'clientBackups'])->whereNumber('service')->middleware('throttle:15,1')->middleware('auth')->name('store.client.vps.backups');
    Route::post('/client/vps/{service}/password', [FlaxVpsController::class, 'savePassword'])->whereNumber('service')->middleware('throttle:10,1')->middleware('auth')->middleware(\Pterodactyl\Http\Middleware\VpsCredentialLock::class)->name('store.client.vps.password.save');
    Route::post('/client/vps/{service}/password/reset', [FlaxVpsController::class, 'resetPassword'])->whereNumber('service')->middleware('throttle:2,15')->middleware('auth')->middleware(\Pterodactyl\Http\Middleware\VpsCredentialLock::class)->name('store.client.vps.password.reset');
    Route::post('/client/vps/{service}/password/reveal', [FlaxVpsController::class, 'revealPassword'])->whereNumber('service')->middleware('throttle:5,1')->middleware('auth')->middleware(\Pterodactyl\Http\Middleware\VpsCredentialLock::class)->name('store.client.vps.password.reveal');
    Route::delete('/client/vps/{service}/password', [FlaxVpsController::class, 'deletePassword'])->whereNumber('service')->middleware('throttle:10,1')->middleware('auth')->middleware(\Pterodactyl\Http\Middleware\VpsCredentialLock::class)->name('store.client.vps.password.delete');
    Route::post('/client/vps/{service}/action', [FlaxVpsController::class, 'action'])->middleware('auth')->name('store.client.vps.action');
    Route::post('/vps/{product}/order', [FlaxVpsController::class, 'order'])->middleware('auth')->name('store.vps.order');
    Route::get('/vps/orders/{service}/checkout', [FlaxVpsController::class, 'checkout'])->middleware('auth')->name('store.vps.checkout');
    Route::get('/client/discord/link', [\Pterodactyl\Http\Controllers\DiscordLinkController::class, 'redirect'])->middleware(['auth', 'throttle:10,1'])->name('store.client.discord.link');
    Route::get('/client/discord/callback', [\Pterodactyl\Http\Controllers\DiscordLinkController::class, 'callback'])->middleware(['auth', 'throttle:10,1'])->name('store.client.discord.callback');
    Route::post('/client/discord/unlink', [\Pterodactyl\Http\Controllers\DiscordLinkController::class, 'unlink'])->middleware('auth')->name('store.client.discord.unlink');
    Route::post('/client/discord/dm', [\Pterodactyl\Http\Controllers\DiscordLinkController::class, 'dm'])->middleware('auth')->name('store.client.discord.dm');
    Route::get('/client/hub', [ClientHubController::class, 'index'])->middleware('auth')->name('store.client.hub');
    Route::post('/client/hub/notifications/{notification}/read', [ClientHubController::class, 'markNotification'])->middleware('auth')->name('store.client.hub.notifications.read');
    Route::post('/client/hub/notifications/read-all', [ClientHubController::class, 'markAllNotifications'])->middleware('auth')->name('store.client.hub.notifications.read-all');
    Route::post('/client/hub/backups', [ClientHubController::class, 'saveBackupPolicy'])->middleware('auth')->name('store.client.hub.backups.save');
    Route::post('/client/hub/addons', [ClientHubController::class, 'requestAddon'])->middleware('auth')->name('store.client.hub.addons.order');
    Route::post('/client/hub/affiliate', [ClientHubController::class, 'enableAffiliate'])->middleware('auth')->name('store.client.hub.affiliate.enable');
    Route::post('/client/hub/organizations', [ClientHubController::class, 'createOrganization'])->middleware('auth')->name('store.client.hub.organizations.create');
    Route::post('/client/hub/organizations/{organization}/members', [ClientHubController::class, 'addOrganizationMember'])->middleware('auth')->name('store.client.hub.organizations.members');
    Route::post('/client/hub/organizations/{organization}/servers', [ClientHubController::class, 'attachOrganizationServer'])->middleware('auth')->name('store.client.hub.organizations.servers');
    Route::post('/client/hub/webhooks', [ClientHubController::class, 'createWebhook'])->middleware('auth')->name('store.client.hub.webhooks.create');
    Route::post('/client/hub/webhooks/{webhook}/test', [ClientHubController::class, 'testWebhook'])->middleware('auth')->name('store.client.hub.webhooks.test');
    Route::delete('/client/hub/webhooks/{webhook}', [ClientHubController::class, 'deleteWebhook'])->middleware('auth')->name('store.client.hub.webhooks.delete');
    Route::post('/client/hub/api-tokens', [ClientHubController::class, 'createApiToken'])->middleware('auth')->name('store.client.hub.tokens.create');
    Route::delete('/client/hub/api-tokens/{token}', [ClientHubController::class, 'revokeApiToken'])->middleware('auth')->name('store.client.hub.tokens.revoke');
    Route::get('/client/tickets', [SupportTicketController::class, 'index'])->middleware('auth')->name('store.client.tickets');
    Route::get('/client/tickets/new', [SupportTicketController::class, 'create'])->middleware('auth')->name('store.client.tickets.create');
    Route::post('/client/tickets', [SupportTicketController::class, 'store'])->middleware('auth')->name('store.client.tickets.store');
    Route::get('/client/tickets/suggestions', [SupportTicketController::class, 'suggestions'])->middleware('throttle:30,1')->middleware('auth')->name('store.client.tickets.suggestions');
    Route::post('/client/tickets/{ticket}/reopen', [SupportTicketController::class, 'reopen'])->middleware('auth')->name('store.client.tickets.reopen');
    Route::post('/client/tickets/{ticket}/feedback', [SupportTicketController::class, 'feedback'])->middleware('auth')->name('store.client.tickets.feedback');
    Route::post('/client/tickets/{ticket}/messages/{message}/rating', [SupportTicketController::class, 'rateReply'])->middleware('auth')->name('store.client.tickets.rating');
    Route::get('/client/tickets/{ticket}', [SupportTicketController::class, 'show'])->middleware('auth')->name('store.client.tickets.show');
    Route::post('/client/tickets/{ticket}/reply', [SupportTicketController::class, 'reply'])->middleware('auth')->name('store.client.tickets.reply');
    Route::post('/client/tickets/{ticket}/close', [SupportTicketController::class, 'close'])->middleware('auth')->name('store.client.tickets.close');
    Route::get('/client/tickets/{ticket}/attachments/{attachment}', [SupportTicketController::class, 'attachment'])->middleware('auth')->name('store.client.tickets.attachment');
    Route::get('/account', [StorefrontController::class, 'dashboard'])->middleware('auth')->withoutMiddleware(\Pterodactyl\Http\Middleware\RequireTwoFactorAuthentication::class)->name('store.dashboard');
    Route::post('/store/{product:slug}/order', [StorefrontController::class, 'order'])->name('store.order');
    Route::get('/billing/orders', [StorefrontController::class, 'orders'])->name('store.orders');
    Route::get('/billing/orders/{order}/checkout', [StorefrontController::class, 'checkout'])->name('store.checkout');
    Route::delete('/billing/orders/{order}', [StorefrontController::class, 'destroyOrder'])->name('store.order.remove');
});
