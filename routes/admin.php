<?php

use Illuminate\Support\Facades\Route;
use Pterodactyl\Http\Controllers\Admin;
use Pterodactyl\Http\Middleware\Admin\Servers\ServerInstalled;

Route::get('/', [Admin\BaseController::class, 'index'])->name('admin.index');
Route::get('/platform', [\Pterodactyl\Http\Controllers\PlatformController::class, 'admin'])->name('admin.platform');

// Owner-only AI configuration. AdminPermission also denies delegated roles for this area.
Route::get('/ai', [Admin\AiSettingsController::class, 'index'])->name('admin.ai');
Route::post('/ai', [Admin\AiSettingsController::class, 'save'])->middleware('throttle:10,1')->name('admin.ai.save');
Route::post('/ai/test', [Admin\AiSettingsController::class, 'test'])->middleware('throttle:3,1,nodexa-ai-test')->name('admin.ai.test');

    
// Nodexa Discord bot (owner-only: holds the bot token)
Route::get('/discord', [Admin\DiscordController::class, 'index'])->name('admin.discord');
Route::post('/discord', [Admin\DiscordController::class, 'save'])->middleware('throttle:10,1')->name('admin.discord.save');
Route::post('/discord/commands', [Admin\DiscordController::class, 'register'])->middleware('throttle:5,1')->name('admin.discord.commands');
Route::post('/discord/test', [Admin\DiscordController::class, 'test'])->middleware('throttle:5,1')->name('admin.discord.test');
Route::get('/discord/giveaways', [Admin\DiscordController::class, 'giveaways'])->name('admin.discord.giveaways');
Route::post('/discord/giveaways', [Admin\DiscordController::class, 'giveawayStore'])->middleware('throttle:10,1')->name('admin.discord.giveaways.store');
Route::post('/discord/giveaways/{id}/end', [Admin\DiscordController::class, 'giveawayEnd'])->whereNumber('id')->middleware('throttle:10,1')->name('admin.discord.giveaways.end');
Route::post('/discord/giveaways/{id}/reroll', [Admin\DiscordController::class, 'giveawayReroll'])->whereNumber('id')->middleware('throttle:10,1')->name('admin.discord.giveaways.reroll');
Route::post('/discord/giveaways/{id}/cancel', [Admin\DiscordController::class, 'giveawayCancel'])->whereNumber('id')->middleware('throttle:10,1')->name('admin.discord.giveaways.cancel');
Route::post('/discord/roles', [Admin\DiscordController::class, 'syncRoles'])->middleware('throttle:3,1')->name('admin.discord.roles');

// Nodexa Proxmox VE (owner-only, read-only inventory)
Route::get('/proxmox', [Admin\ProxmoxController::class, 'index'])->name('admin.proxmox');
Route::get('/proxmox/templates', [Admin\ProxmoxVmTemplatesController::class, 'index'])->name('admin.proxmox.templates');
Route::post('/proxmox/templates', [Admin\ProxmoxVmTemplatesController::class, 'store'])->middleware('throttle:5,1')->name('admin.proxmox.templates.store');
Route::delete('/proxmox/templates/{template}', [Admin\ProxmoxVmTemplatesController::class, 'destroy'])->whereNumber('template')->middleware('throttle:5,1')->name('admin.proxmox.templates.delete');
Route::post('/proxmox/templates/{template}/deploy', [Admin\ProxmoxVmTemplatesController::class, 'deploy'])->whereNumber('template')->middleware('throttle:3,1')->name('admin.proxmox.templates.deploy');
Route::post('/proxmox/deployments/refresh', [Admin\ProxmoxVmTemplatesController::class, 'refresh'])->middleware('throttle:10,1')->name('admin.proxmox.deployments.refresh');

Route::post('/proxmox', [Admin\ProxmoxController::class, 'store'])->middleware('throttle:5,1')->name('admin.proxmox.store');
Route::patch('/proxmox/{connection}', [Admin\ProxmoxController::class, 'update'])->whereNumber('connection')->middleware('throttle:5,1')->name('admin.proxmox.update');
Route::post('/proxmox/{connection}/sync', [Admin\ProxmoxController::class, 'sync'])->whereNumber('connection')->middleware('throttle:10,1')->name('admin.proxmox.sync');
Route::delete('/proxmox/{connection}', [Admin\ProxmoxController::class, 'destroy'])->whereNumber('connection')->middleware('throttle:5,1')->name('admin.proxmox.delete');


// Flax VPS Reseller
Route::get('/flax-reseller', [Admin\FlaxResellerController::class, 'index'])->name('admin.flax-reseller');
Route::post('/flax-reseller/settings', [Admin\FlaxResellerController::class, 'saveSettings'])->name('admin.flax.settings');
Route::post('/flax-reseller/test', [Admin\FlaxResellerController::class, 'testConnection'])->name('admin.flax.test');
Route::post('/flax-reseller/templates/sync', [Admin\FlaxResellerController::class, 'syncTemplates'])->name('admin.flax.templates.sync');
Route::post('/flax-reseller/products', [Admin\FlaxResellerController::class, 'storeProduct'])->name('admin.flax.products.store');
Route::post('/flax-reseller/products/import-presets', [Admin\FlaxResellerController::class, 'importPresetProducts'])->name('admin.flax.products.import-presets');
Route::patch('/flax-reseller/products/{product}', [Admin\FlaxResellerController::class, 'updateProduct'])->name('admin.flax.products.update');
Route::delete('/flax-reseller/products/{product}', [Admin\FlaxResellerController::class, 'deleteProduct'])->name('admin.flax.products.delete');
Route::post('/flax-reseller/services/{service}/action', [Admin\FlaxResellerController::class, 'serviceAction'])->name('admin.flax.services.action');

