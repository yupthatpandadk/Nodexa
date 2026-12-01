package org.nordicnode.app.ui.client

import androidx.compose.foundation.background
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.PaddingValues
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.Spacer
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.height
import androidx.compose.foundation.layout.imePadding
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.layout.width
import androidx.compose.foundation.layout.widthIn
import androidx.compose.foundation.lazy.LazyColumn
import androidx.compose.foundation.lazy.items
import androidx.compose.foundation.lazy.rememberLazyListState
import androidx.compose.foundation.rememberScrollState
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.foundation.verticalScroll
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.automirrored.filled.Send
import androidx.compose.material.icons.filled.Add
import androidx.compose.material.icons.filled.CheckCircle
import androidx.compose.material.icons.filled.SupportAgent
import androidx.compose.material3.Button
import androidx.compose.material3.CircularProgressIndicator
import androidx.compose.material3.DropdownMenuItem
import androidx.compose.material3.ExperimentalMaterial3Api
import androidx.compose.material3.ExposedDropdownMenuBox
import androidx.compose.material3.ExposedDropdownMenuDefaults
import androidx.compose.material3.FilledIconButton
import androidx.compose.material3.FloatingActionButton
import androidx.compose.material3.Icon
import androidx.compose.material3.IconButton
import androidx.compose.material3.MenuAnchorType
import androidx.compose.material3.OutlinedTextField
import androidx.compose.material3.Scaffold
import androidx.compose.material3.SnackbarHost
import androidx.compose.material3.SnackbarHostState
import androidx.compose.material3.Text
import androidx.compose.runtime.Composable
import androidx.compose.runtime.LaunchedEffect
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.rememberCoroutineScope
import androidx.compose.runtime.setValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.clip
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp
import kotlinx.coroutines.launch
import kotlinx.serialization.json.JsonObject
import org.nordicnode.app.data.Api
import org.nordicnode.app.data.AppState
import org.nordicnode.app.data.a
import org.nordicnode.app.data.bool
import org.nordicnode.app.data.dateTime
import org.nordicnode.app.data.int
import org.nordicnode.app.data.o
import org.nordicnode.app.data.obj
import org.nordicnode.app.data.s
import org.nordicnode.app.data.statusLabel
import org.nordicnode.app.data.str
import org.nordicnode.app.ui.ConfirmDialog
import org.nordicnode.app.ui.EmptyState
import org.nordicnode.app.ui.ErrorView
import org.nordicnode.app.ui.ListRow
import org.nordicnode.app.ui.Load
import org.nordicnode.app.ui.LoadList
import org.nordicnode.app.ui.Pill
import org.nordicnode.app.ui.TopBar
import org.nordicnode.app.ui.rememberLoader
import org.nordicnode.app.ui.statusColor
import org.nordicnode.app.ui.theme.NN

@Composable
fun TicketsScreen(app: AppState, back: () -> Unit, open: (Int) -> Unit, create: () -> Unit) {
    val loader = rememberLoader { app.api.get("/api/mobile/client/tickets").a("data").map { it.obj() } }
    Scaffold(
        containerColor = NN.Bg,
        topBar = { TopBar("Support", onBack = back) },
        floatingActionButton = { FloatingActionButton(onClick = create, containerColor = NN.Accent) { Icon(Icons.Default.Add, "Ny ticket") } },
    ) { padding ->
        LoadList(loader, padding) { list ->
            if (list.isEmpty()) item { EmptyState(Icons.Default.SupportAgent, "Du har ingen tickets. Tryk + for at skrive til support.") }
            items(list) { t -> TicketRow(t) { open(t.int("id") ?: 0) } }
        }
    }
}

@Composable
fun TicketRow(t: JsonObject, customer: String? = null, onClick: () -> Unit) {
    val status = t.str("status")
    ListRow(
        title = t.str("subject"),
        subtitle = listOfNotNull(t.str("number"), customer, dateTime(t.s("last_reply_at"))).joinToString(" · "),
        icon = Icons.Default.SupportAgent, tint = statusColor(status),
        trailing = { Pill(statusLabel(status), statusColor(status)) },
        onClick = onClick,
    )
}

