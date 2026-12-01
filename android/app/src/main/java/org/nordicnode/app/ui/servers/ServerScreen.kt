package org.nordicnode.app.ui.servers

import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.padding
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.PrimaryScrollableTabRow
import androidx.compose.material3.Scaffold
import androidx.compose.material3.SnackbarHost
import androidx.compose.material3.SnackbarHostState
import androidx.compose.material3.Tab
import androidx.compose.material3.Text
import androidx.compose.material3.ExperimentalMaterial3Api
import androidx.compose.runtime.Composable
import androidx.compose.runtime.DisposableEffect
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateListOf
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.rememberCoroutineScope
import androidx.compose.runtime.saveable.rememberSaveable
import androidx.compose.runtime.setValue
import androidx.compose.ui.Modifier
import kotlinx.coroutines.launch
import org.nordicnode.app.data.AppState
import org.nordicnode.app.data.AppJson
import org.nordicnode.app.data.ClientServer
import org.nordicnode.app.data.ConsoleSocket
import org.nordicnode.app.data.Resources
import org.nordicnode.app.data.attrs
import org.nordicnode.app.data.obj
import org.nordicnode.app.ui.ErrorView
import org.nordicnode.app.ui.Load
import org.nordicnode.app.ui.TopBar
import org.nordicnode.app.ui.rememberLoader
import org.nordicnode.app.ui.theme.NN
import androidx.compose.foundation.layout.Box
import androidx.compose.material3.CircularProgressIndicator
import androidx.compose.ui.Alignment
import androidx.compose.ui.unit.dp

/** Live state shared by all server tabs: one websocket for console + stats. */
class LiveServer {
    val lines = mutableStateListOf<String>()
    var status by mutableStateOf<String?>(null)
    var resources by mutableStateOf(Resources.EMPTY)
    var connected by mutableStateOf(false)
    var socketMessage by mutableStateOf<String?>(null)
    var socket: ConsoleSocket? = null

    fun add(line: String) {
        line.split('\n').forEach { if (it.isNotEmpty()) lines.add(it) }
        if (lines.size > 600) lines.removeRange(0, lines.size - 500)
    }
}

@OptIn(ExperimentalMaterial3Api::class)
@Composable
fun ServerScreen(app: AppState, id: String, back: () -> Unit) {
    val loader = rememberLoader(id) { ClientServer.from(app.api.get("/api/client/servers/$id").attrs()) }
    val snackbar = remember { SnackbarHostState() }
    val scope = rememberCoroutineScope()
    val live = remember(id) { LiveServer() }
    var tab by rememberSaveable { mutableStateOf(0) }
    val tabs = listOf("Oversigt", "Konsol", "Filer", "Backups", "Databaser")

    DisposableEffect(id) {
        val socket = ConsoleSocket(app.api, id, scope, object : ConsoleSocket.Listener {
            override fun onLine(line: String) { scope.launch { live.add(line) } }
            override fun onStatus(status: String) { scope.launch { live.status = status; live.resources = live.resources.copy(state = status) } }
            override fun onStats(json: String) {
                scope.launch {
                    runCatching { AppJson.parseToJsonElement(json).obj() }.getOrNull()?.let {
                        live.resources = Resources.fromSocket(it, live.resources)
                        live.status = live.resources.state
                    }
                }
            }
            override fun onConnection(connected: Boolean, message: String?) { scope.launch { live.connected = connected; live.socketMessage = message } }
        })
        live.socket = socket
        socket.connect()
        onDispose { socket.close(); live.socket = null }
    }

    fun toast(msg: String) { scope.launch { snackbar.showSnackbar(msg) } }

    Scaffold(
        containerColor = NN.Bg,
        topBar = { TopBar(loader.value?.name ?: "Server", onBack = back) },
        snackbarHost = { SnackbarHost(snackbar) },
    ) { padding ->
        Column(Modifier.fillMaxSize().padding(padding)) {
            PrimaryScrollableTabRow(selectedTabIndex = tab, containerColor = NN.Bg, edgePadding = 12.dp) {
                tabs.forEachIndexed { i, label ->
                    Tab(selected = tab == i, onClick = { tab = i }, text = { Text(label, style = MaterialTheme.typography.titleSmall) })
                }
            }
            when (val s = loader.state) {
                is Load.Loading -> Box(Modifier.fillMaxSize(), contentAlignment = Alignment.Center) { CircularProgressIndicator() }
                is Load.Err -> ErrorView(s.message) { loader.reload() }
                is Load.Ok -> when (tab) {
                    0 -> OverviewTab(app, s.value, live, ::toast, reload = { loader.reload(silent = true) })
                    1 -> ConsoleTab(app, s.value, live, ::toast)
                    2 -> FilesTab(app, s.value, ::toast)
                    3 -> BackupsTab(app, s.value, ::toast)
                    else -> DatabasesTab(app, s.value, ::toast)
                }
            }
        }
    }
}