// Nodexa Operations Suite
Route::get('/wallet', [Admin\WalletController::class, 'index'])->name('admin.wallet');
Route::post('/wallet/credit', [Admin\WalletController::class, 'credit'])->name('admin.wallet.credit');
Route::post('/wallet/settings', [Admin\WalletController::class, 'saveSettings'])->name('admin.wallet.settings');
Route::post('/wallet/refund-checkout/{checkout}', [Admin\WalletController::class, 'refundCheckout'])->name('admin.wallet.refund-checkout');
Route::get('/operations', [Admin\OperationsController::class, 'index'])->name('admin.operations');
Route::post('/operations/components', [Admin\OperationsController::class, 'storeComponent'])->name('admin.operations.components.store');
Route::patch('/operations/components/{component}', [Admin\OperationsController::class, 'updateComponent'])->name('admin.operations.components.update');
Route::delete('/operations/components/{component}', [Admin\OperationsController::class, 'deleteComponent'])->name('admin.operations.components.delete');
Route::post('/operations/incidents', [Admin\OperationsController::class, 'storeIncident'])->name('admin.operations.incidents.store');
Route::post('/operations/incidents/{incident}/updates', [Admin\OperationsController::class, 'updateIncident'])->name('admin.operations.incidents.update');
Route::post('/operations/addons', [Admin\OperationsController::class, 'storeAddon'])->name('admin.operations.addons.store');
Route::post('/operations/invoices/{invoice}/paid', [Admin\OperationsController::class, 'markInvoicePaid'])->name('admin.operations.invoices.paid');
Route::post('/operations/cart-checkouts/{checkout}/paid', [Admin\OperationsController::class, 'markCartCheckoutPaid'])->name('admin.operations.cart-checkouts.paid');
Route::delete('/operations/cart-checkouts/{checkout}', [Admin\OperationsController::class, 'removeCartCheckout'])->name('admin.operations.cart-checkouts.remove');
Route::post('/operations/cart-checkouts/{checkout}/archive-refunded', [Admin\OperationsController::class, 'archiveRefundedCartCheckout'])->name('admin.operations.cart-checkouts.archive-refunded');
Route::get('/operations/server-billing', [Admin\ServerBillingController::class, 'index'])->name('admin.operations.server-billing');
Route::post('/operations/server-billing/{server}', [Admin\ServerBillingController::class, 'store'])->whereNumber('server')->name('admin.operations.server-billing.store');
Route::post('/operations/subscriptions/{subscription}/free', [Admin\ServerBillingController::class, 'free'])->whereNumber('subscription')->name('admin.operations.subscriptions.free');
Route::post('/operations/subscriptions/{subscription}/resume', [Admin\ServerBillingController::class, 'resume'])->whereNumber('subscription')->name('admin.operations.subscriptions.resume');
Route::delete('/operations/subscribers/{subscriber}', [Admin\OperationsController::class, 'deleteSubscriber'])->whereNumber('subscriber')->name('admin.operations.subscribers.delete');
Route::post('/operations/status-settings', [Admin\OperationsController::class, 'statusSettings'])->name('admin.operations.status-settings');
Route::post('/operations/subscriptions/sync', [Admin\OperationsController::class, 'syncSubscriptions'])->name('admin.operations.subscriptions.sync');
Route::post('/operations/affiliates/{affiliate}/payout', [Admin\OperationsController::class, 'payAffiliate'])->name('admin.operations.affiliates.payout');
Route::post('/operations/automation/run', [Admin\OperationsController::class, 'runAutomation'])->name('admin.operations.automation');

// Nodexa CFX EUP Key Management
Route::get('/cfx-eup', [Admin\CfxEupController::class, 'index'])->name('admin.cfx-eup');
Route::post('/cfx-eup/keys', [Admin\CfxEupController::class, 'storeKey'])->name('admin.cfx-eup.keys.store');
Route::post('/cfx-eup/orders', [Admin\CfxEupController::class, 'createOrder'])->name('admin.cfx-eup.orders.store');
Route::post('/cfx-eup/assign', [Admin\CfxEupController::class, 'assignDirect'])->name('admin.cfx-eup.assign');
Route::delete('/cfx-eup/orders/{order}', [Admin\CfxEupController::class, 'cancel'])->name('admin.cfx-eup.orders.cancel');

// Nodexa Website Access (Countdown & Maintenance)
Route::get('/site-access', [Admin\SiteAccessController::class, 'index'])->name('admin.site-access');
Route::patch('/site-access', [Admin\SiteAccessController::class, 'update'])->name('admin.site-access.update');

// Nodexa Error Center
Route::get('/errors', [Admin\ErrorCenterController::class, 'index'])->name('admin.errors');
Route::post('/errors/repair', [Admin\ErrorCenterController::class, 'repair'])->name('admin.errors.repair');

