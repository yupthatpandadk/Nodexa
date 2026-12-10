package org.nordicnode.app.web

import androidx.compose.animation.AnimatedVisibility
import androidx.compose.foundation.background
import androidx.compose.foundation.border
import androidx.compose.foundation.clickable
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.Spacer
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.height
import androidx.compose.foundation.layout.heightIn
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.layout.width
import androidx.compose.foundation.shape.CircleShape
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.filled.ContentCopy
import androidx.compose.material.icons.filled.PlayArrow
import androidx.compose.material.icons.filled.RestartAlt
import androidx.compose.material.icons.filled.Stop
import androidx.compose.material3.CircularProgressIndicator
import androidx.compose.material3.Icon
import androidx.compose.material3.Text
import androidx.compose.runtime.Composable
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.clip
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.graphics.vector.ImageVector
import androidx.compose.ui.text.font.FontFamily
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp
import org.nordicnode.app.data.bytes
import org.nordicnode.app.ui.theme.NN
import java.util.Locale

/** A control-panel server as the app's server bar needs it. */
internal data class PanelServer(
    val id: String,
    val name: String,
    val address: String?,
    val state: String,
    val installing: Boolean,
    val suspended: Boolean,
    val cpu: Double?,
    val memoryBytes: Long?,
    val memoryLimitMb: Long?,
    val owner: Boolean,
    val permissions: Set<String>,
) {
    fun can(permission: String): Boolean =
        owner || "*" in permissions || permission in permissions || "control.*" in permissions

    val running get() = state == "running" || state == "starting"

    val statusLabel
        get() = when {
            suspended -> "Suspenderet"
            installing -> "Installeres"
            state == "running" -> "Kører"
            state == "starting" -> "Starter"
            state == "stopping" -> "Stopper"
            else -> "Stoppet"
        }

    val statusColor
        get() = when {
            suspended -> NN.Bad
            installing || state == "starting" || state == "stopping" -> NN.Warn
            state == "running" -> NN.Good
            else -> NN.Dim
        }

    companion object {
        private val PATH = Regex("^/server/([A-Za-z0-9-]+)(/.*)?$")

        /** "/server/1a2b3c4d/files" -> "1a2b3c4d" */
        fun idFromPath(path: String): String? = PATH.matchEntire(path)?.groupValues?.get(1)
    }
}

@Composable
internal fun ServerBar(
    server: PanelServer,
    pending: String?,
    onCopyAddress: (String) -> Unit,
    onPower: (String) -> Unit,
) {
    Column(Modifier.fillMaxWidth().padding(horizontal = 12.dp).padding(bottom = 10.dp)) {
        Row(verticalAlignment = Alignment.CenterVertically) {
            Box(Modifier.size(9.dp).clip(CircleShape).background(server.statusColor))
            Spacer(Modifier.width(7.dp))
            Text(server.statusLabel, color = server.statusColor, fontSize = 13.sp, fontWeight = FontWeight.SemiBold)
            Usage(server)
            Spacer(Modifier.weight(1f))
            server.address?.let { address ->
                Row(
                    verticalAlignment = Alignment.CenterVertically,
                    modifier = Modifier
                        .clip(RoundedCornerShape(8.dp))
                        .background(NN.Bg)
                        .clickable { onCopyAddress(address) }
                        .padding(horizontal = 9.dp, vertical = 6.dp),
                ) {
                    Text(address, color = NN.Text, fontSize = 12.sp, fontFamily = FontFamily.Monospace, maxLines = 1)
                    Spacer(Modifier.width(6.dp))
                    Icon(Icons.Default.ContentCopy, contentDescription = "Kopiér adresse", tint = NN.Muted, modifier = Modifier.size(13.dp))
                }
            }
        }
        val actions = buildList {
            if (!server.suspended && !server.installing) {
                if (!server.running && server.can("control.start")) add(Triple("start", "Start", Icons.Default.PlayArrow))
                if (server.running && server.can("control.restart")) add(Triple("restart", "Genstart", Icons.Default.RestartAlt))
                if (server.running && server.can("control.stop")) add(Triple("stop", "Stop", Icons.Default.Stop))
            }
        }
        AnimatedVisibility(actions.isNotEmpty()) {
            Row(Modifier.fillMaxWidth().padding(top = 10.dp), horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                actions.forEach { (signal, label, icon) ->
                    PowerButton(
                        label = label,
                        icon = icon,
                        primary = signal == "start",
                        danger = signal == "stop",
                        busy = pending == signal,
                        enabled = pending == null,
                        modifier = Modifier.weight(1f),
                    ) { onPower(signal) }
                }
            }
        }
    }
}

@Composable
private fun Usage(server: PanelServer) {
    if (!server.running) return
    val parts = buildList {
        server.cpu?.let { add(String.format(Locale.forLanguageTag("da-DK"), "CPU %.0f %%", it)) }
        server.memoryBytes?.takeIf { it > 0 }?.let { used ->
            val limit = server.memoryLimitMb?.takeIf { it > 0 }?.let { " / " + bytes(it * 1024 * 1024) }.orEmpty()
            add("RAM " + bytes(used) + limit)
        }
    }
    if (parts.isEmpty()) return
    Text("  ·  " + parts.joinToString("  ·  "), color = NN.Muted, fontSize = 12.sp, maxLines = 1)
}

@Composable
private fun PowerButton(
    label: String,
    icon: ImageVector,
    primary: Boolean,
    danger: Boolean,
    busy: Boolean,
    enabled: Boolean,
    modifier: Modifier,
    onClick: () -> Unit,
) {
    val background = when {
        primary -> NN.Accent
        danger -> NN.Bad.copy(alpha = 0.14f)
        else -> NN.Bg
    }
    val content = when {
        primary -> NN.OnAccent
        danger -> NN.Bad
        else -> NN.Text
    }
    Row(
        horizontalArrangement = Arrangement.Center,
        verticalAlignment = Alignment.CenterVertically,
        modifier = modifier
            .heightIn(min = 42.dp)
            .clip(RoundedCornerShape(11.dp))
            .background(background)
            .border(1.dp, if (primary) Color.Transparent else if (danger) NN.Bad.copy(alpha = 0.35f) else NN.Line, RoundedCornerShape(11.dp))
            .clickable(enabled = enabled, onClick = onClick)
            .padding(horizontal = 10.dp),
    ) {
        if (busy) {
            CircularProgressIndicator(Modifier.size(16.dp), color = content, strokeWidth = 2.dp)
        } else {
            Icon(icon, contentDescription = null, tint = content, modifier = Modifier.size(18.dp))
        }
        Spacer(Modifier.width(6.dp))
        Text(label, color = content, fontSize = 14.sp, fontWeight = FontWeight.SemiBold)
    }
    Spacer(Modifier.height(0.dp))
}
