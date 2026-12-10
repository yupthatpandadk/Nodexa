package org.nordicnode.app.web

import android.Manifest
import android.content.Intent
import android.os.Build
import android.webkit.CookieManager
import android.webkit.WebChromeClient
import androidx.activity.compose.BackHandler
import androidx.activity.compose.rememberLauncherForActivityResult
import androidx.activity.result.contract.ActivityResultContracts
import androidx.compose.foundation.background
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.WindowInsets
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.safeDrawing
import androidx.compose.foundation.layout.windowInsetsPadding
import androidx.compose.foundation.rememberScrollState
import androidx.compose.foundation.verticalScroll
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.filled.AdminPanelSettings
import androidx.compose.material.icons.filled.Dns
import androidx.compose.material.icons.filled.Home
import androidx.compose.material.icons.filled.Settings
import androidx.compose.material3.AlertDialog
import androidx.compose.material3.HorizontalDivider
import androidx.compose.material3.Icon
import androidx.compose.material3.IconButton
import androidx.compose.material3.LinearProgressIndicator
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.NavigationBarItem
import androidx.compose.material3.NavigationBarItemDefaults
import androidx.compose.material3.OutlinedTextField
import androidx.compose.material3.Scaffold
import androidx.compose.material3.SnackbarHost
import androidx.compose.material3.SnackbarHostState
import androidx.compose.material3.Text
import androidx.compose.material3.TextButton
import androidx.compose.runtime.Composable
import androidx.compose.runtime.LaunchedEffect
import androidx.compose.runtime.getValue
import androidx.compose.runtime.key
import androidx.compose.runtime.mutableIntStateOf
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.rememberCoroutineScope
import androidx.compose.runtime.saveable.rememberSaveable
import androidx.compose.runtime.setValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.graphics.toArgb
import androidx.compose.ui.platform.LocalContext
import androidx.compose.ui.text.style.TextOverflow
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp
import androidx.compose.ui.viewinterop.AndroidView
import androidx.lifecycle.compose.LifecycleResumeEffect
import kotlinx.coroutines.CancellationException
import kotlinx.coroutines.launch
import org.nordicnode.app.data.AppState
import org.nordicnode.app.data.PushConnectionService
import org.nordicnode.app.data.Session
import org.nordicnode.app.data.int
import org.nordicnode.app.ui.NotificationSettings
import org.nordicnode.app.ui.theme.NN

@Composable
fun PanelApp(app: AppState) {
    var address by rememberSaveable { mutableStateOf(app.session.baseUrl) }
    val site = remember(address) { PanelSite.parse(address) ?: checkNotNull(PanelSite.parse(Session.DEFAULT_URL)) }
    key(site.origin) {
        PanelWorkspace(app, site) { address = it.origin.toString() }
    }
}

