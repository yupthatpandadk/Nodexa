package org.nordicnode.app.ui.servers

import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.Spacer
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.height
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.layout.width
import androidx.compose.foundation.lazy.items
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.filled.Add
import androidx.compose.material.icons.filled.Archive
import androidx.compose.material.icons.filled.ContentCopy
import androidx.compose.material.icons.filled.Delete
import androidx.compose.material.icons.filled.Download
import androidx.compose.material.icons.filled.Lock
import androidx.compose.material.icons.filled.Storage
import androidx.compose.material.icons.filled.Visibility
import androidx.compose.material.icons.filled.VisibilityOff
import androidx.compose.material3.AlertDialog
import androidx.compose.material3.Button
import androidx.compose.material3.Icon
import androidx.compose.material3.IconButton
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
import org.nordicnode.app.data.a
import org.nordicnode.app.data.attrs
import org.nordicnode.app.data.bool
import org.nordicnode.app.data.bytes
import org.nordicnode.app.data.dateTime
import org.nordicnode.app.data.int
import org.nordicnode.app.data.long
import org.nordicnode.app.data.o
import org.nordicnode.app.data.s
import org.nordicnode.app.data.str
import org.nordicnode.app.ui.Card
import org.nordicnode.app.ui.ConfirmDialog
import org.nordicnode.app.ui.EmptyState
import org.nordicnode.app.ui.IconBadge
import org.nordicnode.app.ui.LoadList
import org.nordicnode.app.ui.Pill
import org.nordicnode.app.ui.rememberLoader
import org.nordicnode.app.ui.theme.Mono
import org.nordicnode.app.ui.theme.NN

private data class Backup(val uuid: String, val name: String, val ok: Boolean, val done: Boolean, val locked: Boolean, val size: Long, val created: String)

@Composable
fun BackupsTab(app: AppState, server: ClientServer, toast: (String) -> Unit) {
    val scope = rememberCoroutineScope()
    val uri = LocalUriHandler.current
    val base = "/api/client/servers/${server.identifier}/backups"
    val loader = rememberLoader(server.identifier) {
        app.api.get(base).a("data").map { it.attrs() }.map {
            Backup(it.str("uuid"), it.str("name"), it.bool("is_successful"), it.s("completed_at") != null, it.bool("is_locked"), it.long("bytes") ?: 0, it.str("created_at"))
        }
    }
    var create by remember { mutableStateOf(false) }
    var deleting by remember { mutableStateOf<Backup?>(null) }

    LoadList(loader) { backups ->
        item {
            Button(onClick = { create = true }, modifier = Modifier.fillMaxWidth().height(48.dp), shape = RoundedCornerShape(14.dp)) {
                Icon(Icons.Default.Add, null); Spacer(Modifier.width(6.dp)); Text("Lav backup nu")
            }
        }
        if (backups.isEmpty()) item { EmptyState(Icons.Default.Archive, "Serveren har ingen backups endnu.") }
        items(backups, key = { it.uuid }) { b ->
            Card {
                Row(verticalAlignment = Alignment.CenterVertically) {
                    IconBadge(if (b.locked) Icons.Default.Lock else Icons.Default.Archive, if (!b.done) NN.Warn else if (b.ok) NN.Good else NN.Bad)
                    Spacer(Modifier.width(12.dp))
                    Column(Modifier.weight(1f)) {
                        Text(b.name, fontWeight = FontWeight.SemiBold, maxLines = 1)
                        Text(dateTime(b.created) + (if (b.done) " · " + bytes(b.size) else ""), color = NN.Muted, fontSize = 13.sp)
                    }
                    when {
                        !b.done -> Pill("I gang", NN.Warn)
                        !b.ok -> Pill("Fejlet", NN.Bad)
                        else -> {
                            IconButton(onClick = {
                                scope.launch {
                                    try { uri.openUri(app.api.get("$base/${b.uuid}/download").attrs().str("url")) }
                                    catch (e: Exception) { toast(e.message ?: "Kunne ikke hente linket.") }
                                }
                            }) { Icon(Icons.Default.Download, "Hent", tint = NN.Accent) }
                            if (!b.locked) IconButton(onClick = { deleting = b }) { Icon(Icons.Default.Delete, "Slet", tint = NN.Dim) }
                        }
                    }
                }
            }
        }
    }

    if (create) {
        var name by remember { mutableStateOf("") }
        AlertDialog(
            onDismissRequest = { create = false },
            title = { Text("Ny backup") },
            text = { OutlinedTextField(name, { name = it.take(191) }, singleLine = true, label = { Text("Navn (valgfrit)") }) },
            confirmButton = {
                TextButton(onClick = {
                    create = false
                    scope.launch {
                        try {
                            app.api.post(base, if (name.isBlank()) null else Api.body("name" to name.trim()))
                            toast("Backup startet. Det kan tage et par minutter.")
                            loader.reload(silent = true)
                        } catch (e: Exception) { toast(e.message ?: "Backuppen kunne ikke startes.") }
                    }
                }) { Text("Start backup") }
            },
            dismissButton = { TextButton(onClick = { create = false }) { Text("Annullér") } },
        )
    }
    deleting?.let { b ->
        ConfirmDialog("Slet ${b.name}?", "Backuppen slettes permanent.", "Slet", danger = true, onDismiss = { deleting = null }) {
            scope.launch {
                try { app.api.delete("$base/${b.uuid}"); toast("Backuppen er slettet."); loader.reload(silent = true) }
                catch (e: Exception) { toast(e.message ?: "Det lykkedes ikke.") }
            }
        }
    }
}

