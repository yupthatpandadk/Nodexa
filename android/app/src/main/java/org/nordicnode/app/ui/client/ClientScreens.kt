package org.nordicnode.app.ui.client

import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.Spacer
import androidx.compose.foundation.layout.height
import androidx.compose.foundation.layout.width
import androidx.compose.foundation.lazy.items
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.automirrored.filled.ReceiptLong
import androidx.compose.material.icons.filled.AccountBalanceWallet
import androidx.compose.material.icons.filled.Cloud
import androidx.compose.material.icons.filled.DoneAll
import androidx.compose.material.icons.filled.Inventory2
import androidx.compose.material.icons.filled.Notifications
import androidx.compose.material.icons.filled.Security
import androidx.compose.material.icons.filled.SportsEsports
import androidx.compose.material.icons.filled.SupportAgent
import androidx.compose.material3.IconButton
import androidx.compose.material3.Icon
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.Scaffold
import androidx.compose.material3.Text
import androidx.compose.runtime.Composable
import androidx.compose.runtime.rememberCoroutineScope
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.platform.LocalUriHandler
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp
import kotlinx.coroutines.launch
import kotlinx.serialization.json.JsonObject
import org.nordicnode.app.data.Api
import org.nordicnode.app.data.AppState
import org.nordicnode.app.data.a
import org.nordicnode.app.data.bool
import org.nordicnode.app.data.date
import org.nordicnode.app.data.dateTime
import org.nordicnode.app.data.dbl
import org.nordicnode.app.data.int
import org.nordicnode.app.data.money
import org.nordicnode.app.data.o
import org.nordicnode.app.data.obj
import org.nordicnode.app.data.s
import org.nordicnode.app.data.statusLabel
import org.nordicnode.app.data.str
import org.nordicnode.app.ui.Card
import org.nordicnode.app.ui.EmptyState
import org.nordicnode.app.ui.IconBadge
import org.nordicnode.app.ui.ListRow
import org.nordicnode.app.ui.LoadList
import org.nordicnode.app.ui.Pill
import org.nordicnode.app.ui.SectionTitle
import org.nordicnode.app.ui.StatTile
import org.nordicnode.app.ui.TopBar
import org.nordicnode.app.ui.rememberLoader
import org.nordicnode.app.ui.statusColor
import org.nordicnode.app.ui.theme.NN

@Composable
fun ClientHomeScreen(app: AppState, go: (String) -> Unit) {
    val uri = LocalUriHandler.current
    val loader = rememberLoader { app.api.get("/api/mobile/client/overview").o("data") }
    Scaffold(containerColor = NN.Bg, topBar = { TopBar("Kundeområde") }) { padding ->
        LoadList(loader, padding) { d ->
            val wallet = d.o("wallet")
            val unpaid = d.o("unpaid_invoices")
            item {
                Text("Hej ${app.profile?.name?.ifBlank { null } ?: app.profile?.username ?: ""}", style = MaterialTheme.typography.headlineMedium)
                Text("Her er et overblik over din konto.", color = NN.Muted)
            }
            if (!d.bool("two_factor")) item {
                ListRow("Slå totrinsbekræftelse til", "Beskyt din konto med 2FA på hjemmesiden.", Icons.Default.Security, NN.Warn) {
                    uri.openUri("${app.api.baseUrl}/account")
                }
            }
            item {
                Row(horizontalArrangement = Arrangement.spacedBy(12.dp)) {
                    StatTile("Wallet", money(wallet.dbl("balance") ?: 0.0, wallet.str("currency", "DKK")), Icons.Default.AccountBalanceWallet, Modifier.weight(1f)) { go("client/wallet") }
                    StatTile(
                        "Ubetalt", if ((unpaid.int("count") ?: 0) == 0) "Intet" else money(unpaid.dbl("amount") ?: 0.0),
                        Icons.AutoMirrored.Filled.ReceiptLong, Modifier.weight(1f),
                        hint = "${unpaid.int("count") ?: 0} fakturaer", tint = if ((unpaid.int("count") ?: 0) > 0) NN.Warn else NN.Accent,
                    ) { go("client/invoices") }
                }
            }
            item {
                Row(horizontalArrangement = Arrangement.spacedBy(12.dp)) {
                    StatTile("Servere", "${d.int("servers") ?: 0}", Icons.Default.SportsEsports, Modifier.weight(1f)) { go("client/services") }
                    StatTile("VPS", "${d.int("vps") ?: 0}", Icons.Default.Cloud, Modifier.weight(1f)) { go("client/services") }
                }
            }
            item { SectionTitle("Konto") }
            item { ListRow("Support", "${d.int("open_tickets") ?: 0} åbne tickets", Icons.Default.SupportAgent) { go("client/tickets") } }
            item { ListRow("Notifikationer", "${d.int("unread_notifications") ?: 0} ulæste", Icons.Default.Notifications) { go("client/notifications") } }
            item { ListRow("Tjenester og abonnementer", "Servere, VPS og fornyelser", Icons.Default.Inventory2) { go("client/services") } }
            item { ListRow("Fakturaer", "Alle dine fakturaer", Icons.AutoMirrored.Filled.ReceiptLong) { go("client/invoices") } }
        }
    }
}

