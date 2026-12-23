<?php

use Pterodactyl\Enum\ResourceLimit;
use Illuminate\Support\Facades\Route;
use Pterodactyl\Http\Controllers\Api\Client;
use Pterodactyl\Http\Middleware\Activity\ServerSubject;
use Pterodactyl\Http\Middleware\Activity\AccountSubject;
use Pterodactyl\Http\Middleware\RequireTwoFactorAuthentication;
use Pterodactyl\Http\Middleware\Api\Client\Server\ResourceBelongsToServer;
use Pterodactyl\Http\Middleware\Api\Client\Server\AuthenticateServerAccess;

/*
|--------------------------------------------------------------------------
| Client Control API
|--------------------------------------------------------------------------
|
| Endpoint: /api/client
|
*/
Route::get('/', [Client\ClientController::class, 'index'])->name('api:client.index');
Route::get('/permissions', [Client\ClientController::class, 'permissions']);

Route::prefix('/account')->middleware(AccountSubject::class)->group(function () {
    Route::prefix('/')->withoutMiddleware(RequireTwoFactorAuthentication::class)->group(function () {
        Route::get('/', [Client\AccountController::class, 'index'])->name('api:client.account');
        Route::get('/two-factor', [Client\TwoFactorController::class, 'index']);
        Route::post('/two-factor', [Client\TwoFactorController::class, 'store']);
        Route::post('/two-factor/disable', [Client\TwoFactorController::class, 'delete']);
    });

    Route::put('/email', [Client\AccountController::class, 'updateEmail'])
        ->middleware('throttle')
        ->name('api:client.account.update-email');
    Route::put('/password', [Client\AccountController::class, 'updatePassword'])->name('api:client.account.update-password');

    Route::get('/activity', Client\ActivityLogController::class)->name('api:client.account.activity');

    Route::get('/api-keys', [Client\ApiKeyController::class, 'index']);
    Route::post('/api-keys', [Client\ApiKeyController::class, 'store']);
    Route::delete('/api-keys/{identifier}', [Client\ApiKeyController::class, 'delete']);

    Route::prefix('/ssh-keys')->group(function () {
        Route::get('/', [Client\SSHKeyController::class, 'index']);
        Route::post('/', [Client\SSHKeyController::class, 'store']);
        Route::post('/remove', [Client\SSHKeyController::class, 'delete']);
    });
});

