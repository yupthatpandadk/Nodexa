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
import androidx.compose.foundation.border
import androidx.compose.foundation.clickable
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.PaddingValues
import androidx.compose.foundation.layout.Spacer
import androidx.compose.foundation.layout.WindowInsetsSides
import androidx.compose.foundation.layout.height
import androidx.compose.foundation.layout.heightIn
import androidx.compose.foundation.layout.only
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.layout.width
import androidx.compose.foundation.lazy.LazyRow
import androidx.compose.foundation.lazy.items
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.material.icons.automirrored.filled.ArrowBack
import androidx.compose.material.icons.automirrored.filled.Login
import androidx.compose.material.icons.automirrored.filled.Logout
import androidx.compose.material.icons.filled.AccountBalanceWallet
import androidx.compose.material.icons.filled.Cloud
import androidx.compose.material.icons.filled.Code
import androidx.compose.material.icons.filled.Key
import androidx.compose.material.icons.filled.Language
import androidx.compose.material.icons.filled.Layers
import androidx.compose.material.icons.filled.ManageAccounts
import androidx.compose.material.icons.filled.Menu
import androidx.compose.material.icons.filled.Person
import androidx.compose.material.icons.filled.ReceiptLong
import androidx.compose.material.icons.filled.Refresh
import androidx.compose.material.icons.filled.SupportAgent
import androidx.compose.material.icons.filled.Terminal
import androidx.compose.material.icons.filled.VpnKey
import androidx.compose.material3.ExperimentalMaterial3Api
import androidx.compose.material3.ModalBottomSheet
import androidx.compose.material3.NavigationBar
import androidx.compose.material3.rememberModalBottomSheetState
import androidx.compose.ui.draw.clip
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.graphics.vector.ImageVector
import androidx.compose.ui.text.font.FontWeight
import okhttp3.HttpUrl.Companion.toHttpUrlOrNull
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