@Composable
fun WalletScreen(app: AppState, back: () -> Unit) {
    val uri = LocalUriHandler.current
    val loader = rememberLoader { app.api.get("/api/mobile/client/wallet").o("data") }
    Scaffold(containerColor = NN.Bg, topBar = { TopBar("Wallet", onBack = back) }) { padding ->
        LoadList(loader, padding) { d ->
            val w = d.o("wallet")
            item {
                Card {
                    Text("Saldo", color = NN.Muted, style = MaterialTheme.typography.labelSmall)
                    Text(money(w.dbl("balance") ?: 0.0, w.str("currency", "DKK")), style = MaterialTheme.typography.headlineMedium)
                    Spacer(Modifier.height(8.dp))
                    androidx.compose.material3.OutlinedButton(onClick = { uri.openUri("${app.api.baseUrl}/client/wallet") }) { Text("Indsæt penge på hjemmesiden") }
                }
            }
            item { SectionTitle("Seneste bevægelser") }
            val rows = d.a("transactions").map { it.obj() }
            if (rows.isEmpty()) item { EmptyState(Icons.Default.AccountBalanceWallet, "Ingen bevægelser endnu.") }
            items(rows) { t ->
                val amount = t.dbl("amount") ?: 0.0
                Card {
                    Row(verticalAlignment = Alignment.CenterVertically) {
                        Column(Modifier.weight(1f)) {
                            Text(t.s("description") ?: statusLabel(t.str("type")), fontWeight = FontWeight.Medium, maxLines = 2)
                            Text(dateTime(t.s("created_at")), color = NN.Dim, fontSize = 12.sp)
                        }
                        Text((if (amount > 0) "+" else "") + money(amount, t.str("currency", "DKK")), color = if (amount >= 0) NN.Good else NN.Text, fontWeight = FontWeight.SemiBold)
                    }
                }
            }
        }
    }
}

@Composable
fun InvoicesScreen(app: AppState, back: () -> Unit) {
    val uri = LocalUriHandler.current
    val loader = rememberLoader { app.api.get("/api/mobile/client/invoices").a("data").map { it.obj() } }
    Scaffold(containerColor = NN.Bg, topBar = { TopBar("Fakturaer", onBack = back) }) { padding ->
        LoadList(loader, padding) { list ->
            if (list.isEmpty()) item { EmptyState(Icons.AutoMirrored.Filled.ReceiptLong, "Du har ingen fakturaer.") }
            items(list) { i ->
                val status = i.str("status")
                ListRow(
                    title = i.str("number"),
                    subtitle = money(i.dbl("total") ?: 0.0, i.str("currency", "DKK")) + " · " +
                        (if (status == "paid") "Betalt ${date(i.s("paid_at"))}" else "Forfalder ${date(i.s("due_at"))}"),
                    icon = Icons.AutoMirrored.Filled.ReceiptLong, tint = statusColor(status),
                    trailing = { Pill(statusLabel(status), statusColor(status)) },
                    onClick = { uri.openUri(i.str("url", "${app.api.baseUrl}/client/billing")) },
                )
            }
        }
    }
}

@Composable
fun ServicesScreen(app: AppState, back: () -> Unit, openServer: (String) -> Unit) {
    val uri = LocalUriHandler.current
    val loader = rememberLoader { app.api.get("/api/mobile/client/services").o("data") }
    Scaffold(containerColor = NN.Bg, topBar = { TopBar("Tjenester", onBack = back) }) { padding ->
        LoadList(loader, padding) { d ->
            val subs = d.a("subscriptions").map { it.obj() }.filter { isActiveService(it) }
            val vps = d.a("vps").map { it.obj() }.filter { isActiveService(it) }
            item { SectionTitle("Abonnementer") }
            if (subs.isEmpty()) item { EmptyState(Icons.Default.Inventory2, "Ingen aktive abonnementer.") }
            items(subs) { s -> SubscriptionRow(s, openServer) }
            item { SectionTitle("VPS") }
            if (vps.isEmpty()) item { EmptyState(Icons.Default.Cloud, "Ingen aktive VPS'er.") }
            items(vps) { v -> VpsRow(v) { uri.openUri(v.str("url")) } }
        }
    }
}