/** Shared chat view for customer and staff. */
@Composable
fun TicketThread(
    detail: JsonObject,
    staffView: Boolean,
    padding: PaddingValues,
    footer: @Composable () -> Unit,
) {
    val messages = detail.a("messages").map { it.obj() }
    val list = rememberLazyListState()
    LaunchedEffect(messages.size) { if (messages.isNotEmpty()) list.scrollToItem(messages.size) }
    Column(Modifier.fillMaxSize().padding(padding).imePadding()) {
        LazyColumn(state = list, modifier = Modifier.weight(1f), contentPadding = PaddingValues(16.dp), verticalArrangement = Arrangement.spacedBy(10.dp)) {
            item {
                Column {
                    Text(detail.str("subject"), fontWeight = FontWeight.SemiBold, fontSize = 18.sp)
                    Spacer(Modifier.height(6.dp))
                    Row(horizontalArrangement = Arrangement.spacedBy(8.dp), verticalAlignment = Alignment.CenterVertically) {
                        Pill(statusLabel(detail.str("status")), statusColor(detail.str("status")))
                        Pill(statusLabel(detail.str("priority")), statusColor(detail.str("priority")))
                        Text(detail.str("number"), color = NN.Dim, fontSize = 12.sp)
                    }
                    detail.o("customer").s("username")?.let { Text("Kunde: $it · ${detail.o("customer").str("email")}", color = NN.Muted, fontSize = 13.sp) }
                    detail.o("server").s("name")?.let { Text("Server: $it", color = NN.Muted, fontSize = 13.sp) }
                }
            }
            items(messages) { m ->
                val mine = if (staffView) m.bool("staff") else !m.bool("staff")
                val internal = m.bool("internal")
                Row(Modifier.fillMaxWidth(), horizontalArrangement = if (mine) Arrangement.End else Arrangement.Start) {
                    Column(
                        Modifier.widthIn(max = 320.dp).clip(RoundedCornerShape(16.dp))
                            .background(if (internal) NN.Warn.copy(alpha = 0.12f) else if (mine) NN.Accent.copy(alpha = 0.16f) else NN.Surface)
                            .padding(12.dp),
                    ) {
                        Text(
                            (if (internal) "Intern note · " else "") + m.str("author") + " · " + dateTime(m.s("created_at")),
                            color = if (internal) NN.Warn else NN.Dim, fontSize = 11.sp,
                        )
                        Spacer(Modifier.height(4.dp))
                        androidx.compose.foundation.text.selection.SelectionContainer { Text(m.str("message"), fontSize = 14.sp) }
                    }
                }
            }
        }
        footer()
    }
}

@Composable
fun ReplyBar(enabled: Boolean, onSend: suspend (String) -> Unit, extra: @Composable () -> Unit = {}) {
    val scope = rememberCoroutineScope()
    var text by remember { mutableStateOf("") }
    var busy by remember { mutableStateOf(false) }
    Column(Modifier.fillMaxWidth().background(NN.Surface).padding(12.dp)) {
        extra()
        Row(verticalAlignment = Alignment.Bottom) {
            OutlinedTextField(
                value = text, onValueChange = { text = it },
                modifier = Modifier.weight(1f), enabled = enabled,
                placeholder = { Text(if (enabled) "Skriv et svar…" else "Ticketen kan ikke besvares.") },
                maxLines = 6, shape = RoundedCornerShape(14.dp),
            )
            Spacer(Modifier.width(8.dp))
            FilledIconButton(
                onClick = { busy = true; scope.launch { try { onSend(text.trim()); text = "" } finally { busy = false } } },
                enabled = enabled && !busy && text.trim().length >= 2, modifier = Modifier.size(52.dp), shape = RoundedCornerShape(14.dp),
            ) { if (busy) CircularProgressIndicator(Modifier.size(18.dp), strokeWidth = 2.dp, color = Color.Black) else Icon(Icons.AutoMirrored.Filled.Send, "Send") }
        }
    }
}

@Composable
fun TicketScreen(app: AppState, id: Int, back: () -> Unit) {
    val scope = rememberCoroutineScope()
    val snackbar = remember { SnackbarHostState() }
    val loader = rememberLoader(id) { app.api.get("/api/mobile/client/tickets/$id").o("data") }
    var confirmClose by remember { mutableStateOf(false) }
    Scaffold(
        containerColor = NN.Bg,
        snackbarHost = { SnackbarHost(snackbar) },
        topBar = {
            TopBar("Ticket", onBack = back) {
                if (loader.value?.bool("can_close") == true) IconButton(onClick = { confirmClose = true }) { Icon(Icons.Default.CheckCircle, "Luk ticket") }
            }
        },
    ) { padding ->
        when (val s = loader.state) {
            is Load.Loading -> Box(Modifier.fillMaxSize().padding(padding), contentAlignment = Alignment.Center) { CircularProgressIndicator() }
            is Load.Err -> ErrorView(s.message, Modifier.padding(padding)) { loader.reload() }
            is Load.Ok -> TicketThread(s.value, staffView = false, padding = padding) {
                ReplyBar(enabled = s.value.bool("can_reply"), onSend = { msg ->
                    try {
                        app.api.post("/api/mobile/client/tickets/$id/reply", Api.body("message" to msg))
                        loader.reload(silent = true)
                    } catch (e: Exception) { snackbar.showSnackbar(e.message ?: "Svaret kunne ikke sendes.") }
                })
            }
        }
    }
    if (confirmClose) ConfirmDialog("Luk ticketen?", "Du kan altid skrive igen, hvis du får brug for mere hjælp.", "Luk ticket", onDismiss = { confirmClose = false }) {
        scope.launch {
            try { app.api.post("/api/mobile/client/tickets/$id/close"); loader.reload(silent = true) }
            catch (e: Exception) { snackbar.showSnackbar(e.message ?: "Det lykkedes ikke.") }
        }
    }
}