// Nodexa Knowledgebase
Route::get('/knowledgebase', [Admin\KnowledgebaseController::class, 'index'])->name('admin.knowledgebase');
Route::post('/knowledgebase/categories', [Admin\KnowledgebaseController::class, 'storeCategory'])->name('admin.knowledgebase.categories.store');
Route::patch('/knowledgebase/categories/{category}', [Admin\KnowledgebaseController::class, 'updateCategory'])->name('admin.knowledgebase.categories.update');
Route::delete('/knowledgebase/categories/{category}', [Admin\KnowledgebaseController::class, 'destroyCategory'])->name('admin.knowledgebase.categories.delete');
Route::get('/knowledgebase/articles/new', [Admin\KnowledgebaseController::class, 'createArticle'])->name('admin.knowledgebase.articles.create');
Route::post('/knowledgebase/articles', [Admin\KnowledgebaseController::class, 'storeArticle'])->name('admin.knowledgebase.articles.store');
Route::get('/knowledgebase/articles/{article}/edit', [Admin\KnowledgebaseController::class, 'editArticle'])->name('admin.knowledgebase.articles.edit');
Route::patch('/knowledgebase/articles/{article}', [Admin\KnowledgebaseController::class, 'updateArticle'])->name('admin.knowledgebase.articles.update');
Route::delete('/knowledgebase/articles/{article}', [Admin\KnowledgebaseController::class, 'destroyArticle'])->name('admin.knowledgebase.articles.delete');
Route::post('/knowledgebase/upload-image', [Admin\KnowledgebaseController::class, 'uploadImage'])->name('admin.knowledgebase.upload-image');

// Nodexa Support Tickets
Route::get('/tickets', [Admin\SupportTicketController::class, 'index'])->name('admin.tickets');
Route::get('/tickets/settings', [Admin\SupportTicketController::class, 'settings'])->name('admin.tickets.settings');
Route::post('/tickets/settings', [Admin\SupportTicketController::class, 'saveSettings'])->name('admin.tickets.settings.save');
Route::post('/tickets/departments', [Admin\SupportTicketController::class, 'saveDepartment'])->name('admin.tickets.departments.save');
Route::post('/tickets/predefined-replies', [Admin\SupportTicketController::class, 'saveCannedReply'])->name('admin.tickets.canned.save');
Route::delete('/tickets/predefined-replies/{reply}', [Admin\SupportTicketController::class, 'deleteCannedReply'])->name('admin.tickets.canned.delete');
Route::post('/tickets/{ticket}/merge', [Admin\SupportTicketController::class, 'merge'])->name('admin.tickets.merge');
Route::get('/tickets/{ticket}', [Admin\SupportTicketController::class, 'show'])->name('admin.tickets.show');
Route::post('/tickets/{ticket}/reply', [Admin\SupportTicketController::class, 'reply'])->name('admin.tickets.reply');
Route::patch('/tickets/{ticket}', [Admin\SupportTicketController::class, 'update'])->name('admin.tickets.update');
Route::get('/tickets/{ticket}/attachments/{attachment}', [Admin\SupportTicketController::class, 'attachment'])->name('admin.tickets.attachment');

// Nodexa Storefront & Billing
Route::get('/store', [Admin\StoreController::class, 'index'])->name('admin.store');
Route::post('/store/products', [Admin\StoreController::class, 'store'])->name('admin.store.products.store');
Route::get('/store/egg-packages', [Admin\EggHostingPackagesController::class, 'index'])->name('admin.store.egg-packages');
Route::post('/store/egg-packages/generate', [Admin\EggHostingPackagesController::class, 'generate'])->middleware('throttle:10,1')->name('admin.store.egg-packages.generate');
Route::post('/store/egg-packages/minecraft/generate', [Admin\EggHostingPackagesController::class, 'generateMinecraft'])->middleware('throttle:10,1')->name('admin.store.egg-packages.minecraft.generate');
Route::patch('/store/products/{product}/details', [Admin\EggHostingPackagesController::class, 'updateDetails'])->name('admin.store.products.details');
Route::patch('/store/products/{product}', [Admin\StoreController::class, 'update'])->name('admin.store.products.update');
Route::delete('/store/products/{product}', [Admin\StoreController::class, 'destroy'])->name('admin.store.products.destroy');
Route::post('/store/coupons', [Admin\StoreController::class, 'coupon'])->name('admin.store.coupons.store');
Route::post('/store/global-sale', [Admin\StoreController::class, 'globalSale'])->name('admin.store.sale');
Route::post('/store/stripe', [Admin\StoreController::class, 'stripeSettings'])->name('admin.store.stripe.settings');
Route::post('/store/stripe/test', [Admin\StoreController::class, 'stripeTest'])->name('admin.store.stripe.test');
Route::patch('/store/orders/{order}/status', [Admin\StoreController::class, 'orderStatus'])->name('admin.store.orders.status');
Route::delete('/store/orders/{order}', [Admin\StoreController::class, 'removeOrder'])->name('admin.store.orders.remove');

// Nodexa Roles & Permissions
Route::get('/roles', [Admin\RoleController::class, 'index'])->name('admin.roles');
Route::post('/roles', [Admin\RoleController::class, 'store'])->name('admin.roles.store');
Route::patch('/roles/{role}', [Admin\RoleController::class, 'update'])->name('admin.roles.update');
Route::delete('/roles/{role}', [Admin\RoleController::class, 'delete'])->name('admin.roles.delete');
Route::post('/roles/user/{user}', [Admin\RoleController::class, 'assign'])->name('admin.roles.assign');

