package org.nordicnode.app.ui.servers

import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.Spacer
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.height
import androidx.compose.foundation.layout.width
import androidx.compose.foundation.lazy.items
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.filled.Cloud
import androidx.compose.material.icons.filled.Dns
import androidx.compose.material.icons.filled.SportsEsports
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.Scaffold
import androidx.compose.material3.Text
import androidx.compose.runtime.Composable
import androidx.compose.runtime.LaunchedEffect
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.setValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.text.style.TextOverflow
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp
import org.nordicnode.app.data.AppState
import org.nordicnode.app.data.ClientServer
import org.nordicnode.app.data.Resources
import org.nordicnode.app.data.attrs
import org.nordicnode.app.data.o
import org.nordicnode.app.data.obj
import org.nordicnode.app.data.str
import org.nordicnode.app.ui.SectionTitle
import org.nordicnode.app.ui.client.VpsRow
import org.nordicnode.app.ui.client.isActiveService
import org.nordicnode.app.data.a
import org.nordicnode.app.data.bytes
import org.nordicnode.app.data.mib
import org.nordicnode.app.data.statusLabel
import org.nordicnode.app.ui.Card
import org.nordicnode.app.ui.EmptyState
import org.nordicnode.app.ui.IconBadge
import org.nordicnode.app.ui.LoadList
import org.nordicnode.app.ui.Pill
import org.nordicnode.app.ui.TopBar
import org.nordicnode.app.ui.rememberLoader
import org.nordicnode.app.ui.statusColor
import org.nordicnode.app.ui.theme.NN

@Composable
fun ServersScreen(app: AppState, open: (String) -> Unit) {
    val uri = androidx.compose.ui.platform.LocalUriHandler.current
    val loader = rememberLoader {
        val servers = app.api.get("/api/client", mapOf("per_page" to "100")).a("data").map { ClientServer.from(it.attrs()) }
        val vps = runCatching {
            app.api.get("/api/mobile/client/services").o("data").a("vps").map { it.obj() }.filter { isActiveService(it) }
        }.getOrDefault(emptyList())
        servers to vps
    }
    Scaffold(containerColor = NN.Bg, topBar = { TopBar("Mine servere") }) { padding ->
        LoadList(loader, padding) { (servers, vps) ->
            item { SectionTitle("Gameservere") }
            if (servers.isEmpty()) item { EmptyState(Icons.Default.Dns, "Du har ingen gameservere endnu.") }
            items(servers, key = { it.uuid }) { server -> ServerRow(app, server) { open(server.identifier) } }
            item { SectionTitle("VPS") }
            if (vps.isEmpty()) item { EmptyState(Icons.Default.Cloud, "Du har ingen aktive VPS'er.") }
            items(vps, key = { "vps-" + it.str("id") }) { v -> VpsRow(v) { uri.openUri(v.str("url")) } }
        }
    }
}

@Composable
private fun ServerRow(app: AppState, server: ClientServer, onClick: () -> Unit) {
    var res by remember(server.uuid) { mutableStateOf<Resources?>(null) }
    LaunchedEffect(server.uuid) {
        if (!server.suspended && !server.installing) {
            res = runCatching { Resources.fromApi(app.api.get("/api/client/servers/${server.identifier}/resources").o2()) }.getOrNull()
        }
    }
    val state = when {
        server.suspended -> "suspended"
        server.installing -> "installing"
        server.transferring -> "processing"
        else -> res?.state ?: ""
    }
    Card(onClick = onClick) {
        Row(verticalAlignment = Alignment.CenterVertically) {
            IconBadge(Icons.Default.SportsEsports, statusColor(state.ifEmpty { "offline" }))
            Spacer(Modifier.width(12.dp))
            Column(Modifier.weight(1f)) {
                Text(server.name, fontWeight = FontWeight.SemiBold, maxLines = 1, overflow = TextOverflow.Ellipsis)
                Text(server.address ?: server.node, color = NN.Muted, fontSize = 13.sp, maxLines = 1)
            }
            if (state.isNotEmpty()) Pill(
                when (state) { "installing" -> "Installerer"; "processing" -> "Flyttes"; else -> statusLabel(state) },
                statusColor(state),
            )
        }
        Spacer(Modifier.height(12.dp))
        Row(horizontalArrangement = Arrangement.spacedBy(16.dp)) {
            Stat("RAM", res?.let { bytes(it.memoryBytes) + " / " + mib(server.memoryMb) } ?: mib(server.memoryMb))
            Stat("CPU", res?.let { String.format("%.0f%%", it.cpu) } ?: (if (server.cpu > 0) "${server.cpu}%" else "∞"))
            Stat("Disk", res?.let { bytes(it.diskBytes) } ?: mib(server.diskMb))
        }
    }
}

@Composable
private fun Stat(label: String, value: String) {
    Column {
        Text(label.uppercase(), color = NN.Dim, style = MaterialTheme.typography.labelSmall)
        Text(value, fontSize = 13.sp, maxLines = 1)
    }
}

/** /resources returns { object, attributes } at the top level. */
internal fun kotlinx.serialization.json.JsonObject.o2() = this.attrs()
