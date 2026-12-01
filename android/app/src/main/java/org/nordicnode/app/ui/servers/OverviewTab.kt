package org.nordicnode.app.ui.servers

import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.Spacer
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.height
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.layout.width
import androidx.compose.foundation.rememberScrollState
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.foundation.verticalScroll
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.filled.ContentCopy
import androidx.compose.material.icons.filled.DriveFileRenameOutline
import androidx.compose.material.icons.filled.OpenInBrowser
import androidx.compose.material.icons.filled.PlayArrow
import androidx.compose.material.icons.filled.PowerSettingsNew
import androidx.compose.material.icons.filled.RestartAlt
import androidx.compose.material.icons.filled.Stop
import androidx.compose.material.icons.filled.SystemUpdateAlt
import androidx.compose.material3.AlertDialog
import androidx.compose.material3.Button
import androidx.compose.material3.ButtonDefaults
import androidx.compose.material3.Icon
import androidx.compose.material3.IconButton
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.OutlinedButton
import androidx.compose.material3.OutlinedTextField
import androidx.compose.material3.Text
import androidx.compose.material3.TextButton
import androidx.compose.runtime.Composable
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.rememberCoroutineScope
import androidx.compose.runtime.setValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.graphics.vector.ImageVector
import androidx.compose.ui.platform.LocalClipboardManager
import androidx.compose.ui.platform.LocalUriHandler
import androidx.compose.ui.text.AnnotatedString
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp
import kotlinx.coroutines.launch
import org.nordicnode.app.data.Api
import org.nordicnode.app.data.AppState
import org.nordicnode.app.data.ClientServer
import org.nordicnode.app.data.bytes
import org.nordicnode.app.data.mib
import org.nordicnode.app.data.statusLabel
import org.nordicnode.app.data.uptime
import org.nordicnode.app.ui.Card
import org.nordicnode.app.ui.ConfirmDialog
import org.nordicnode.app.ui.Meter
import org.nordicnode.app.ui.Pill
import org.nordicnode.app.ui.SectionTitle
import org.nordicnode.app.ui.statusColor
import org.nordicnode.app.ui.theme.Mono
import org.nordicnode.app.ui.theme.NN