// Nodexa Addon Manager
Route::get('/addons', [Admin\AddonController::class, 'index'])->name('admin.addons');
Route::get('/addons/{addon}', [Admin\AddonController::class, 'show'])->name('admin.addons.show');
Route::patch('/addons/{addon}', [Admin\AddonController::class, 'update'])->name('admin.addons.update');
Route::post('/addons/{addon}/subdomains', [Admin\AddonController::class, 'subdomains'])->name('admin.addons.subdomains');
Route::post('/addons/{addon}/scripts', [Admin\AddonController::class, 'saveScript'])->name('admin.addons.scripts.save');
Route::delete('/addons/{addon}/scripts/{script}', [Admin\AddonController::class, 'deleteScript'])->whereNumber('script')->name('admin.addons.scripts.delete');
Route::post('/addons/{addon}/scripts/{script}/grants', [Admin\AddonController::class, 'grantScript'])->whereNumber('script')->name('admin.addons.scripts.grant');
Route::delete('/addons/{addon}/scripts/{script}/grants/{user}', [Admin\AddonController::class, 'revokeScript'])->whereNumber('script')->whereNumber('user')->name('admin.addons.scripts.revoke');

// Nodexa Mail Center (shown under Settings -> Mail; old link redirects there)
Route::get('/mail', [Admin\MailCenterController::class, 'index'])->name('admin.mail');
Route::get('/mail/sent', [Admin\MailLogController::class, 'index'])->name('admin.mail.sent');
Route::get('/mail/sent/{email}', [Admin\MailLogController::class, 'show'])->whereNumber('email')->name('admin.mail.sent.show');
Route::get('/mail/sent/{email}/body', [Admin\MailLogController::class, 'body'])->whereNumber('email')->name('admin.mail.sent.body');
Route::post('/mail/sent/{email}/resend', [Admin\MailLogController::class, 'resend'])->whereNumber('email')->middleware('throttle:20,1')->name('admin.mail.sent.resend');
Route::get('/mail/templates', [Admin\MailTemplateController::class, 'index'])->name('admin.mail.templates');
Route::get('/mail/templates/{template}', [Admin\MailTemplateController::class, 'edit'])->where('template', '[a-z_]+')->name('admin.mail.templates.edit');
Route::patch('/mail/templates/{template}', [Admin\MailTemplateController::class, 'update'])->where('template', '[a-z_]+')->name('admin.mail.templates.update');
Route::delete('/mail/templates/{template}', [Admin\MailTemplateController::class, 'reset'])->where('template', '[a-z_]+')->name('admin.mail.templates.reset');
Route::post('/mail/send', [Admin\MailCenterController::class, 'send'])->name('admin.mail.send');
Route::post('/mail/vps-delivery', [Admin\MailCenterController::class, 'saveVpsDelivery'])->name('admin.mail.vps-delivery');
Route::post('/mail/resend-vps/{service}', [Admin\MailCenterController::class, 'resendVps'])->whereNumber('service')->middleware('throttle:10,1')->name('admin.mail.resend-vps');
Route::post('/mail/test', [Admin\MailCenterController::class, 'test'])->name('admin.mail.test');
Route::post('/mail/resend-welcome/{user}', [Admin\MailCenterController::class, 'resendWelcome'])->name('admin.mail.resend-welcome');
Route::post('/mail/resend-server/{server}', [Admin\MailCenterController::class, 'resendServer'])->name('admin.mail.resend-server');

// Nodexa Update Center
Route::get('/updates', [Admin\UpdateController::class, 'index'])->name('admin.updates');
Route::get('/updates/progress', [Admin\UpdateController::class, 'progress'])->name('admin.updates.progress');
Route::post('/updates/install', [Admin\UpdateController::class, 'install'])->name('admin.updates.install');

/*
|--------------------------------------------------------------------------
| Location Controller Routes
|--------------------------------------------------------------------------
|
| Endpoint: /admin/api
|
*/
Route::group(['prefix' => 'api'], function () {
    Route::get('/', [Admin\ApiController::class, 'index'])->name('admin.api.index');
    Route::get('/new', [Admin\ApiController::class, 'create'])->name('admin.api.new');

    Route::post('/new', [Admin\ApiController::class, 'store']);

    Route::delete('/revoke/{identifier}', [Admin\ApiController::class, 'delete'])->name('admin.api.delete');
});

/*
|--------------------------------------------------------------------------
| Location Controller Routes
|--------------------------------------------------------------------------
|
| Endpoint: /admin/locations
|
*/
Route::group(['prefix' => 'locations'], function () {
    Route::get('/', [Admin\LocationController::class, 'index'])->name('admin.locations');
    Route::get('/view/{location:id}', [Admin\LocationController::class, 'view'])->name('admin.locations.view');

    Route::post('/', [Admin\LocationController::class, 'create']);
    Route::patch('/view/{location:id}', [Admin\LocationController::class, 'update']);
});

