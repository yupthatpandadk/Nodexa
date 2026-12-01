package org.nordicnode.app.ui.admin

import androidx.compose.foundation.horizontalScroll
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.rememberScrollState
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.Spacer
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.height
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.layout.width
import androidx.compose.foundation.lazy.items
import androidx.compose.foundation.shape.CircleShape
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.automirrored.filled.ReceiptLong
import androidx.compose.material.icons.filled.Dns
import androidx.compose.material.icons.filled.Group
import androidx.compose.material.icons.filled.Payments
import androidx.compose.material.icons.filled.ShoppingCart
import androidx.compose.material.icons.filled.SportsEsports
import androidx.compose.material.icons.filled.Storage
import androidx.compose.material.icons.filled.SupportAgent
import androidx.compose.material3.CircularProgressIndicator
import androidx.compose.material3.DropdownMenu
import androidx.compose.material3.DropdownMenuItem
import androidx.compose.material3.FilterChip
import androidx.compose.material3.Icon
import androidx.compose.material3.IconButton
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.Scaffold
import androidx.compose.material3.SnackbarHost
import androidx.compose.material3.SnackbarHostState
import androidx.compose.material3.Switch
import androidx.compose.material3.Text
import androidx.compose.material.icons.filled.MoreVert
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
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.text.style.TextOverflow
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp
import coil.compose.AsyncImage
import kotlinx.coroutines.delay
import kotlinx.coroutines.launch
import kotlinx.serialization.json.JsonObject
import org.nordicnode.app.data.Api
import org.nordicnode.app.data.AppState
import org.nordicnode.app.data.a
import org.nordicnode.app.data.bool
import org.nordicnode.app.data.date
import org.nordicnode.app.data.dbl
import org.nordicnode.app.data.has
import org.nordicnode.app.data.int
import org.nordicnode.app.data.long
import org.nordicnode.app.data.mib
import org.nordicnode.app.data.money
import org.nordicnode.app.data.o
import org.nordicnode.app.data.obj
import org.nordicnode.app.data.s
import org.nordicnode.app.data.statusLabel
import org.nordicnode.app.data.str
import org.nordicnode.app.ui.Card
import org.nordicnode.app.ui.ConfirmDialog
import org.nordicnode.app.ui.EmptyState
import org.nordicnode.app.ui.ErrorView
import org.nordicnode.app.ui.ListRow
import org.nordicnode.app.ui.Load
import org.nordicnode.app.ui.LoadList
import org.nordicnode.app.ui.Meter
import org.nordicnode.app.ui.Pill
import org.nordicnode.app.ui.SearchField
import org.nordicnode.app.ui.SectionTitle
import org.nordicnode.app.ui.StatTile
import org.nordicnode.app.ui.TopBar
import org.nordicnode.app.ui.client.Picker
import org.nordicnode.app.ui.client.ReplyBar
import org.nordicnode.app.ui.client.TicketRow
import org.nordicnode.app.ui.client.TicketThread
import org.nordicnode.app.ui.rememberLoader
import org.nordicnode.app.ui.statusColor
import org.nordicnode.app.ui.theme.NN