/** Cancelled, terminated and expired services are hidden in the app; the website keeps the history. */
private val INACTIVE = setOf("cancelled", "canceled", "terminated", "expired", "ended", "deleted", "failed")

fun isActiveService(item: JsonObject): Boolean {
    if (item.str("status").lowercase() in INACTIVE) return false
    val ends = item.s("cancel_at") ?: return true
    return runCatching { java.time.OffsetDateTime.parse(ends).isAfter(java.time.OffsetDateTime.now()) }.getOrDefault(true)
}

@Composable
fun VpsRow(v: JsonObject, onClick: () -> Unit) {
    val status = v.str("status")
    ListRow(
        title = v.str("hostname"),
        subtitle = listOfNotNull(
            v.s("product"),
            v.int("vcpu")?.let { "$it vCPU" },
            v.int("memory_mb")?.let { "${it / 1024} GB RAM" },
        ).joinToString(" · "),
        icon = Icons.Default.Cloud, tint = statusColor(status),
        trailing = { Pill(statusLabel(status), statusColor(status)) },
        onClick = onClick,
    )
}

@Composable
private fun SubscriptionRow(s: JsonObject, openServer: (String) -> Unit) {
    val status = s.str("status")
    val server = s.o("server")
    val cancelAt = s.s("cancel_at")
    ListRow(
        title = server.s("name") ?: "Abonnement #${s.int("id")}",
        subtitle = money(s.dbl("amount") ?: 0.0, s.str("currency", "DKK")) + (if (s.str("interval") == "monthly") "/md" else "") + " · " +
            (if (cancelAt != null) "Ophører ${date(cancelAt)}" else "Fornyes ${date(s.s("next_invoice_at"))}"),
        icon = Icons.Default.SportsEsports, tint = statusColor(status),
        trailing = { Pill(if (cancelAt != null) "Opsagt" else statusLabel(status), if (cancelAt != null) NN.Warn else statusColor(status)) },
        onClick = server.s("identifier")?.let { id -> { openServer(id) } },
    )
}

@Composable
fun NotificationsScreen(app: AppState, back: () -> Unit) {
    val scope = rememberCoroutineScope()
    val uri = LocalUriHandler.current
    val loader = rememberLoader { app.api.get("/api/mobile/client/notifications").a("data").map { it.obj() } }
    Scaffold(
        containerColor = NN.Bg,
        topBar = {
            TopBar("Notifikationer", onBack = back) {
                IconButton(onClick = {
                    scope.launch { runCatching { app.api.post("/api/mobile/client/notifications/read") }; loader.reload(silent = true) }
                }) { Icon(Icons.Default.DoneAll, "Markér alle som læst") }
            }
        },
    ) { padding ->
        LoadList(loader, padding) { list ->
            if (list.isEmpty()) item { EmptyState(Icons.Default.Notifications, "Ingen notifikationer.") }
            items(list) { n ->
                val read = n.bool("read")
                Card(onClick = {
                    scope.launch { runCatching { app.api.post("/api/mobile/client/notifications/read", Api.body("id" to n.int("id"))) }; loader.reload(silent = true) }
                    n.s("url")?.takeIf { it.isNotBlank() }?.let { url -> uri.openUri(if (url.startsWith("http")) url else app.api.baseUrl + url) }
                }) {
                    Row(verticalAlignment = Alignment.Top) {
                        IconBadge(Icons.Default.Notifications, if (read) NN.Dim else NN.Accent, size = 36)
                        Spacer(Modifier.width(12.dp))
                        Column(Modifier.weight(1f)) {
                            Text(n.str("title"), fontWeight = if (read) FontWeight.Normal else FontWeight.SemiBold)
                            Text(n.str("message"), color = NN.Muted, fontSize = 13.sp, maxLines = 4)
                            Text(dateTime(n.s("created_at")), color = NN.Dim, fontSize = 12.sp)
                        }
                    }
                }
            }
        }
    }
}