/*
|--------------------------------------------------------------------------
| Database Controller Routes
|--------------------------------------------------------------------------
|
| Endpoint: /admin/databases
|
*/
Route::group(['prefix' => 'databases'], function () {
    Route::get('/', [Admin\DatabaseController::class, 'index'])->name('admin.databases');
    Route::get('/view/{host:id}', [Admin\DatabaseController::class, 'view'])->name('admin.databases.view');

    Route::post('/', [Admin\DatabaseController::class, 'create']);
    Route::patch('/view/{host:id}', [Admin\DatabaseController::class, 'update']);
    Route::delete('/view/{host:id}', [Admin\DatabaseController::class, 'delete']);
});

/*
|--------------------------------------------------------------------------
| Settings Controller Routes
|--------------------------------------------------------------------------
|
| Endpoint: /admin/settings
|
*/
Route::group(['prefix' => 'settings'], function () {
    Route::get('/', [Admin\Settings\IndexController::class, 'index'])->name('admin.settings');
    Route::post('/favicon', [Admin\Settings\FaviconController::class, 'update'])->name('admin.settings.favicon.update');
    Route::delete('/favicon', [Admin\Settings\FaviconController::class, 'reset'])->name('admin.settings.favicon.reset');
    Route::post('/logo', [Admin\Settings\LogoController::class, 'update'])->name('admin.settings.logo.update');
    Route::delete('/logo', [Admin\Settings\LogoController::class, 'reset'])->name('admin.settings.logo.reset');
    Route::get('/mail', [Admin\Settings\MailController::class, 'index'])->name('admin.settings.mail');
    Route::post('/require-2fa', [Admin\Settings\TwoFactorRequirementController::class, 'store'])->name('admin.settings.require-2fa');
    Route::get('/advanced', [Admin\Settings\AdvancedController::class, 'index'])->name('admin.settings.advanced');
    Route::get('/themes', [Admin\Settings\ThemesController::class, 'index'])->name('admin.settings.themes');
    Route::patch('/themes', [Admin\Settings\ThemesController::class, 'update'])->name('admin.settings.themes.update');
    Route::patch('/themes/frontend', [Admin\Settings\ThemesController::class, 'updateFrontend'])->name('admin.settings.themes.frontend.update');
    Route::get('/navigation', [Admin\Settings\NavigationController::class, 'index'])->name('admin.settings.navigation');
    Route::patch('/navigation', [Admin\Settings\NavigationController::class, 'update'])->name('admin.settings.navigation.update');
    Route::delete('/navigation', [Admin\Settings\NavigationController::class, 'reset'])->name('admin.settings.navigation.reset');

    Route::post('/mail/test', [Admin\Settings\MailController::class, 'test'])->name('admin.settings.mail.test');

    Route::patch('/', [Admin\Settings\IndexController::class, 'update']);
    Route::patch('/mail', [Admin\Settings\MailController::class, 'update']);
    Route::patch('/advanced', [Admin\Settings\AdvancedController::class, 'update']);
});

/*
|--------------------------------------------------------------------------
| User Controller Routes
|--------------------------------------------------------------------------
|
| Endpoint: /admin/users
|
*/
Route::group(['prefix' => 'users'], function () {
    Route::get('/', [Admin\UserController::class, 'index'])->name('admin.users');
    Route::get('/accounts.json', [Admin\UserController::class, 'json'])->name('admin.users.json');
    Route::get('/new', [Admin\UserController::class, 'create'])->name('admin.users.new');
    Route::get('/view/{user:id}', [Admin\UserController::class, 'view'])->name('admin.users.view');
    Route::get('/view/{user:id}/emails', [Admin\UserEmailController::class, 'index'])->name('admin.users.emails');
    Route::get('/view/{user:id}/emails/{email}', [Admin\UserEmailController::class, 'show'])->whereNumber('email')->name('admin.users.emails.show');
    Route::get('/view/{user:id}/emails/{email}/body', [Admin\UserEmailController::class, 'body'])->whereNumber('email')->name('admin.users.emails.body');

    Route::post('/new', [Admin\UserController::class, 'store']);

    Route::patch('/view/{user:id}', [Admin\UserController::class, 'update']);
    Route::delete('/view/{user:id}', [Admin\UserController::class, 'delete'])->name('admin.users.delete');
});