@Composable
fun OverviewTab(app: AppState, server: ClientServer, live: LiveServer, toast: (String) -> Unit, reload: () -> Unit) {
    val scope = rememberCoroutineScope()
    val clipboard = LocalClipboardManager.current
    val uri = LocalUriHandler.current
    var confirmKill by remember { mutableStateOf(false) }
    var confirmReinstall by remember { mutableStateOf(false) }
    var rename by remember { mutableStateOf<String?>(null) }
    val r = live.resources
    val state = when {
        server.suspended -> "suspended"
        server.installing -> "installing"
        else -> live.status ?: r.state
    }

    fun power(signal: String, label: String) {
        scope.launch {
            try {
                app.api.post("/api/client/servers/${server.identifier}/power", Api.body("signal" to signal))
                toast(label)
            } catch (e: Exception) { toast(e.message ?: "Det lykkedes ikke.") }
        }
    }

    fun copy(text: String) { clipboard.setText(AnnotatedString(text)); toast("Kopieret") }

    Column(Modifier.fillMaxSize().verticalScroll(rememberScrollState()).padding(16.dp), verticalArrangement = Arrangement.spacedBy(12.dp)) {
        Card {
            Row(verticalAlignment = Alignment.CenterVertically) {
                Column(Modifier.weight(1f)) {
                    Text("Status", color = NN.Muted, style = MaterialTheme.typography.labelSmall)
                    Spacer(Modifier.height(4.dp))
                    Pill(when (state) { "installing" -> "Installerer"; else -> statusLabel(state) }, statusColor(state))
                }
                Column(horizontalAlignment = Alignment.End) {
                    Text("Oppetid", color = NN.Muted, style = MaterialTheme.typography.labelSmall)
                    Text(uptime(r.uptimeMs), fontWeight = FontWeight.SemiBold)
                }
            }
            if (!server.suspended && !server.installing) {
                Spacer(Modifier.height(14.dp))
                Row(horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                    PowerButton("Start", Icons.Default.PlayArrow, NN.Good, Modifier.weight(1f), enabled = state == "offline") { power("start", "Starter serveren…") }
                    PowerButton("Genstart", Icons.Default.RestartAlt, NN.Accent, Modifier.weight(1f), enabled = state != "offline") { power("restart", "Genstarter…") }
                    PowerButton("Stop", Icons.Default.Stop, NN.Bad, Modifier.weight(1f), enabled = state == "running" || state == "starting") { power("stop", "Stopper…") }
                }
                if (state == "stopping") {
                    TextButton(onClick = { confirmKill = true }, modifier = Modifier.align(Alignment.End)) {
                        Icon(Icons.Default.PowerSettingsNew, null, tint = NN.Bad, modifier = Modifier.size(16.dp))
                        Spacer(Modifier.width(6.dp))
                        Text("Tving stop", color = NN.Bad)
                    }
                }
            }
            if (!live.connected && live.socketMessage != null) {
                Spacer(Modifier.height(8.dp))
                Text(live.socketMessage!!, color = NN.Warn, fontSize = 12.sp)
            }
        }

        Row(horizontalArrangement = Arrangement.spacedBy(12.dp)) {
            Meter("CPU", String.format("%.1f %%", r.cpu) + if (server.cpu > 0) " / ${server.cpu} %" else "", if (server.cpu > 0) (r.cpu / server.cpu).toFloat() else 0f, Modifier.weight(1f))
            Meter("RAM", bytes(r.memoryBytes), if (server.memoryMb > 0) r.memoryBytes.toFloat() / (server.memoryMb * 1048576f) else 0f, Modifier.weight(1f))
        }
        Row(horizontalArrangement = Arrangement.spacedBy(12.dp)) {
            Meter("Disk", bytes(r.diskBytes) + " / " + mib(server.diskMb), if (server.diskMb > 0) r.diskBytes.toFloat() / (server.diskMb * 1048576f) else 0f, Modifier.weight(1f))
            Meter("Netværk", "↓ ${bytes(r.rxBytes)}  ↑ ${bytes(r.txBytes)}", 0f, Modifier.weight(1f))
        }

        SectionTitle("Forbindelse")
        Card {
            InfoLine("Adresse", server.address ?: "–", copy = server.address?.let { { copy(it) } })
            InfoLine("Node", server.node)
            InfoLine("SFTP", "sftp://${server.sftpHost}:${server.sftpPort}", copy = { copy("sftp://${server.sftpHost}:${server.sftpPort}") })
            InfoLine("SFTP-bruger", "${app.profile?.username}.${server.identifier}", copy = { copy("${app.profile?.username}.${server.identifier}") })
            InfoLine("Id", server.identifier, copy = { copy(server.uuid) })
        }

        SectionTitle("Indstillinger")
        Card {
            SettingButton("Omdøb server", Icons.Default.DriveFileRenameOutline) { rename = server.name }
            SettingButton("Åbn på hjemmesiden", Icons.Default.OpenInBrowser) { uri.openUri("${app.api.baseUrl}/server/${server.identifier}") }
            SettingButton("Geninstallér", Icons.Default.SystemUpdateAlt, NN.Bad) { confirmReinstall = true }
        }
    }

    if (confirmKill) ConfirmDialog("Tving stop?", "Processen dræbes med det samme. Data, der ikke er gemt, kan gå tabt.", "Tving stop", danger = true, onDismiss = { confirmKill = false }) { power("kill", "Serveren er stoppet.") }
    if (confirmReinstall) ConfirmDialog(
        "Geninstallér serveren?",
        "Serveren stoppes, og installationsscriptet køres igen. Nogle filer kan blive slettet eller overskrevet.",
        "Geninstallér", danger = true, onDismiss = { confirmReinstall = false },
    ) {
        scope.launch {
            try { app.api.post("/api/client/servers/${server.identifier}/settings/reinstall"); toast("Geninstallation startet.") }
            catch (e: Exception) { toast(e.message ?: "Det lykkedes ikke.") }
        }
    }
    rename?.let { current ->
        var name by remember { mutableStateOf(current) }
        AlertDialog(
            onDismissRequest = { rename = null },
            title = { Text("Omdøb server") },
            text = { OutlinedTextField(name, { name = it.take(191) }, singleLine = true, label = { Text("Navn") }) },
            confirmButton = {
                TextButton(enabled = name.isNotBlank(), onClick = {
                    rename = null
                    scope.launch {
                        try { app.api.post("/api/client/servers/${server.identifier}/settings/rename", Api.body("name" to name.trim())); toast("Serveren er omdøbt."); reload() }
                        catch (e: Exception) { toast(e.message ?: "Det lykkedes ikke.") }
                    }
                }) { Text("Gem") }
            },
            dismissButton = { TextButton(onClick = { rename = null }) { Text("Annullér") } },
        )
    }
}

@Composable
private fun PowerButton(label: String, icon: ImageVector, color: Color, modifier: Modifier, enabled: Boolean, onClick: () -> Unit) {
    Button(
        onClick = onClick, enabled = enabled, modifier = modifier.height(46.dp), shape = RoundedCornerShape(12.dp),
        colors = ButtonDefaults.buttonColors(containerColor = color.copy(alpha = 0.16f), contentColor = color, disabledContainerColor = NN.Line.copy(alpha = 0.5f)),
        contentPadding = androidx.compose.foundation.layout.PaddingValues(horizontal = 8.dp),
    ) {
        Icon(icon, null, modifier = Modifier.size(18.dp))
        Spacer(Modifier.width(4.dp))
        Text(label, fontSize = 13.sp, maxLines = 1)
    }
}

@Composable
private fun InfoLine(label: String, value: String, copy: (() -> Unit)? = null) {
    Row(Modifier.fillMaxWidth().padding(vertical = 4.dp), verticalAlignment = Alignment.CenterVertically) {
        Text(label, color = NN.Muted, fontSize = 13.sp, modifier = Modifier.width(96.dp))
        Text(value, fontFamily = Mono, fontSize = 13.sp, modifier = Modifier.weight(1f), maxLines = 1)
        if (copy != null) IconButton(onClick = copy, modifier = Modifier.size(32.dp)) { Icon(Icons.Default.ContentCopy, "Kopiér", tint = NN.Dim, modifier = Modifier.size(16.dp)) }
    }
}

@Composable
private fun SettingButton(label: String, icon: ImageVector, color: Color = NN.Text, onClick: () -> Unit) {
    OutlinedButton(onClick = onClick, modifier = Modifier.fillMaxWidth().padding(vertical = 3.dp), shape = RoundedCornerShape(12.dp)) {
        Icon(icon, null, tint = color, modifier = Modifier.size(18.dp))
        Spacer(Modifier.width(8.dp))
        Text(label, color = color, modifier = Modifier.weight(1f))
    }
}
