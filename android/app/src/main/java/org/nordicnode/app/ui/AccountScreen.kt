package org.nordicnode.app.ui

import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.Spacer
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.layout.width
import androidx.compose.foundation.rememberScrollState
import androidx.compose.foundation.shape.CircleShape
import androidx.compose.foundation.verticalScroll
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.automirrored.filled.Logout
import androidx.compose.material.icons.filled.Key
import androidx.compose.material.icons.filled.OpenInBrowser
import androidx.compose.material.icons.filled.Security
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.Scaffold
import androidx.compose.material3.Text
import androidx.compose.runtime.Composable
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.rememberCoroutineScope
import androidx.compose.runtime.setValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.clip
import androidx.compose.ui.platform.LocalContext
import androidx.compose.ui.platform.LocalUriHandler
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp
import coil.compose.AsyncImage
import kotlinx.coroutines.launch
import org.nordicnode.app.data.AppState
import org.nordicnode.app.ui.theme.NN

@Composable
fun AccountScreen(app: AppState, go: (String) -> Unit) {
    val p = app.profile ?: return
    val uri = LocalUriHandler.current
    val scope = rememberCoroutineScope()
    val context = LocalContext.current
    var confirm by remember { mutableStateOf(false) }
    val version = remember { runCatching { context.packageManager.getPackageInfo(context.packageName, 0).versionName }.getOrNull() ?: "" }

    Scaffold(containerColor = NN.Bg, topBar = { TopBar("Konto") }) { padding ->
        Column(Modifier.fillMaxSize().padding(padding).verticalScroll(rememberScrollState()).padding(16.dp), verticalArrangement = Arrangement.spacedBy(12.dp)) {
            Card {
                Row(verticalAlignment = Alignment.CenterVertically) {
                    AsyncImage(model = p.avatar, contentDescription = null, modifier = Modifier.size(56.dp).clip(CircleShape))
                    Spacer(Modifier.width(14.dp))
                    Column(Modifier.weight(1f)) {
                        Text(p.name.ifBlank { p.username }, style = MaterialTheme.typography.titleLarge)
                        Text(p.email, color = NN.Muted, fontSize = 13.sp)
                        Row(horizontalArrangement = Arrangement.spacedBy(6.dp), modifier = Modifier.padding(top = 6.dp)) {
                            if (p.rootAdmin) Pill("Root Admin", NN.Accent) else if (p.admin) Pill("Admin", NN.Accent)
                            Pill(if (p.twoFactor) "2FA slået til" else "2FA slået fra", if (p.twoFactor) NN.Good else NN.Warn)
                        }
                    }
                }
            }
            SectionTitle("Notifikationer")
            NotificationSettings(app)
            SectionTitle("Sikkerhed")
            ListRow("Kontoindstillinger", "E-mail, adgangskode og 2FA", Icons.Default.Security) { go("account/settings") }
            ListRow("API-nøgler og enheder", "Se og fjern enheder, der er logget ind", Icons.Default.Key) { go("account/keys") }
            ListRow("Åbn hjemmesiden", app.api.baseUrl.removePrefix("https://"), Icons.Default.OpenInBrowser) { uri.openUri(app.api.baseUrl) }
            SectionTitle("App")
            ListRow("Log ud", "Fjerner appens adgang fra denne enhed", Icons.AutoMirrored.Filled.Logout, NN.Bad) { confirm = true }
            Text("NordicNode $version", color = NN.Dim, fontSize = 12.sp, modifier = Modifier.align(Alignment.CenterHorizontally))
        }
    }
    if (confirm) ConfirmDialog("Log ud?", "Appens adgangsnøgle slettes, og du skal logge ind igen.", "Log ud", danger = true, onDismiss = { confirm = false }) {
        scope.launch { app.signOut() }
    }
}