/*
|--------------------------------------------------------------------------
| Server Controller Routes
|--------------------------------------------------------------------------
|
| Endpoint: /admin/servers
|
*/
Route::group(['prefix' => 'servers'], function () {
    Route::get('/', [Admin\Servers\ServerController::class, 'index'])->name('admin.servers');
    Route::get('/new', [Admin\Servers\CreateServerController::class, 'index'])->name('admin.servers.new');
    Route::get('/view/{server:id}', [Admin\Servers\ServerViewController::class, 'index'])->name('admin.servers.view');

    Route::group(['middleware' => [ServerInstalled::class]], function () {
        Route::get('/view/{server:id}/details', [Admin\Servers\ServerViewController::class, 'details'])->name('admin.servers.view.details');
        Route::get('/view/{server:id}/build', [Admin\Servers\ServerViewController::class, 'build'])->name('admin.servers.view.build');
        Route::get('/view/{server:id}/startup', [Admin\Servers\ServerViewController::class, 'startup'])->name('admin.servers.view.startup');
        Route::get('/view/{server:id}/database', [Admin\Servers\ServerViewController::class, 'database'])->name('admin.servers.view.database');
        Route::get('/view/{server:id}/mounts', [Admin\Servers\ServerViewController::class, 'mounts'])->name('admin.servers.view.mounts');
    });

    Route::get('/view/{server:id}/manage', [Admin\Servers\ServerViewController::class, 'manage'])->name('admin.servers.view.manage');
    Route::get('/view/{server:id}/delete', [Admin\Servers\ServerViewController::class, 'delete'])->name('admin.servers.view.delete');

    Route::post('/new', [Admin\Servers\CreateServerController::class, 'store']);
    Route::post('/view/{server:id}/build', [Admin\ServersController::class, 'updateBuild']);
    Route::post('/view/{server:id}/startup', [Admin\ServersController::class, 'saveStartup']);
    Route::post('/view/{server:id}/database', [Admin\ServersController::class, 'newDatabase']);
    Route::post('/view/{server:id}/mounts', [Admin\ServersController::class, 'addMount'])->name('admin.servers.view.mounts.store');
    Route::post('/view/{server:id}/manage/toggle', [Admin\ServersController::class, 'toggleInstall'])->name('admin.servers.view.manage.toggle');
    Route::post('/view/{server:id}/manage/suspension', [Admin\ServersController::class, 'manageSuspension'])->name('admin.servers.view.manage.suspension');
    Route::post('/view/{server:id}/manage/reinstall', [Admin\ServersController::class, 'reinstallServer'])->name('admin.servers.view.manage.reinstall');
    Route::post('/view/{server:id}/manage/transfer', [Admin\Servers\ServerTransferController::class, 'transfer'])->name('admin.servers.view.manage.transfer');
    Route::post('/view/{server:id}/delete', [Admin\ServersController::class, 'delete']);
    Route::get('/delete-status/{token}', [Admin\ServersController::class, 'deleteStatus'])->where('token', '[A-Za-z0-9]{40}')->name('admin.servers.delete-status');

    Route::patch('/view/{server:id}/details', [Admin\ServersController::class, 'setDetails']);
    Route::patch('/view/{server:id}/database', [Admin\ServersController::class, 'resetDatabasePassword']);

    Route::delete('/view/{server:id}/database/{database:id}/delete', [Admin\ServersController::class, 'deleteDatabase'])->name('admin.servers.view.database.delete');
    Route::delete('/view/{server:id}/mounts/{mount:id}', [Admin\ServersController::class, 'deleteMount'])
        ->name('admin.servers.view.mounts.delete');
});

/*
|--------------------------------------------------------------------------
| Node Controller Routes
|--------------------------------------------------------------------------
|
| Endpoint: /admin/nodes
|
*/
Route::group(['prefix' => 'nodes'], function () {
    Route::get('/', [Admin\Nodes\NodeController::class, 'index'])->name('admin.nodes');
    Route::get('/new', [Admin\NodesController::class, 'create'])->name('admin.nodes.new');
    Route::get('/view/{node:id}', [Admin\Nodes\NodeViewController::class, 'index'])->name('admin.nodes.view');
    Route::get('/view/{node:id}/settings', [Admin\Nodes\NodeViewController::class, 'settings'])->name('admin.nodes.view.settings');
    Route::get('/view/{node:id}/configuration', [Admin\Nodes\NodeViewController::class, 'configuration'])->name('admin.nodes.view.configuration');
    Route::get('/view/{node:id}/allocation', [Admin\Nodes\NodeViewController::class, 'allocations'])->name('admin.nodes.view.allocation');
    Route::get('/view/{node:id}/servers', [Admin\Nodes\NodeViewController::class, 'servers'])->name('admin.nodes.view.servers');
    Route::get('/view/{node:id}/system-information', Admin\Nodes\SystemInformationController::class);
    Route::get('/view/{node:id}/engine-update', [Admin\Nodes\EngineUpdateController::class, 'show'])->name('admin.nodes.view.engine-update');
    Route::post('/view/{node:id}/engine-update', [Admin\Nodes\EngineUpdateController::class, 'store']);
    Route::get('/view/{node:id}/health', [Admin\NodesController::class, 'health'])->name('admin.nodes.health');

    Route::post('/new', [Admin\NodesController::class, 'store']);
    Route::post('/view/{node:id}/allocation', [Admin\NodesController::class, 'createAllocation']);
    Route::post('/view/{node:id}/allocation/remove', [Admin\NodesController::class, 'allocationRemoveBlock'])->name('admin.nodes.view.allocation.removeBlock');
    Route::post('/view/{node:id}/allocation/alias', [Admin\NodesController::class, 'allocationSetAlias'])->name('admin.nodes.view.allocation.setAlias');
    Route::post('/view/{node:id}/settings/token', Admin\NodeAutoDeployController::class)->middleware('throttle:5,1')->name('admin.nodes.view.configuration.token');

    Route::patch('/view/{node:id}/settings', [Admin\NodesController::class, 'updateSettings']);

    Route::delete('/view/{node:id}/delete', [Admin\NodesController::class, 'delete'])->name('admin.nodes.view.delete');
    Route::delete('/view/{node:id}/allocation/remove/{allocation:id}', [Admin\NodesController::class, 'allocationRemoveSingle'])->name('admin.nodes.view.allocation.removeSingle');
    Route::delete('/view/{node:id}/allocations', [Admin\NodesController::class, 'allocationRemoveMultiple'])->name('admin.nodes.view.allocation.removeMultiple');
});