@Composable
private fun PanelWorkspace(app: AppState, site: PanelSite, changeSite: (PanelSite) -> Unit) {
    val context = LocalContext.current
    val scope = rememberCoroutineScope()
    val website = remember(site) { WebsiteSession(site, app.api.http) }
    val messages = remember { SnackbarHostState() }
    var browser by remember { mutableStateOf<PanelBrowser?>(null) }
    var currentUrl by rememberSaveable { mutableStateOf<String?>(null) }
    var rememberedAccount by rememberSaveable { mutableStateOf<Int?>(null) }
    var returnAfterLogin by rememberSaveable { mutableStateOf<String?>(null) }
    var account by remember { mutableStateOf<WebsiteAccount?>(null) }
    var active by remember { mutableStateOf(PanelArea.CLIENT) }
    var showingAuth by remember { mutableStateOf(true) }
    var canGoBack by remember { mutableStateOf(false) }
    var settings by rememberSaveable { mutableStateOf(false) }
    var editSite by rememberSaveable { mutableStateOf(false) }
    var busy by remember { mutableStateOf(false) }
    var progress by remember { mutableIntStateOf(0) }
    var refresh by remember { mutableIntStateOf(0) }
    var pageError by remember { mutableStateOf<String?>(null) }
    var pendingDownload by remember { mutableStateOf<PanelDownload?>(null) }
    var downloadDestinationOpen by remember { mutableStateOf(false) }
    val permission = rememberLauncherForActivityResult(ActivityResultContracts.RequestPermission()) { }
    val uploads = rememberLauncherForActivityResult(ActivityResultContracts.StartActivityForResult()) {
        browser?.finishFilePicker(WebChromeClient.FileChooserParams.parseResult(it.resultCode, it.data))
    }
    val downloads = rememberLauncherForActivityResult(ActivityResultContracts.CreateDocument("application/octet-stream")) { destination ->
        val file = pendingDownload
        pendingDownload = null
        downloadDestinationOpen = false
        if (destination != null && file != null) {
            scope.launch {
                val saved = runCatching { file.save(context.contentResolver, destination, site, app.api.http) }.isSuccess
                messages.showSnackbar(if (saved) "Filen er gemt." else "Filen kunne ikke gemmes.")
            }
        }
    }

    LifecycleResumeEffect(site.origin) {
        refresh++
        onPauseOrDispose { }
    }

    LaunchedEffect(site.origin) {
        if (PanelSite.parse(app.session.baseUrl)?.origin != site.origin) app.signOutLocally()
        app.session.baseUrl = site.origin.toString()
        app.syncWebsite()
    }

    LaunchedEffect(refresh) {
        val verified = try {
            website.account()
        } catch (e: CancellationException) {
            throw e
        } catch (_: Exception) {
            account = null
            return@LaunchedEffect
        }
        account = verified
        if (verified == null) {
            if (rememberedAccount != null && app.signedIn) app.signOut()
            rememberedAccount = null
            return@LaunchedEffect
        }
        rememberedAccount = verified.id
        returnAfterLogin?.let { path ->
            returnAfterLogin = null
            if (site.area(site.url(path)) != PanelArea.ADMIN || verified.admin) browser?.open(path)
        }
        try {
            if (app.signedIn) {
                if (app.profile?.id != verified.id) {
                    app.signOut()
                } else {
                    val token = app.session.token
                    val profile = token?.let { website.notificationProfile(it) }
                    if (profile?.int("id") == verified.id) {
                        app.updateProfile(profile)
                        PushConnectionService.sync(context)
                    } else {
                        app.signOutLocally()
                    }
                }
            }
        } catch (e: CancellationException) {
            throw e
        } catch (_: Exception) {
            // A temporary notification API failure does not invalidate the web session.
        }
    }

    LaunchedEffect(app.pendingRoute, browser) {
        val web = browser ?: return@LaunchedEffect
        val route = app.pendingRoute ?: return@LaunchedEffect
        app.pendingRoute = null
        site.notificationPath(route)?.let { path ->
            when {
                account == null -> returnAfterLogin = path
                site.area(site.url(path)) != PanelArea.ADMIN || account?.admin == true -> web.open(path)
            }
        }
    }

    fun runSetting(action: suspend () -> Unit) {
        if (busy) return
        busy = true
        scope.launch {
            try {
                action()
            } catch (e: CancellationException) {
                throw e
            } catch (e: Exception) {
                messages.showSnackbar(e.message ?: "Handlingen kunne ikke gennemføres.")
            } finally {
                busy = false
            }
        }
    }

    BackHandler(enabled = canGoBack || pageError != null) {
        if (pageError != null) pageError = null else browser?.goBack()
    }

    Scaffold(
        modifier = Modifier.windowInsetsPadding(WindowInsets.safeDrawing),
        containerColor = NN.Bg,
        contentWindowInsets = WindowInsets(left = 0, top = 0, right = 0, bottom = 0),
        snackbarHost = { SnackbarHost(messages) },
        bottomBar = {
            Column(Modifier.fillMaxWidth().background(NN.Surface)) {
                HorizontalDivider(color = NN.Line)
                Row(verticalAlignment = Alignment.CenterVertically, modifier = Modifier.padding(horizontal = 8.dp)) {
                    if (showingAuth) {
                        Text(site.host, Modifier.weight(1f).padding(start = 8.dp), color = NN.Muted, maxLines = 1, overflow = TextOverflow.Ellipsis)
                    } else {
                        PanelArea.entries.forEach { area ->
                            if (area != PanelArea.ADMIN || account?.admin == true) {
                                NavigationBarItem(
                                    selected = active == area,
                                    onClick = {
                                        pageError = null
                                        browser?.open(area.path)
                                    },
                                    icon = { Icon(area.icon, contentDescription = null) },
                                    label = { Text(area.label, fontSize = 11.sp, maxLines = 1, softWrap = false) },
                                    colors = NavigationBarItemDefaults.colors(
                                        indicatorColor = NN.Accent.copy(alpha = 0.18f),
                                        selectedIconColor = NN.Accent,
                                        selectedTextColor = NN.Accent,
                                    ),
                                )
                            }
                        }
                    }
                    IconButton(onClick = { settings = true }) {
                        Icon(Icons.Default.Settings, contentDescription = "Appindstillinger", tint = NN.Muted)
                    }
                }
            }
        },
    ) { padding ->
        Box(Modifier.fillMaxSize().padding(padding)) {
            AndroidView(
                modifier = Modifier.fillMaxSize(),
                factory = { viewContext ->
                    PanelBrowser(
                        viewContext, site,
                        openExternal = { uri ->
                            runCatching { context.startActivity(Intent(Intent.ACTION_VIEW, uri)) }
                                .onFailure { scope.launch { messages.showSnackbar("Linket kunne ikke åbnes.") } }
                        },
                        pickFiles = { intent -> uploads.launch(intent); true },
                        download = { file ->
                            if (!downloadDestinationOpen) {
                                pendingDownload = file
                                downloadDestinationOpen = true
                                runCatching { downloads.launch(file.filename) }.onFailure {
                                    pendingDownload = null
                                    downloadDestinationOpen = false
                                    scope.launch { messages.showSnackbar("Filvælgeren kunne ikke åbnes.") }
                                }
                            }
                        },
                        onLocation = {
                            if (currentUrl != it.toString()) pageError = null
                            currentUrl = it.toString()
                            site.area(it)?.let { area -> active = area }
                            showingAuth = site.isAuth(it)
                            canGoBack = browser?.canGoBack() == true
                        },
                        onFinished = { refresh++ },
                        onLoading = { progress = it },
                        onError = { pageError = it },
                    ).also { web ->
                        browser = web
                        web.open(currentUrl ?: PanelArea.CLIENT.path)
                    }
                },
                onRelease = {
                    if (browser === it) browser = null
                    it.release()
                },
                update = { it.setBackgroundColor(NN.Bg.toArgb()) },
            )
            if (progress in 1..99 && pageError == null) {
                LinearProgressIndicator(progress = { progress / 100f }, modifier = Modifier.fillMaxWidth())
            }
            pageError?.let { error ->
                Column(Modifier.fillMaxWidth().background(NN.Surface).padding(16.dp)) {
                    Text(error, style = MaterialTheme.typography.bodyMedium)
                    TextButton(onClick = {
                        pageError = null
                        browser?.open(currentUrl ?: PanelArea.CLIENT.path)
                    }) { Text("Prøv igen") }
                }
            }
        }
    }
    if (settings) {
        AlertDialog(
            onDismissRequest = { if (!busy) settings = false },
            title = { Text("Appindstillinger") },
            text = {
                Column(Modifier.verticalScroll(rememberScrollState())) {
                    Text(site.host, color = NN.Muted)
                    TextButton(onClick = { editSite = true; settings = false }, enabled = !busy) { Text("Skift Nodexa-adresse") }
                    val verified = account
                    if (verified != null) {
                        HorizontalDivider(color = NN.Line, modifier = Modifier.padding(vertical = 8.dp))
                        if (app.profile?.id == verified.id && app.signedIn) {
                            NotificationSettings(app)
                            TextButton(
                                enabled = !busy,
                                onClick = { runSetting { app.signOut() } },
                            ) { Text("Frakobl telefonnotifikationer") }
                        } else {
                            Text("Få besked om blandt andet supportsvar og ændringer på din konto.")
                            TextButton(
                                enabled = !busy,
                                onClick = {
                                    runSetting {
                                        val device = "${Build.MANUFACTURER} ${Build.MODEL}".trim()
                                        val (token, profile) = website.createNotificationKey(device, verified)
                                        app.signIn(token, profile)
                                        if (Build.VERSION.SDK_INT >= 33) permission.launch(Manifest.permission.POST_NOTIFICATIONS)
                                        PushConnectionService.sync(context)
                                    }
                                },
                            ) { Text("Aktivér telefonnotifikationer") }
                        }
                        TextButton(enabled = !busy, onClick = {
                            runSetting {
                                website.signOut()
                                if (app.signedIn) app.signOut()
                                CookieManager.getInstance().removeAllCookies {
                                    CookieManager.getInstance().flush()
                                    rememberedAccount = null
                                    account = null
                                    returnAfterLogin = null
                                    browser?.open("/auth/login")
                                }
                                settings = false
                            }
                        }) { Text("Log ud") }
                    } else if (!showingAuth) {
                        TextButton(onClick = {
                            settings = false
                            browser?.open("/auth/login")
                        }) { Text("Log ind") }
                    }
                    if (busy) LinearProgressIndicator(Modifier.fillMaxWidth())
                }
            },
            confirmButton = { TextButton(enabled = !busy, onClick = { settings = false }) { Text("Luk") } },
        )
    }

    if (editSite) {
        SiteDialog(site, busy, onDismiss = { if (!busy) editSite = false }) { target ->
            if (target.origin == site.origin) {
                editSite = false
            } else {
                runSetting {
                    if (app.signedIn) app.signOut()
                    app.session.baseUrl = target.origin.toString()
                    editSite = false
                    changeSite(target)
                }
            }
        }
    }
}

@Composable
private fun SiteDialog(site: PanelSite, busy: Boolean, onDismiss: () -> Unit, onSave: (PanelSite) -> Unit) {
    var entry by rememberSaveable { mutableStateOf(site.origin.toString().trimEnd('/')) }
    val target = PanelSite.parse(entry)
    AlertDialog(
        onDismissRequest = onDismiss,
        title = { Text("Nodexa-adresse") },
        text = {
            OutlinedTextField(
                value = entry,
                onValueChange = { entry = it },
                label = { Text("HTTPS-adresse") },
                singleLine = true,
                isError = target == null,
                modifier = Modifier.fillMaxWidth(),
            )
        },
        confirmButton = {
            TextButton(onClick = { target?.let(onSave) }, enabled = target != null && !busy) { Text("Åbn") }
        },
        dismissButton = { TextButton(onClick = onDismiss, enabled = !busy) { Text("Annuller") } },
    )
}

private val PanelArea.icon
    get() = when (this) {
        PanelArea.CLIENT -> Icons.Default.Home
        PanelArea.CONTROL -> Icons.Default.Dns
        PanelArea.ADMIN -> Icons.Default.AdminPanelSettings
    }