/*
|--------------------------------------------------------------------------
| Client Control API
|--------------------------------------------------------------------------
|
| Endpoint: /api/client/servers/{server}
|
*/
Route::group([
    'prefix' => '/servers/{server}',
    'middleware' => [
        ServerSubject::class,
        AuthenticateServerAccess::class,
        ResourceBelongsToServer::class,
    ],
], function () {
    Route::get('/', [Client\Servers\ServerController::class, 'index'])->name('api:client:server.view');
    Route::middleware([ResourceLimit::Websocket->middleware()])
        ->get('/websocket', Client\Servers\WebsocketController::class)
        ->name('api:client:server.ws');
    Route::get('/resources', Client\Servers\ResourceUtilizationController::class)->name('api:client:server.resources');
    Route::get('/activity', Client\Servers\ActivityLogController::class)->name('api:client:server.activity');

    Route::post('/command', [Client\Servers\CommandController::class, 'index']);
    Route::post('/power', [Client\Servers\PowerController::class, 'index']);

    Route::group(['prefix' => '/databases'], function () {
        Route::get('/', [Client\Servers\DatabaseController::class, 'index']);
        Route::middleware([ResourceLimit::Database->middleware()])
            ->post('/', [Client\Servers\DatabaseController::class, 'store']);
        Route::post('/{database}/rotate-password', [Client\Servers\DatabaseController::class, 'rotatePassword']);
        Route::delete('/{database}', [Client\Servers\DatabaseController::class, 'delete']);

        Route::prefix('/{database}/browser')->group(function () {
            Route::get('/tables', [Client\Servers\DatabaseBrowserController::class, 'tables']);
            Route::get('/tables/{table}', [Client\Servers\DatabaseBrowserController::class, 'table']);
            Route::post('/tables/{table}/rows', [Client\Servers\DatabaseBrowserController::class, 'storeRow']);
            Route::put('/tables/{table}/rows', [Client\Servers\DatabaseBrowserController::class, 'updateRow']);
            Route::delete('/tables/{table}/rows', [Client\Servers\DatabaseBrowserController::class, 'deleteRow']);
            Route::post('/sql', [Client\Servers\DatabaseBrowserController::class, 'executeSql']);
            Route::post('/import', [Client\Servers\DatabaseBrowserController::class, 'importSql']);
        });
    });

    Route::group(['prefix' => '/files'], function () {
        Route::get('/list', [Client\Servers\FileController::class, 'directory']);
        Route::get('/contents', [Client\Servers\FileController::class, 'contents']);
        Route::get('/download', [Client\Servers\FileController::class, 'download']);
        Route::put('/rename', [Client\Servers\FileController::class, 'rename']);
        Route::post('/copy', [Client\Servers\FileController::class, 'copy']);
        Route::post('/write', [Client\Servers\FileController::class, 'write']);
        Route::post('/compress', [Client\Servers\FileController::class, 'compress']);
        Route::post('/decompress', [Client\Servers\FileController::class, 'decompress']);
        Route::post('/delete', [Client\Servers\FileController::class, 'delete']);
        Route::post('/create-folder', [Client\Servers\FileController::class, 'create']);
        Route::post('/chmod', [Client\Servers\FileController::class, 'chmod']);
        Route::middleware([ResourceLimit::FilePull->middleware()])
            ->post('/pull', [Client\Servers\FileController::class, 'pull']);
        Route::middleware([ResourceLimit::AddonInstall->middleware()])
            ->post('/install-addon', [Client\Servers\FileController::class, 'installAddon']);
        Route::get('/upload', Client\Servers\FileUploadController::class);
    });

    Route::group(['prefix' => '/schedules'], function () {
        Route::get('/', [Client\Servers\ScheduleController::class, 'index']);
        Route::middleware([ResourceLimit::Schedule->middleware()])
            ->post('/', [Client\Servers\ScheduleController::class, 'store']);
        Route::get('/{schedule}', [Client\Servers\ScheduleController::class, 'view']);
        Route::post('/{schedule}', [Client\Servers\ScheduleController::class, 'update']);
        Route::post('/{schedule}/execute', [Client\Servers\ScheduleController::class, 'execute']);
        Route::delete('/{schedule}', [Client\Servers\ScheduleController::class, 'delete']);

        Route::post('/{schedule}/tasks', [Client\Servers\ScheduleTaskController::class, 'store']);
        Route::post('/{schedule}/tasks/{task}', [Client\Servers\ScheduleTaskController::class, 'update']);
        Route::delete('/{schedule}/tasks/{task}', [Client\Servers\ScheduleTaskController::class, 'delete']);
    });

    Route::group(['prefix' => '/network'], function () {
        Route::get('/allocations', [Client\Servers\NetworkAllocationController::class, 'index']);
        Route::middleware([ResourceLimit::Allocation->middleware()])
            ->post('/allocations', [Client\Servers\NetworkAllocationController::class, 'store']);
        Route::post('/allocations/{allocation}', [Client\Servers\NetworkAllocationController::class, 'update']);
        Route::post('/allocations/{allocation}/primary', [Client\Servers\NetworkAllocationController::class, 'setPrimary']);
        Route::delete('/allocations/{allocation}', [Client\Servers\NetworkAllocationController::class, 'delete']);
    });

    Route::group(['prefix' => '/users'], function () {
        Route::get('/', [Client\Servers\SubuserController::class, 'index']);
        Route::middleware([ResourceLimit::Subuser->middleware()])
            ->post('/', [Client\Servers\SubuserController::class, 'store']);
        Route::get('/{user}', [Client\Servers\SubuserController::class, 'view']);
        Route::post('/{user}', [Client\Servers\SubuserController::class, 'update']);
        Route::delete('/{user}', [Client\Servers\SubuserController::class, 'delete']);
    });

    Route::group(['prefix' => '/backups'], function () {
        Route::get('/', [Client\Servers\BackupController::class, 'index']);
        Route::post('/', [Client\Servers\BackupController::class, 'store']);
        Route::get('/{backup}', [Client\Servers\BackupController::class, 'view']);
        Route::get('/{backup}/download', [Client\Servers\BackupController::class, 'download']);
        Route::post('/{backup}/lock', [Client\Servers\BackupController::class, 'toggleLock']);
        Route::middleware([ResourceLimit::Backup->middleware()])
            ->post('/{backup}/restore', [Client\Servers\BackupController::class, 'restore']);
        Route::delete('/{backup}', [Client\Servers\BackupController::class, 'delete']);
    });

    Route::group(['prefix' => '/startup'], function () {
        Route::get('/', [Client\Servers\StartupController::class, 'index']);
        Route::put('/variable', [Client\Servers\StartupController::class, 'update']);
    });

    // Addon Manager addons (Subdomæner, Versioner, Genstarter, FiveM, Rust, Geyser).
    Route::group(['prefix' => '/nodexa', 'middleware' => 'throttle:60,1'], function () {
        Route::get('/subdomains', [Client\Servers\NodexaAddonController::class, 'subdomains']);
        Route::post('/subdomains', [Client\Servers\NodexaAddonController::class, 'createSubdomain'])->middleware('throttle:10,1');
        Route::post('/subdomains/custom', [Client\Servers\NodexaAddonController::class, 'addCustomDomain'])->middleware('throttle:10,1');
        Route::post('/subdomains/{subdomain}/verify', [Client\Servers\NodexaAddonController::class, 'verifyCustomDomain'])->whereNumber('subdomain')->middleware('throttle:20,1');
        Route::delete('/subdomains/{subdomain}', [Client\Servers\NodexaAddonController::class, 'deleteSubdomain'])->whereNumber('subdomain');
        Route::get('/versions', [Client\Servers\NodexaAddonController::class, 'versions']);
        Route::post('/versions', [Client\Servers\NodexaAddonController::class, 'installVersion'])->middleware('throttle:6,1');
        Route::get('/restart', [Client\Servers\NodexaAddonController::class, 'restart']);
        Route::put('/restart', [Client\Servers\NodexaAddonController::class, 'saveRestart']);
        Route::delete('/restart', [Client\Servers\NodexaAddonController::class, 'deleteRestart']);
        Route::get('/fivem/resources', [Client\Servers\NodexaAddonController::class, 'fivemResources']);
        Route::get('/fivem/release', [Client\Servers\NodexaAddonController::class, 'fivemRelease']);
        Route::post('/fivem/resources', [Client\Servers\NodexaAddonController::class, 'fivemInstall'])->middleware('throttle:10,1');
        Route::post('/fivem/resources/toggle', [Client\Servers\NodexaAddonController::class, 'fivemToggle']);
        Route::post('/fivem/resources/remove', [Client\Servers\NodexaAddonController::class, 'fivemRemove']);
        Route::get('/fivem/config', [Client\Servers\NodexaAddonController::class, 'fivemConfig']);
        Route::put('/fivem/config', [Client\Servers\NodexaAddonController::class, 'saveFivemConfig']);
        Route::get('/rust/plugins', [Client\Servers\NodexaAddonController::class, 'rustPlugins']);
        Route::post('/rust/plugins', [Client\Servers\NodexaAddonController::class, 'installRustPlugin'])->middleware('throttle:20,1');
        Route::post('/rust/plugins/remove', [Client\Servers\NodexaAddonController::class, 'removeRustPlugin']);
        Route::get('/geyser', [Client\Servers\NodexaAddonController::class, 'geyser']);
        Route::post('/geyser', [Client\Servers\NodexaAddonController::class, 'installGeyser'])->middleware('throttle:6,1');
        Route::post('/geyser/configure', [Client\Servers\NodexaAddonController::class, 'configureGeyser']);
        Route::get('/modpacks', [Client\Servers\NodexaAddonController::class, 'modpack']);
        Route::get('/modpacks/search', [Client\Servers\NodexaAddonController::class, 'searchModpacks']);
        Route::get('/modpacks/{project}/versions', [Client\Servers\NodexaAddonController::class, 'modpackVersions'])->where('project', '[A-Za-z0-9_-]+');
        Route::post('/modpacks', [Client\Servers\NodexaAddonController::class, 'installModpack'])->middleware('throttle:4,1');
        Route::get('/scripts', [Client\Servers\NodexaAddonController::class, 'scripts']);
        Route::post('/scripts/install', [Client\Servers\NodexaAddonController::class, 'installScript'])->middleware('throttle:10,1');
        Route::post('/scripts/remove', [Client\Servers\NodexaAddonController::class, 'removeScript']);
        Route::get('/alerts', [Client\Servers\NodexaAddonController::class, 'alerts']);
        Route::put('/alerts', [Client\Servers\NodexaAddonController::class, 'saveAlerts'])->middleware('throttle:10,1');
        Route::post('/alerts/test', [Client\Servers\NodexaAddonController::class, 'testAlerts'])->middleware('throttle:5,1');
        Route::delete('/alerts', [Client\Servers\NodexaAddonController::class, 'deleteAlerts']);
        Route::get('/fivem/database', [Client\Servers\NodexaAddonController::class, 'fivemDatabase']);
        Route::post('/fivem/database', [Client\Servers\NodexaAddonController::class, 'setupFivemDatabase'])->middleware('throttle:5,1');
        Route::get('/fivem/artifacts', [Client\Servers\NodexaAddonController::class, 'artifacts']);
        Route::post('/fivem/artifacts', [Client\Servers\NodexaAddonController::class, 'installArtifact'])->middleware('throttle:4,1');
        Route::get('/properties', [Client\Servers\NodexaAddonController::class, 'properties']);
        Route::put('/properties', [Client\Servers\NodexaAddonController::class, 'saveProperties']);
        Route::put('/properties/icon', [Client\Servers\NodexaAddonController::class, 'saveServerIcon'])->middleware('throttle:10,1');
        Route::get('/wipes', [Client\Servers\NodexaAddonController::class, 'wipes']);
        Route::put('/wipes', [Client\Servers\NodexaAddonController::class, 'saveWipes']);
        Route::post('/wipes/now', [Client\Servers\NodexaAddonController::class, 'wipeNow'])->middleware('throttle:3,1');
        Route::delete('/wipes', [Client\Servers\NodexaAddonController::class, 'deleteWipes']);
        Route::get('/map-voice', [Client\Servers\NodexaAddonController::class, 'mapVoice']);
        Route::post('/map-voice', [Client\Servers\NodexaAddonController::class, 'installMapVoice'])->middleware('throttle:4,1');
        Route::post('/map-voice/configure', [Client\Servers\NodexaAddonController::class, 'configureMapVoice']);
        Route::get('/log-share', [Client\Servers\NodexaAddonController::class, 'logFiles']);
        Route::post('/log-share', [Client\Servers\NodexaAddonController::class, 'shareLog'])->middleware('throttle:6,1');
        Route::get('/auto-backups', [Client\Servers\NodexaAddonController::class, 'autoBackups']);
        Route::put('/auto-backups', [Client\Servers\NodexaAddonController::class, 'saveAutoBackups']);
        Route::delete('/auto-backups', [Client\Servers\NodexaAddonController::class, 'deleteAutoBackups']);
    });

    Route::group(['prefix' => '/settings'], function () {
        Route::get('/minecraft-eggs', [Client\Servers\MinecraftEggController::class, 'index']);
        Route::post('/minecraft-egg', [Client\Servers\MinecraftEggController::class, 'update'])
            ->middleware('throttle:3,60');
        Route::post('/rename', [Client\Servers\SettingsController::class, 'rename']);
        Route::post('/reinstall', [Client\Servers\SettingsController::class, 'reinstall']);
        Route::put('/docker-image', [Client\Servers\SettingsController::class, 'dockerImage']);
    });
});