@Composable
internal fun NotificationSettings(app: AppState) {
    val context = LocalContext.current
    var allowed by remember { mutableStateOf(org.nordicnode.app.data.Notifier.canPost(context)) }
    androidx.lifecycle.compose.LifecycleResumeEffect(Unit) {
        allowed = org.nordicnode.app.data.Notifier.canPost(context)
        onPauseOrDispose { }
    }
    Card {
        if (!allowed) {
            Text("Notifikationer er slået fra for appen på telefonen.", color = NN.Warn, fontSize = 13.sp)
            androidx.compose.material3.TextButton(onClick = {
                context.startActivity(android.content.Intent(android.provider.Settings.ACTION_APP_NOTIFICATION_SETTINGS)
                    .putExtra(android.provider.Settings.EXTRA_APP_PACKAGE, context.packageName))
            }) { Text("Åbn telefonens indstillinger") }
        }
        org.nordicnode.app.data.Notifier.categories.forEach { (id, name, description) ->
            if (id == "admin" && app.profile?.admin != true) return@forEach
            var on by remember(id) { mutableStateOf(app.session.notificationsEnabled(id)) }
            Row(verticalAlignment = Alignment.CenterVertically, modifier = Modifier.padding(vertical = 4.dp)) {
                Column(Modifier.weight(1f)) {
                    Text(name)
                    Text(description, color = NN.Muted, fontSize = 12.sp)
                }
                androidx.compose.material3.Switch(checked = on, onCheckedChange = { on = it; app.session.setNotificationsEnabled(id, it) })
            }
        }
        val hasPush = app.profile?.pushTopic != null
        if (hasPush) {
            var instant by remember { mutableStateOf(app.session.instantPush) }
            androidx.compose.material3.HorizontalDivider(color = NN.Line, modifier = Modifier.padding(vertical = 8.dp))
            Row(verticalAlignment = Alignment.CenterVertically, modifier = Modifier.padding(vertical = 4.dp)) {
                Column(Modifier.weight(1f)) {
                    Text("Øjeblikkelige notifikationer")
                    Text("Holder en forbindelse åben til NordicNodes egen push-server. Der vises en lille, stille notifikation, mens den kører.", color = NN.Muted, fontSize = 12.sp)
                }
                androidx.compose.material3.Switch(checked = instant, onCheckedChange = {
                    instant = it
                    app.session.instantPush = it
                    org.nordicnode.app.data.PushConnectionService.sync(context)
                })
            }
            val power = context.getSystemService(android.os.PowerManager::class.java)
            var unrestricted by remember { mutableStateOf(power?.isIgnoringBatteryOptimizations(context.packageName) == true) }
            androidx.lifecycle.compose.LifecycleResumeEffect(Unit) {
                unrestricted = power?.isIgnoringBatteryOptimizations(context.packageName) == true
                onPauseOrDispose { }
            }
            // Only offer to hide "NordicNode er forbundet" while it is actually shown;
            // re-checked whenever you come back from the phone's settings.
            var connectionShown by remember { mutableStateOf(org.nordicnode.app.data.Notifier.connectionNotificationShown(context)) }
            androidx.lifecycle.compose.LifecycleResumeEffect(Unit) {
                connectionShown = org.nordicnode.app.data.Notifier.connectionNotificationShown(context)
                onPauseOrDispose { }
            }
            if (instant && connectionShown) {
                Text("Android kræver en notifikation, mens forbindelsen er åben. Du kan skjule den uden at slå øjeblikkelige notifikationer fra.", color = NN.Dim, fontSize = 12.sp)
                androidx.compose.material3.TextButton(onClick = {
                    runCatching {
                        context.startActivity(android.content.Intent(android.provider.Settings.ACTION_CHANNEL_NOTIFICATION_SETTINGS)
                            .putExtra(android.provider.Settings.EXTRA_APP_PACKAGE, context.packageName)
                            .putExtra(android.provider.Settings.EXTRA_CHANNEL_ID, org.nordicnode.app.data.Notifier.CHANNEL_CONNECTION))
                    }
                }) { Text("Skjul \"NordicNode er forbundet\"") }
            }
            if (instant && !unrestricted) {
                Text("Telefonen kan lukke forbindelsen for at spare strøm. Tillad NordicNode at køre i baggrunden for at være sikker.", color = NN.Warn, fontSize = 12.sp)
                androidx.compose.material3.TextButton(onClick = {
                    runCatching {
                        context.startActivity(android.content.Intent(android.provider.Settings.ACTION_REQUEST_IGNORE_BATTERY_OPTIMIZATIONS, android.net.Uri.parse("package:" + context.packageName)))
                    }
                }) { Text("Tillad baggrundskørsel") }
            }
        } else {
            Text("Appen tjekker hjemmesiden ca. hvert 15. minut.", color = NN.Dim, fontSize = 12.sp, modifier = Modifier.padding(top = 4.dp))
        }
    }
}