@Composable
fun AdminHomeScreen(app: AppState, go: (String) -> Unit) {
    val p = app.profile
    val loader = rememberLoader { app.api.get("/api/mobile/admin/overview").o("data") }
    Scaffold(containerColor = NN.Bg, topBar = { TopBar("Admin") }) { padding ->
        LoadList(loader, padding) { d ->
            val revenue = d.o("revenue")
            val unpaid = d.o("unpaid")
            val servers = d.o("servers")
            val customers = d.o("customers")
            if (d.has("revenue") || d.has("unpaid")) item {
                Row(horizontalArrangement = Arrangement.spacedBy(12.dp)) {
                    if (d.has("revenue")) StatTile(
                        "Omsætning", money(revenue.dbl("month") ?: 0.0), Icons.Default.Payments, Modifier.weight(1f),
                        hint = revenue.dbl("change")?.let { String.format("%+.0f %% ift. sidste måned", it) } ?: "Denne måned",
                    )
                    if (d.has("unpaid")) StatTile("Ubetalt", money(unpaid.dbl("amount") ?: 0.0), Icons.AutoMirrored.Filled.ReceiptLong, Modifier.weight(1f),
                        hint = "${unpaid.int("count") ?: 0} fakturaer · ${unpaid.int("overdue") ?: 0} forfaldne", tint = if ((unpaid.int("overdue") ?: 0) > 0) NN.Bad else NN.Accent)
                }
            }
            item {
                Row(horizontalArrangement = Arrangement.spacedBy(12.dp)) {
                    if (d.has("servers")) StatTile("Servere", "${servers.int("total") ?: 0}", Icons.Default.SportsEsports, Modifier.weight(1f),
                        hint = "${servers.int("suspended") ?: 0} suspenderet") { go("admin/servers") }
                    if (d.has("customers")) StatTile("Kunder", "${customers.int("total") ?: 0}", Icons.Default.Group, Modifier.weight(1f),
                        hint = "+${customers.int("new") ?: 0} seneste 30 dage") { go("admin/users") }
                }
            }
            if (d.has("open_tickets") || d.has("pending_orders")) item {
                Row(horizontalArrangement = Arrangement.spacedBy(12.dp)) {
                    if (d.has("open_tickets")) StatTile("Åbne tickets", "${d.int("open_tickets") ?: 0}", Icons.Default.SupportAgent, Modifier.weight(1f),
                        tint = if ((d.int("open_tickets") ?: 0) > 0) NN.Warn else NN.Accent) { go("admin/tickets") }
                    if (d.has("pending_orders")) StatTile("Ordrer", "${d.int("pending_orders") ?: 0}", Icons.Default.ShoppingCart, Modifier.weight(1f),
                        hint = "${d.int("undelivered_orders") ?: 0} ikke leveret")
                }
            }
            item { SectionTitle("Administrér") }
            if (p?.can("servers") == true) item { ListRow("Servere", "Søg, åbn og suspendér", Icons.Default.SportsEsports) { go("admin/servers") } }
            if (p?.can("users") == true) item { ListRow("Brugere", "Alle kunder og admins", Icons.Default.Group) { go("admin/users") } }
            if (p?.can("nodes") == true) item { ListRow("Noder", "Kapacitet og status", Icons.Default.Dns) { go("admin/nodes") } }
            if (p?.can("tickets") == true) item { ListRow("Support-tickets", "Besvar kunder", Icons.Default.SupportAgent) { go("admin/tickets") } }
            val nodes = d.a("nodes").map { it.obj() }
            if (nodes.isNotEmpty()) {
                item { SectionTitle("Nodekapacitet") }
                items(nodes) { n ->
                    Meter(n.str("name") + if (n.bool("maintenance")) " · vedligehold" else "", "${n.int("servers") ?: 0} servere · ${n.int("percent") ?: 0} % RAM", (n.int("percent") ?: 0) / 100f)
                }
            }
        }
    }
}

@Composable
private fun SearchList(
    app: AppState,
    path: String,
    title: String,
    placeholder: String,
    back: () -> Unit,
    row: @Composable (JsonObject, reload: () -> Unit, toast: (String) -> Unit) -> Unit,
) {
    val scope = rememberCoroutineScope()
    val snackbar = remember { SnackbarHostState() }
    var query by remember { mutableStateOf("") }
    var debounced by remember { mutableStateOf("") }
    LaunchedEffect(query) { delay(350); debounced = query }
    val loader = rememberLoader(debounced) { app.api.get(path, mapOf("q" to debounced.ifBlank { null })) }
    Scaffold(containerColor = NN.Bg, topBar = { TopBar(title, onBack = back) }, snackbarHost = { SnackbarHost(snackbar) }) { padding ->
        Column(Modifier.fillMaxSize().padding(padding)) {
            Box(Modifier.padding(horizontal = 16.dp, vertical = 8.dp)) { SearchField(query, { query = it }, placeholder) }
            LoadList(loader) { r ->
                val list = r.a("data").map { it.obj() }
                if (list.isEmpty()) item { EmptyState(Icons.Default.Storage, "Intet fundet.") }
                items(list) { row(it, { loader.reload(silent = true) }, { msg -> scope.launch { snackbar.showSnackbar(msg) } }) }
                val total = r.o("meta").int("total") ?: 0
                if (total > list.size) item { Text("Viser ${list.size} af $total. Søg for at finde flere.", color = NN.Dim, fontSize = 12.sp) }
            }
        }
    }
}

