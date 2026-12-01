package org.nordicnode.app.ui

import androidx.compose.animation.fadeIn
import androidx.compose.animation.fadeOut
import androidx.compose.foundation.layout.padding
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.filled.AdminPanelSettings
import androidx.compose.material.icons.filled.Dns
import androidx.compose.material.icons.filled.Home
import androidx.compose.material.icons.filled.Person
import androidx.compose.material3.Icon
import androidx.compose.material3.NavigationBar
import androidx.compose.material3.NavigationBarItem
import androidx.compose.material3.NavigationBarItemDefaults
import androidx.compose.material3.Scaffold
import androidx.compose.material3.Text
import androidx.compose.runtime.Composable
import androidx.compose.runtime.LaunchedEffect
import androidx.compose.runtime.getValue
import androidx.compose.ui.Modifier
import androidx.compose.ui.unit.sp
import androidx.compose.ui.graphics.vector.ImageVector
import androidx.navigation.NavGraph.Companion.findStartDestination
import androidx.navigation.NavHostController
import androidx.navigation.compose.NavHost
import androidx.navigation.compose.composable
import androidx.navigation.compose.currentBackStackEntryAsState
import androidx.navigation.compose.rememberNavController
import org.nordicnode.app.data.AppState
import org.nordicnode.app.data.o
import org.nordicnode.app.ui.admin.AdminHomeScreen
import org.nordicnode.app.ui.admin.AdminNodesScreen
import org.nordicnode.app.ui.admin.AdminServersScreen
import org.nordicnode.app.ui.admin.AdminTicketScreen
import org.nordicnode.app.ui.admin.AdminTicketsScreen
import org.nordicnode.app.ui.admin.AdminUsersScreen
import org.nordicnode.app.ui.client.ClientHomeScreen
import org.nordicnode.app.ui.client.InvoicesScreen
import org.nordicnode.app.ui.client.NewTicketScreen
import org.nordicnode.app.ui.client.NotificationsScreen
import org.nordicnode.app.ui.client.ServicesScreen
import org.nordicnode.app.ui.client.TicketScreen
import org.nordicnode.app.ui.client.TicketsScreen
import org.nordicnode.app.ui.client.WalletScreen
import org.nordicnode.app.ui.servers.ServerScreen
import org.nordicnode.app.ui.servers.ServersScreen
import org.nordicnode.app.ui.theme.NN

private data class Tab(val route: String, val label: String, val icon: ImageVector)