@OptIn(ExperimentalMaterial3Api::class)
@Composable
fun NewTicketScreen(app: AppState, back: () -> Unit, created: (Int) -> Unit) {
    val scope = rememberCoroutineScope()
    val options = rememberLoader { app.api.get("/api/mobile/client/tickets/options").o("data") }
    var subject by remember { mutableStateOf("") }
    var message by remember { mutableStateOf("") }
    var department by remember { mutableStateOf<String?>(null) }
    var priority by remember { mutableStateOf("normal") }
    var serverId by remember { mutableStateOf<Int?>(null) }
    var busy by remember { mutableStateOf(false) }
    var error by remember { mutableStateOf<String?>(null) }

    Scaffold(containerColor = NN.Bg, topBar = { TopBar("Ny ticket", onBack = back) }) { padding ->
        when (val s = options.state) {
            is Load.Loading -> Box(Modifier.fillMaxSize().padding(padding), contentAlignment = Alignment.Center) { CircularProgressIndicator() }
            is Load.Err -> ErrorView(s.message, Modifier.padding(padding)) { options.reload() }
            is Load.Ok -> {
                val departments = s.value.a("departments").map { it.obj() }
                val servers = s.value.a("servers").map { it.obj() }
                LaunchedEffect(departments) { if (department == null) department = departments.firstOrNull()?.str("key") }
                Column(Modifier.fillMaxSize().padding(padding).imePadding().verticalScroll(rememberScrollState()).padding(16.dp), verticalArrangement = Arrangement.spacedBy(14.dp)) {
                    Picker("Afdeling", departments.firstOrNull { it.str("key") == department }?.str("name") ?: "Vælg", departments.map { it.str("key") to it.str("name") }) { department = it }
                    Picker("Prioritet", statusLabel(priority), listOf("low", "normal", "high", "urgent").map { it to statusLabel(it) }) { priority = it }
                    if (servers.isNotEmpty()) Picker(
                        "Server (valgfri)", servers.firstOrNull { it.int("id") == serverId }?.str("name") ?: "Ingen",
                        listOf("" to "Ingen") + servers.map { (it.int("id") ?: 0).toString() to it.str("name") },
                    ) { serverId = it.toIntOrNull() }
                    OutlinedTextField(subject, { subject = it.take(160) }, label = { Text("Emne") }, singleLine = true, modifier = Modifier.fillMaxWidth(), shape = RoundedCornerShape(14.dp))
                    OutlinedTextField(message, { message = it.take(20000) }, label = { Text("Beskriv dit problem") }, minLines = 6, modifier = Modifier.fillMaxWidth(), shape = RoundedCornerShape(14.dp))
                    if (error != null) Text(error!!, color = NN.Bad)
                    Button(
                        onClick = {
                            busy = true; error = null
                            scope.launch {
                                try {
                                    val r = app.api.post("/api/mobile/client/tickets", Api.body(
                                        "subject" to subject.trim(), "message" to message.trim(), "department" to department,
                                        "priority" to priority, "server_id" to serverId,
                                    ))
                                    created(r.o("data").int("id") ?: 0)
                                } catch (e: Exception) { error = e.message } finally { busy = false }
                            }
                        },
                        enabled = !busy && department != null && subject.isNotBlank() && message.trim().length >= 10,
                        modifier = Modifier.fillMaxWidth().height(50.dp), shape = RoundedCornerShape(14.dp),
                    ) { if (busy) CircularProgressIndicator(Modifier.size(20.dp), strokeWidth = 2.dp) else Text("Send til support") }
                    if (message.isNotEmpty() && message.trim().length < 10) Text("Skriv mindst 10 tegn.", color = NN.Dim, fontSize = 12.sp)
                }
            }
        }
    }
}

@OptIn(ExperimentalMaterial3Api::class)
@Composable
fun Picker(label: String, value: String, options: List<Pair<String, String>>, onPick: (String) -> Unit) {
    var open by remember { mutableStateOf(false) }
    ExposedDropdownMenuBox(expanded = open, onExpandedChange = { open = it }) {
        OutlinedTextField(
            value = value, onValueChange = {}, readOnly = true, label = { Text(label) },
            trailingIcon = { ExposedDropdownMenuDefaults.TrailingIcon(open) },
            modifier = Modifier.fillMaxWidth().menuAnchor(MenuAnchorType.PrimaryNotEditable), shape = RoundedCornerShape(14.dp),
        )
        ExposedDropdownMenu(expanded = open, onDismissRequest = { open = false }) {
            options.forEach { (key, name) -> DropdownMenuItem(text = { Text(name) }, onClick = { open = false; onPick(key) }) }
        }
    }
}
