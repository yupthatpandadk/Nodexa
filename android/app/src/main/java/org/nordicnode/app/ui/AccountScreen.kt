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
fun AccountScreen(app: AppState) {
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
            SectionTitle("Sikkerhed")
            ListRow("Kontoindstillinger", "Adgangskode, e-mail og 2FA på hjemmesiden", Icons.Default.Security) { uri.openUri("${app.api.baseUrl}/account") }
            ListRow("API-nøgler og enheder", "Se og fjern enheder, der er logget ind", Icons.Default.Key) { uri.openUri("${app.api.baseUrl}/account/api") }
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