@Composable
fun AdminServersScreen(app: AppState, back: () -> Unit, openServer: (String) -> Unit) {
    val scope = rememberCoroutineScope()
    val canManage = app.profile?.can("servers", "manage") == true
    var confirm by remember { mutableStateOf<Triple<JsonObject, () -> Unit, (String) -> Unit>?>(null) }
    SearchList(app, "/api/mobile/admin/servers", "Servere", "Søg på navn, id eller ejer", back) { s, reload, toast ->
        var menu by remember { mutableStateOf(false) }
        val suspended = s.bool("suspended")
        val status = if (suspended) "suspended" else s.s("status") ?: "active"
        ListRow(
            title = s.str("name"),
            subtitle = listOfNotNull(s.o("owner").s("username"), s.s("node"), s.s("address")).joinToString(" · ") +
                "\n" + mib(s.o("limits").long("memory") ?: 0) + " RAM · " + mib(s.o("limits").long("disk") ?: 0) + " disk",
            icon = Icons.Default.SportsEsports, tint = statusColor(status),
            trailing = {
                Row(verticalAlignment = Alignment.CenterVertically) {
                    if (suspended || s.s("status") != null) Pill(if (suspended) "Suspenderet" else statusLabel(status), statusColor(status))
                    Box {
                        IconButton(onClick = { menu = true }) { Icon(Icons.Default.MoreVert, "Mere", tint = NN.Dim) }
                        DropdownMenu(menu, { menu = false }) {
                            DropdownMenuItem(text = { Text("Åbn serverpanel") }, onClick = { menu = false; openServer(s.str("identifier")) })
                            if (canManage) DropdownMenuItem(
                                text = { Text(if (suspended) "Ophæv suspendering" else "Suspendér", color = if (suspended) NN.Good else NN.Bad) },
                                onClick = { menu = false; confirm = Triple(s, reload, toast) },
                            )
                        }
                    }
                }
            },
            onClick = { openServer(s.str("identifier")) },
        )
    }
    confirm?.let { (s, reload, toast) ->
        val suspended = s.bool("suspended")
        ConfirmDialog(
            if (suspended) "Ophæv suspendering?" else "Suspendér ${s.str("name")}?",
            if (suspended) "Ejeren får adgang til serveren igen." else "Serveren stoppes, og ejeren mister adgangen, indtil du ophæver det.",
            if (suspended) "Ophæv" else "Suspendér", danger = !suspended, onDismiss = { confirm = null },
        ) {
            scope.launch {
                try {
                    app.api.post("/api/mobile/admin/servers/${s.int("id")}/suspension", Api.body("action" to if (suspended) "unsuspend" else "suspend"))
                    toast(if (suspended) "Suspenderingen er ophævet." else "Serveren er suspenderet.")
                    reload()
                } catch (e: Exception) { toast(e.message ?: "Det lykkedes ikke.") }
            }
        }
    }
}

@Composable
fun AdminUsersScreen(app: AppState, back: () -> Unit) {
    SearchList(app, "/api/mobile/admin/users", "Brugere", "Søg på navn, brugernavn eller e-mail", back) { u, _, _ ->
        Card {
            Row(verticalAlignment = Alignment.CenterVertically) {
                AsyncImage(model = u.str("avatar"), contentDescription = null, modifier = Modifier.size(40.dp).clip(CircleShape))
                Spacer(Modifier.width(12.dp))
                Column(Modifier.weight(1f)) {
                    Text(u.str("name").ifBlank { u.str("username") }, fontWeight = FontWeight.SemiBold, maxLines = 1, overflow = TextOverflow.Ellipsis)
                    Text(u.str("email"), color = NN.Muted, fontSize = 13.sp, maxLines = 1, overflow = TextOverflow.Ellipsis)
                    Text("@${u.str("username")} · ${u.int("servers") ?: 0} servere · siden ${date(u.s("created_at"))}", color = NN.Dim, fontSize = 12.sp)
                }
                Column(horizontalAlignment = Alignment.End, verticalArrangement = Arrangement.spacedBy(4.dp)) {
                    if (u.bool("root_admin")) Pill("Admin", NN.Accent)
                    if (!u.bool("two_factor")) Pill("Ingen 2FA", NN.Dim)
                }
            }
        }
    }
}