@Composable
fun AppRoot(app: AppState) {
    val profile = app.profile
    if (profile == null || !app.signedIn) {
        LoginScreen(app)
        return
    }

    val context = androidx.compose.ui.platform.LocalContext.current
    // Refresh permissions in the background so role changes on the website apply.
    LaunchedEffect(profile.id) {
        runCatching { app.api.get("/api/mobile/me").o("data") }.getOrNull()?.takeIf { it.isNotEmpty() }?.let { app.updateProfile(it) }
        org.nordicnode.app.data.PushConnectionService.sync(context)
    }

    val nav = rememberNavController()

    // Ask for permission to show phone notifications (Android 13+), once per install.
    val permission = androidx.activity.compose.rememberLauncherForActivityResult(
        androidx.activity.result.contract.ActivityResultContracts.RequestPermission(),
    ) { }
    LaunchedEffect(profile.id) {
        if (android.os.Build.VERSION.SDK_INT >= 33 && !app.session.askedNotificationPermission) {
            app.session.askedNotificationPermission = true
            permission.launch(android.Manifest.permission.POST_NOTIFICATIONS)
        }
    }

    // Open the screen a tapped notification points to.
    LaunchedEffect(app.pendingRoute) {
        val route = app.pendingRoute ?: return@LaunchedEffect
        app.pendingRoute = null
        runCatching { nav.navigate(route) }
    }
    val tabs = buildList {
        add(Tab("servers", "Servere", Icons.Default.Dns))
        add(Tab("client", "Kunde", Icons.Default.Home))
        if (profile.admin) add(Tab("admin", "Admin", Icons.Default.AdminPanelSettings))
        add(Tab("account", "Konto", Icons.Default.Person))
    }
    val entry by nav.currentBackStackEntryAsState()
    val current = entry?.destination?.route

    Scaffold(
        containerColor = NN.Bg,
        bottomBar = {
            if (tabs.any { it.route == current }) {
                NavigationBar(containerColor = NN.Surface) {
                    tabs.forEach { tab ->
                        NavigationBarItem(
                            selected = current == tab.route,
                            onClick = { nav.navigateTab(tab.route) },
                            icon = { Icon(tab.icon, null) },
                            label = {
                                Text(
                                    tab.label,
                                    maxLines = 1,
                                    softWrap = false,
                                    overflow = androidx.compose.ui.text.style.TextOverflow.Ellipsis,
                                    fontSize = 12.sp,
                                    letterSpacing = 0.sp,
                                )
                            },
                            colors = NavigationBarItemDefaults.colors(indicatorColor = NN.Accent.copy(alpha = 0.18f), selectedIconColor = NN.Accent, selectedTextColor = NN.Accent),
                        )
                    }
                }
            }
        },
    ) { padding ->
        NavHost(
            navController = nav,
            startDestination = "servers",
            modifier = Modifier.padding(bottom = padding.calculateBottomPadding()),
            enterTransition = { fadeIn() },
            exitTransition = { fadeOut() },
        ) {
            composable("servers") { ServersScreen(app, open = { nav.navigate("server/$it") }) }
            composable("server/{id}") { ServerScreen(app, it.arguments?.getString("id").orEmpty(), back = { nav.popBackStack() }) }

            composable("client") { ClientHomeScreen(app, go = { r -> nav.navigate(r) }) }
            composable("client/wallet") { WalletScreen(app, back = { nav.popBackStack() }) }
            composable("client/invoices") { InvoicesScreen(app, back = { nav.popBackStack() }) }
            composable("client/services") { ServicesScreen(app, back = { nav.popBackStack() }, openServer = { nav.navigate("server/$it") }) }
            composable("client/notifications") { NotificationsScreen(app, back = { nav.popBackStack() }) }
            composable("client/tickets") { TicketsScreen(app, back = { nav.popBackStack() }, open = { nav.navigate("client/ticket/$it") }, create = { nav.navigate("client/tickets/new") }) }
            composable("client/tickets/new") { NewTicketScreen(app, back = { nav.popBackStack() }, created = { id -> nav.popBackStack(); nav.navigate("client/ticket/$id") }) }
            composable("client/ticket/{id}") { TicketScreen(app, it.arguments?.getString("id")?.toIntOrNull() ?: 0, back = { nav.popBackStack() }) }

            composable("admin") { AdminHomeScreen(app, go = { r -> nav.navigate(r) }) }
            composable("admin/servers") { AdminServersScreen(app, back = { nav.popBackStack() }, openServer = { nav.navigate("server/$it") }) }
            composable("admin/users") { AdminUsersScreen(app, back = { nav.popBackStack() }) }
            composable("admin/nodes") { AdminNodesScreen(app, back = { nav.popBackStack() }) }
            composable("admin/tickets") { AdminTicketsScreen(app, back = { nav.popBackStack() }, open = { nav.navigate("admin/ticket/$it") }) }
            composable("admin/ticket/{id}") { AdminTicketScreen(app, it.arguments?.getString("id")?.toIntOrNull() ?: 0, back = { nav.popBackStack() }) }

            composable("account") { AccountScreen(app, go = { r -> nav.navigate(r) }) }
            composable("account/settings") { AccountSettingsScreen(app, back = { nav.popBackStack() }) }
            composable("account/keys") { ApiKeysScreen(app, back = { nav.popBackStack() }) }
        }
    }
}

private fun NavHostController.navigateTab(route: String) {
    navigate(route) {
        popUpTo(graph.findStartDestination().id) { saveState = true }
        launchSingleTop = true
        restoreState = true
    }
}