/*
|--------------------------------------------------------------------------
| Mount Controller Routes
|--------------------------------------------------------------------------
|
| Endpoint: /admin/mounts
|
*/
Route::group(['prefix' => 'mounts'], function () {
    Route::get('/', [Admin\MountController::class, 'index'])->name('admin.mounts');
    Route::get('/view/{mount:id}', [Admin\MountController::class, 'view'])->name('admin.mounts.view');

    Route::post('/', [Admin\MountController::class, 'create']);
    Route::post('/{mount:id}/eggs', [Admin\MountController::class, 'addEggs'])->name('admin.mounts.eggs');
    Route::post('/{mount:id}/nodes', [Admin\MountController::class, 'addNodes'])->name('admin.mounts.nodes');

    Route::patch('/view/{mount:id}', [Admin\MountController::class, 'update']);

    Route::delete('/{mount:id}/eggs/{egg_id}', [Admin\MountController::class, 'deleteEgg']);
    Route::delete('/{mount:id}/nodes/{node_id}', [Admin\MountController::class, 'deleteNode']);
});

/*
|--------------------------------------------------------------------------
| Nest Controller Routes
|--------------------------------------------------------------------------
|
| Endpoint: /admin/nests
|
*/
Route::group(['prefix' => 'nests'], function () {
    Route::get('/', [Admin\Nests\NestController::class, 'index'])->name('admin.nests');
    Route::get('/new', [Admin\Nests\NestController::class, 'create'])->name('admin.nests.new');
    Route::get('/view/{nest:id}', [Admin\Nests\NestController::class, 'view'])->name('admin.nests.view');
    Route::get('/egg/new', [Admin\Nests\EggController::class, 'create'])->name('admin.nests.egg.new');
    Route::get('/egg/{egg:id}', [Admin\Nests\EggController::class, 'view'])->name('admin.nests.egg.view');
    Route::get('/egg/{egg:id}/export', [Admin\Nests\EggShareController::class, 'export'])->name('admin.nests.egg.export');
    Route::get('/egg/{egg:id}/variables', [Admin\Nests\EggVariableController::class, 'view'])->name('admin.nests.egg.variables');
    Route::get('/egg/{egg:id}/scripts', [Admin\Nests\EggScriptController::class, 'index'])->name('admin.nests.egg.scripts');

    Route::post('/new', [Admin\Nests\NestController::class, 'store']);
    Route::post('/import', [Admin\Nests\EggShareController::class, 'import'])->name('admin.nests.egg.import');
    Route::post('/egg/new', [Admin\Nests\EggController::class, 'store']);
    Route::post('/egg/{egg:id}/variables', [Admin\Nests\EggVariableController::class, 'store']);

    Route::put('/egg/{egg:id}', [Admin\Nests\EggShareController::class, 'update']);

    Route::patch('/view/{nest:id}', [Admin\Nests\NestController::class, 'update']);
    Route::patch('/egg/{egg:id}', [Admin\Nests\EggController::class, 'update']);
    Route::patch('/egg/{egg:id}/scripts', [Admin\Nests\EggScriptController::class, 'update']);
    Route::patch('/egg/{egg:id}/variables/{variable:id}', [Admin\Nests\EggVariableController::class, 'update'])->name('admin.nests.egg.variables.edit');

    Route::delete('/view/{nest:id}', [Admin\Nests\NestController::class, 'destroy']);
    Route::delete('/egg/{egg:id}', [Admin\Nests\EggController::class, 'destroy']);
    Route::delete('/egg/{egg:id}/variables/{variable:id}', [Admin\Nests\EggVariableController::class, 'destroy']);
});

/*
|--------------------------------------------------------------------------
| Client Area: announcements and quotes
|--------------------------------------------------------------------------
*/
Route::get('/announcements', [Admin\AnnouncementController::class, 'index'])->name('admin.announcements');
Route::get('/announcements/new', [Admin\AnnouncementController::class, 'create'])->name('admin.announcements.create');
Route::post('/announcements', [Admin\AnnouncementController::class, 'store'])->name('admin.announcements.store');
Route::get('/announcements/{announcement}', [Admin\AnnouncementController::class, 'edit'])->whereNumber('announcement')->name('admin.announcements.edit');
Route::patch('/announcements/{announcement}', [Admin\AnnouncementController::class, 'update'])->whereNumber('announcement')->name('admin.announcements.update');
Route::delete('/announcements/{announcement}', [Admin\AnnouncementController::class, 'destroy'])->whereNumber('announcement')->name('admin.announcements.delete');

Route::get('/quotes', [Admin\QuoteController::class, 'index'])->name('admin.quotes');
Route::get('/quotes/new', [Admin\QuoteController::class, 'create'])->name('admin.quotes.create');
Route::post('/quotes', [Admin\QuoteController::class, 'store'])->name('admin.quotes.store');
Route::get('/quotes/{quote}', [Admin\QuoteController::class, 'edit'])->whereNumber('quote')->name('admin.quotes.edit');
Route::patch('/quotes/{quote}', [Admin\QuoteController::class, 'update'])->whereNumber('quote')->name('admin.quotes.update');
Route::post('/quotes/{quote}/send', [Admin\QuoteController::class, 'send'])->whereNumber('quote')->name('admin.quotes.send');
Route::delete('/quotes/{quote}', [Admin\QuoteController::class, 'destroy'])->whereNumber('quote')->name('admin.quotes.delete');