@Composable
fun AdminNodesScreen(app: AppState, back: () -> Unit) {
    val loader = rememberLoader { app.api.get("/api/mobile/admin/nodes").a("data").map { it.obj() } }
    Scaffold(containerColor = NN.Bg, topBar = { TopBar("Noder", onBack = back) }) { padding ->
        LoadList(loader, padding) { nodes ->
            if (nodes.isEmpty()) item { EmptyState(Icons.Default.Dns, "Ingen noder.") }
            items(nodes) { n ->
                Card {
                    Row(verticalAlignment = Alignment.CenterVertically) {
                        Column(Modifier.weight(1f)) {
                            Text(n.str("name"), fontWeight = FontWeight.SemiBold)
                            Text(listOfNotNull(n.o("location").s("short"), n.s("fqdn")).joinToString(" · "), color = NN.Muted, fontSize = 13.sp)
                        }
                        if (n.bool("maintenance")) Pill("Vedligehold", NN.Warn) else Pill("${n.int("servers") ?: 0} servere", NN.Good)
                    }
                    Spacer(Modifier.height(12.dp))
                    Row(horizontalArrangement = Arrangement.spacedBy(10.dp)) {
                        val mem = n.o("memory"); val disk = n.o("disk")
                        Meter("RAM", "${mib(mem.long("used") ?: 0)} / ${mib(mem.long("total") ?: 0)}", (mem.int("percent") ?: 0) / 100f, Modifier.weight(1f))
                        Meter("Disk", "${mib(disk.long("used") ?: 0)} / ${mib(disk.long("total") ?: 0)}", (disk.int("percent") ?: 0) / 100f, Modifier.weight(1f))
                    }
                }
            }
        }
    }
}

@Composable
fun AdminTicketsScreen(app: AppState, back: () -> Unit, open: (Int) -> Unit) {
    var filter by remember { mutableStateOf("active") }
    val loader = rememberLoader(filter) { app.api.get("/api/mobile/admin/tickets", mapOf("status" to filter)).a("data").map { it.obj() } }
    val filters = listOf("active" to "Aktive", "customer_reply" to "Afventer os", "open" to "Nye", "closed" to "Lukkede")
    Scaffold(containerColor = NN.Bg, topBar = { TopBar("Support-tickets", onBack = back) }) { padding ->
        Column(Modifier.fillMaxSize().padding(padding)) {
            Row(Modifier.fillMaxWidth().horizontalScroll(rememberScrollState()).padding(horizontal = 16.dp), horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                filters.forEach { (key, label) -> FilterChip(selected = filter == key, onClick = { filter = key }, label = { Text(label) }) }
            }
            LoadList(loader) { list ->
                if (list.isEmpty()) item { EmptyState(Icons.Default.SupportAgent, "Ingen tickets her.") }
                items(list) { t -> TicketRow(t, customer = t.o("customer").s("username")) { open(t.int("id") ?: 0) } }
            }
        }
    }
}

@Composable
fun AdminTicketScreen(app: AppState, id: Int, back: () -> Unit) {
    val snackbar = remember { SnackbarHostState() }
    val loader = rememberLoader(id) { app.api.get("/api/mobile/admin/tickets/$id").o("data") }
    val canManage = app.profile?.can("tickets", "manage") == true
    var status by remember { mutableStateOf("answered") }
    var internal by remember { mutableStateOf(false) }
    Scaffold(containerColor = NN.Bg, topBar = { TopBar("Ticket", onBack = back) }, snackbarHost = { SnackbarHost(snackbar) }) { padding ->
        when (val s = loader.state) {
            is Load.Loading -> Box(Modifier.fillMaxSize().padding(padding), contentAlignment = Alignment.Center) { CircularProgressIndicator() }
            is Load.Err -> ErrorView(s.message, Modifier.padding(padding)) { loader.reload() }
            is Load.Ok -> TicketThread(s.value, staffView = true, padding = padding) {
                if (canManage) ReplyBar(enabled = true, onSend = { msg ->
                    try {
                        app.api.post("/api/mobile/admin/tickets/$id/reply", Api.body("message" to msg, "status" to status, "internal" to internal))
                        internal = false
                        loader.reload(silent = true)
                    } catch (e: Exception) { snackbar.showSnackbar(e.message ?: "Svaret kunne ikke sendes.") }
                }) {
                    Row(verticalAlignment = Alignment.CenterVertically, modifier = Modifier.padding(bottom = 8.dp)) {
                        Box(Modifier.weight(1f)) {
                            Picker("Status efter svar", statusLabel(status), listOf("answered", "waiting_customer", "open", "closed").map { it to statusLabel(it) }) { status = it }
                        }
                        Spacer(Modifier.width(12.dp))
                        Column(horizontalAlignment = Alignment.CenterHorizontally) {
                            Text("Intern", color = NN.Muted, style = MaterialTheme.typography.labelSmall)
                            Switch(checked = internal, onCheckedChange = { internal = it })
                        }
                    }
                }
            }
        }
    }
}