private data class Db(val id: String, val name: String, val user: String, val host: String, val from: String, val password: String?)

@Composable
fun DatabasesTab(app: AppState, server: ClientServer, toast: (String) -> Unit) {
    val clipboard = LocalClipboardManager.current
    val loader = rememberLoader(server.identifier) {
        app.api.get("/api/client/servers/${server.identifier}/databases", mapOf("include" to "password")).a("data").map { it.attrs() }.map {
            val host = it.o("host")
            Db(
                it.str("id"), it.str("name"), it.str("username"),
                host.str("address") + ":" + (host.int("port") ?: 3306),
                it.str("connections_from"),
                it.o("relationships").o("password").o("attributes").s("password"),
            )
        }
    }

    LoadList(loader) { dbs ->
        if (dbs.isEmpty()) item { EmptyState(Icons.Default.Storage, "Serveren har ingen databaser. Opret dem på hjemmesiden.") }
        items(dbs, key = { it.id }) { db ->
            var reveal by remember { mutableStateOf(false) }
            Card {
                Row(verticalAlignment = Alignment.CenterVertically) {
                    IconBadge(Icons.Default.Storage)
                    Spacer(Modifier.width(12.dp))
                    Text(db.name, fontWeight = FontWeight.SemiBold, fontFamily = Mono, modifier = Modifier.weight(1f))
                }
                Spacer(Modifier.height(10.dp))
                Column(verticalArrangement = Arrangement.spacedBy(2.dp)) {
                    DbLine("Host", db.host) { clipboard.setText(AnnotatedString(db.host)); toast("Kopieret") }
                    DbLine("Bruger", db.user) { clipboard.setText(AnnotatedString(db.user)); toast("Kopieret") }
                    if (db.password != null) Row(verticalAlignment = Alignment.CenterVertically) {
                        Text("Kode", color = NN.Muted, fontSize = 13.sp, modifier = Modifier.width(70.dp))
                        Text(if (reveal) db.password else "••••••••••", fontFamily = Mono, fontSize = 13.sp, modifier = Modifier.weight(1f))
                        IconButton(onClick = { reveal = !reveal }, modifier = Modifier.size(32.dp)) { Icon(if (reveal) Icons.Default.VisibilityOff else Icons.Default.Visibility, "Vis", tint = NN.Dim, modifier = Modifier.size(16.dp)) }
                        IconButton(onClick = { clipboard.setText(AnnotatedString(db.password)); toast("Kopieret") }, modifier = Modifier.size(32.dp)) { Icon(Icons.Default.ContentCopy, "Kopiér", tint = NN.Dim, modifier = Modifier.size(16.dp)) }
                    }
                    Text("Forbindelser fra: ${db.from}", color = NN.Dim, fontSize = 12.sp)
                }
            }
        }
    }
}

@Composable
private fun DbLine(label: String, value: String, copy: () -> Unit) {
    Row(verticalAlignment = Alignment.CenterVertically) {
        Text(label, color = NN.Muted, fontSize = 13.sp, modifier = Modifier.width(70.dp))
        Text(value, fontFamily = Mono, fontSize = 13.sp, modifier = Modifier.weight(1f), maxLines = 1)
        IconButton(onClick = copy, modifier = Modifier.size(32.dp)) { Icon(Icons.Default.ContentCopy, "Kopiér", tint = NN.Dim, modifier = Modifier.size(16.dp)) }
    }
}