Route::get('/invoice-settings', [Admin\InvoiceSettingsController::class, 'index'])->name('admin.invoice-settings');
Route::patch('/invoice-settings', [Admin\InvoiceSettingsController::class, 'update'])->name('admin.invoice-settings.update');
Route::get('/customer-groups', [Admin\CustomerGroupController::class, 'index'])->name('admin.customer-groups');
Route::post('/customer-groups', [Admin\CustomerGroupController::class, 'store'])->name('admin.customer-groups.store');
Route::patch('/customer-groups/{group}', [Admin\CustomerGroupController::class, 'update'])->whereNumber('group')->name('admin.customer-groups.update');
Route::delete('/customer-groups/{group}', [Admin\CustomerGroupController::class, 'destroy'])->whereNumber('group')->name('admin.customer-groups.delete');
Route::post('/customer-groups/user/{user}', [Admin\CustomerGroupController::class, 'assign'])->whereNumber('user')->name('admin.customer-groups.assign');
Route::get('/fraud', [Admin\CustomerGroupController::class, 'fraud'])->name('admin.fraud');
Route::patch('/fraud', [Admin\CustomerGroupController::class, 'saveFraud'])->name('admin.fraud.update');
Route::post('/fraud/{checkout}', [Admin\CustomerGroupController::class, 'review'])->whereNumber('checkout')->name('admin.fraud.review');
Route::get('/currencies', [Admin\CurrencyController::class, 'index'])->name('admin.currencies');
Route::post('/currencies', [Admin\CurrencyController::class, 'store'])->name('admin.currencies.store');
Route::post('/currencies/refresh', [Admin\CurrencyController::class, 'refresh'])->name('admin.currencies.refresh');
Route::patch('/currencies/{code}', [Admin\CurrencyController::class, 'update'])->where('code', '[A-Z]{3}')->name('admin.currencies.update');
Route::delete('/currencies/{code}', [Admin\CurrencyController::class, 'destroy'])->where('code', '[A-Z]{3}')->name('admin.currencies.delete');
Route::get('/domains', [Admin\DomainController::class, 'index'])->name('admin.domains');
Route::patch('/domains/tlds', [Admin\DomainController::class, 'tlds'])->name('admin.domains.tlds');
Route::post('/domains/registrar', [Admin\DomainController::class, 'registrar'])->name('admin.domains.registrar');
Route::post('/domains/{domain}/process', [Admin\DomainController::class, 'process'])->whereNumber('domain')->middleware('throttle:20,1')->name('admin.domains.process');
Route::post('/domains/{domain}/done', [Admin\DomainController::class, 'done'])->whereNumber('domain')->name('admin.domains.done');
Route::post('/domains/{domain}/epp', [Admin\DomainController::class, 'epp'])->whereNumber('domain')->name('admin.domains.epp');
Route::patch('/domains/{domain}', [Admin\DomainController::class, 'update'])->whereNumber('domain')->name('admin.domains.update');
Route::get('/network', [Admin\InternalNetworkController::class, 'index'])->name('admin.network');
Route::post('/network', [Admin\InternalNetworkController::class, 'save'])->name('admin.network.save');
Route::post('/network/{node}/convert', [Admin\InternalNetworkController::class, 'convert'])->whereNumber('node')->name('admin.network.convert');
Route::get('/backups', [Admin\PanelBackupController::class, 'index'])->name('admin.backups');
Route::post('/backups', [Admin\PanelBackupController::class, 'create'])->middleware('throttle:6,1')->name('admin.backups.create');
Route::post('/backups/settings', [Admin\PanelBackupController::class, 'settings'])->name('admin.backups.settings');
Route::get('/backups/{name}', [Admin\PanelBackupController::class, 'download'])->where('name', '[A-Za-z0-9._-]+')->name('admin.backups.download');
Route::delete('/backups/{name}', [Admin\PanelBackupController::class, 'delete'])->where('name', '[A-Za-z0-9._-]+')->name('admin.backups.delete');
Route::get('/docs/{page?}', [Admin\DocsController::class, 'show'])->where('page', '[0-9a-z-]+')->name('admin.docs');
Route::post('/docs/install-customer', [Admin\DocsController::class, 'installCustomer'])->name('admin.docs.install-customer');
Route::get('/accounting', [Admin\AccountingReportController::class, 'index'])->name('admin.accounting');
Route::get('/accounting/export', [Admin\AccountingReportController::class, 'export'])->name('admin.accounting.export');
Route::get('/credit-notes', [Admin\CreditNoteController::class, 'index'])->name('admin.credit-notes');
Route::get('/credit-notes/invoice/{invoice}', [Admin\CreditNoteController::class, 'create'])->whereNumber('invoice')->name('admin.credit-notes.create');
Route::post('/credit-notes/invoice/{invoice}', [Admin\CreditNoteController::class, 'store'])->whereNumber('invoice')->name('admin.credit-notes.store');
Route::post('/credit-notes/{note}/refund', [Admin\CreditNoteController::class, 'refund'])->whereNumber('note')->name('admin.credit-notes.refund');
Route::get('/credit-notes/{note}/pdf', [Admin\CreditNoteController::class, 'pdf'])->whereNumber('note')->name('admin.credit-notes.pdf');
Route::post('/quotes/{quote}/retry', [Admin\QuoteController::class, 'retry'])->whereNumber('quote')->name('admin.quotes.retry');