@OptIn(ExperimentalMaterial3Api::class)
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
    var more by rememberSaveable { mutableStateOf(false) }
    var shell by remember { mutableStateOf(PanelShellState()) }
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

    val currentPath = currentUrl?.toHttpUrlOrNull()?.encodedPath ?: PanelArea.CLIENT.path
    val tab = PhoneTab.forPath(currentPath)
    val onServerPage = currentPath.startsWith("/server/")
    val sections = if (onServerPage) shell.sections else emptyList()
    val title = shell.title.ifBlank { tab.label }

    fun go(path: String) {
        pageError = null
        more = false
        browser?.navigate(path)
    }

    Scaffold(
        modifier = Modifier.windowInsetsPadding(WindowInsets.safeDrawing),
        containerColor = NN.Bg,
        contentWindowInsets = WindowInsets(left = 0, top = 0, right = 0, bottom = 0),
        snackbarHost = { SnackbarHost(messages) },
        topBar = {
            if (!showingAuth) {
                Column(Modifier.fillMaxWidth().background(NN.Surface)) {
                    Row(
                        verticalAlignment = Alignment.CenterVertically,
                        modifier = Modifier.fillMaxWidth().height(56.dp).padding(horizontal = 4.dp),
                    ) {
                        if (canGoBack) {
                            IconButton(onClick = { if (pageError != null) pageError = null else browser?.goBack() }) {
                                Icon(Icons.AutoMirrored.Filled.ArrowBack, contentDescription = "Tilbage", tint = NN.Text)
                            }
                        } else {
                            Spacer(Modifier.width(12.dp))
                        }
                        Column(Modifier.weight(1f).padding(horizontal = 4.dp)) {
                            Text(
                                title,
                                color = NN.Text,
                                fontSize = 18.sp,
                                fontWeight = FontWeight.SemiBold,
                                maxLines = 1,
                                overflow = TextOverflow.Ellipsis,
                            )
                            if (onServerPage && shell.subtitle.isNotBlank()) {
                                Text(shell.subtitle, color = NN.Muted, fontSize = 12.sp, maxLines = 1, overflow = TextOverflow.Ellipsis)
                            }
                        }
                        IconButton(onClick = {
                            pageError = null
                            browser?.reload()
                        }) {
                            Icon(Icons.Default.Refresh, contentDescription = "Opdater", tint = NN.Muted)
                        }
                    }
                    if (sections.isNotEmpty()) {
                        LazyRow(
                            contentPadding = PaddingValues(horizontal = 12.dp),
                            horizontalArrangement = Arrangement.spacedBy(8.dp),
                            modifier = Modifier.fillMaxWidth().padding(bottom = 10.dp),
                        ) {
                            items(sections, key = { it.href }) { section ->
                                SectionChip(section.label, section.active) { go(section.href) }
                            }
                        }
                    }
                    if (progress in 1..99 && pageError == null) {
                        LinearProgressIndicator(
                            progress = { progress / 100f },
                            modifier = Modifier.fillMaxWidth().height(2.dp),
                            color = NN.Accent,
                            trackColor = NN.Surface,
                        )
                    } else {
                        HorizontalDivider(color = NN.Line)
                    }
                }
            }
        },
        bottomBar = {
            if (showingAuth) {
                Column(Modifier.fillMaxWidth().background(NN.Surface)) {
                    HorizontalDivider(color = NN.Line)
                    Row(verticalAlignment = Alignment.CenterVertically, modifier = Modifier.padding(horizontal = 8.dp)) {
                        Text(site.host, Modifier.weight(1f).padding(start = 8.dp), color = NN.Muted, maxLines = 1, overflow = TextOverflow.Ellipsis)
                        IconButton(onClick = { more = true }) {
                            Icon(Icons.Default.Settings, contentDescription = "Appindstillinger", tint = NN.Muted)
                        }
                    }
                }
            } else {
                Column(Modifier.fillMaxWidth().background(NN.Surface)) {
                    HorizontalDivider(color = NN.Line)
                    NavigationBar(containerColor = NN.Surface, tonalElevation = 0.dp, windowInsets = WindowInsets(0, 0, 0, 0)) {
                        PhoneTab.entries.forEach { item ->
                            NavigationBarItem(
                                selected = if (item == PhoneTab.MORE) more || tab == PhoneTab.MORE else tab == item && !more,
                                onClick = { if (item == PhoneTab.MORE) more = true else go(item.path) },
                                icon = { Icon(item.icon, contentDescription = null) },
                                label = { Text(item.label, fontSize = 11.sp, maxLines = 1, softWrap = false) },
                                colors = NavigationBarItemDefaults.colors(
                                    indicatorColor = NN.Accent.copy(alpha = 0.18f),
                                    selectedIconColor = NN.Accent,
                                    selectedTextColor = NN.Accent,
                                    unselectedIconColor = NN.Muted,
                                    unselectedTextColor = NN.Muted,
                                ),
                            )
                        }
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
                            if (currentUrl?.toHttpUrlOrNull()?.encodedPath != it.encodedPath) shell = PanelShellState()
                            currentUrl = it.toString()
                            site.area(it)?.let { area -> active = area }
                            showingAuth = site.isAuth(it)
                            canGoBack = browser?.canGoBack() == true
                        },
                        onFinished = { refresh++ },
                        onLoading = { progress = it },
                        onError = { pageError = it },
                        onShell = { shell = it },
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
            if (showingAuth && progress in 1..99 && pageError == null) {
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

    if (more) {
        ModalBottomSheet(
            onDismissRequest = { if (!busy) more = false },
            sheetState = rememberModalBottomSheetState(skipPartiallyExpanded = true),
            containerColor = NN.Surface,
            contentWindowInsets = { WindowInsets.safeDrawing.only(WindowInsetsSides.Bottom) },
        ) {
            Column(Modifier.fillMaxWidth().verticalScroll(rememberScrollState()).padding(bottom = 16.dp)) {
                val verified = account
                if (verified != null && !showingAuth) {
                    SheetHeading("Kundeområde")
                    SheetLink(Icons.Default.ReceiptLong, "Fakturaer og ordrer") { go("/client/billing") }
                    SheetLink(Icons.Default.AccountBalanceWallet, "Wallet og betalinger") { go("/client/wallet") }
                    SheetLink(Icons.Default.Cloud, "Mine VPS’er") { go("/client/vps") }
                    SheetLink(Icons.Default.VpnKey, "CFX EUP Keys") { go("/client/eup-keys") }
                    SheetLink(Icons.Default.Layers, "Services Hub") { go("/client/hub") }
                    SheetHeading("Serverpanel")
                    SheetLink(Icons.Default.Terminal, "Kontrolpanel") { go("/panel") }
                    SheetLink(Icons.Default.ManageAccounts, "Min konto i panelet") { go("/account") }
                    SheetLink(Icons.Default.Code, "API-nøgler") { go("/account/api") }
                    SheetLink(Icons.Default.Key, "SSH-nøgler") { go("/account/ssh") }
                    if (verified.admin) {
                        SheetHeading("Administration")
                        SheetLink(Icons.Default.AdminPanelSettings, "Adminområde") { go("/admin") }
                    }
                }
                SheetHeading("App")
                Text(site.host, color = NN.Muted, fontSize = 13.sp, modifier = Modifier.padding(horizontal = 20.dp, vertical = 4.dp))
                SheetLink(Icons.Default.Language, "Skift Nodexa-adresse", enabled = !busy) { editSite = true; more = false }
                if (verified != null) {
                    Column(Modifier.padding(horizontal = 20.dp, vertical = 8.dp)) {
                        if (app.profile?.id == verified.id && app.signedIn) {
                            NotificationSettings(app)
                            TextButton(enabled = !busy, onClick = { runSetting { app.signOut() } }) { Text("Frakobl telefonnotifikationer") }
                        } else {
                            Text("Få besked om blandt andet supportsvar og ændringer på din konto.", color = NN.Muted, fontSize = 14.sp)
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
                    }
                    SheetLink(Icons.AutoMirrored.Filled.Logout, "Log ud", tint = NN.Bad, enabled = !busy) {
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
                            more = false
                        }
                    }
                } else if (!showingAuth) {
                    SheetLink(Icons.AutoMirrored.Filled.Login, "Log ind") {
                        more = false
                        browser?.open("/auth/login")
                    }
                }
                if (busy) LinearProgressIndicator(Modifier.fillMaxWidth().padding(horizontal = 20.dp))
            }
        }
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

internal enum class PhoneTab(val label: String, val icon: ImageVector, val path: String) {
    HOME("Oversigt", Icons.Default.Home, "/client"),
    SERVERS("Servere", Icons.Default.Dns, "/client/servers"),
    SUPPORT("Support", Icons.Default.SupportAgent, "/client/tickets"),
    ACCOUNT("Konto", Icons.Default.Person, "/client/profile"),
    MORE("Mere", Icons.Default.Menu, ""),
    ;

    companion object {
        fun forPath(path: String): PhoneTab {
            fun under(prefix: String) = path == prefix || path.startsWith("$prefix/")
            return when {
                path == "/client" || path == "/client/" -> HOME
                under("/client/servers") || under("/client/vps") || under("/client/eup-keys") ||
                    under("/panel") || under("/server") -> SERVERS
                under("/client/tickets") -> SUPPORT
                under("/client/profile") || under("/account") -> ACCOUNT
                else -> MORE
            }
        }
    }
}

@Composable
private fun SectionChip(label: String, selected: Boolean, onClick: () -> Unit) {
    Box(
        Modifier
            .clip(RoundedCornerShape(999.dp))
            .background(if (selected) NN.Accent else NN.Bg)
            .border(1.dp, if (selected) NN.Accent else NN.Line, RoundedCornerShape(999.dp))
            .clickable(onClick = onClick)
            .heightIn(min = 36.dp)
            .padding(horizontal = 14.dp, vertical = 8.dp),
        contentAlignment = Alignment.Center,
    ) {
        Text(
            label,
            color = if (selected) NN.OnAccent else NN.Text,
            fontSize = 13.sp,
            fontWeight = if (selected) FontWeight.SemiBold else FontWeight.Medium,
            maxLines = 1,
        )
    }
}

@Composable
private fun SheetHeading(text: String) {
    Text(
        text.uppercase(),
        color = NN.Dim,
        fontSize = 11.sp,
        fontWeight = FontWeight.SemiBold,
        letterSpacing = 1.sp,
        modifier = Modifier.padding(start = 20.dp, end = 20.dp, top = 18.dp, bottom = 6.dp),
    )
}

@Composable
private fun SheetLink(icon: ImageVector, label: String, tint: Color = NN.Text, enabled: Boolean = true, onClick: () -> Unit) {
    Row(
        verticalAlignment = Alignment.CenterVertically,
        modifier = Modifier
            .fillMaxWidth()
            .clickable(enabled = enabled, onClick = onClick)
            .heightIn(min = 52.dp)
            .padding(horizontal = 20.dp),
    ) {
        Box(
            Modifier.size(36.dp).clip(RoundedCornerShape(10.dp)).background(NN.Accent.copy(alpha = 0.14f)),
            contentAlignment = Alignment.Center,
        ) {
            Icon(icon, contentDescription = null, tint = if (tint == NN.Text) NN.Accent else tint, modifier = Modifier.size(19.dp))
        }
        Spacer(Modifier.width(14.dp))
        Text(label, color = tint, fontSize = 15.sp, modifier = Modifier.weight(1f))
    }
}
