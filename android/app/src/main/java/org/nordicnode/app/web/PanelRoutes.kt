package org.nordicnode.app.web

import okhttp3.HttpUrl
import okhttp3.HttpUrl.Companion.toHttpUrlOrNull
import org.nordicnode.app.data.Session

internal enum class PanelArea(val path: String, val label: String) {
    CLIENT("/client", "Client Area"),
    CONTROL("/panel", "Control Panel"),
    ADMIN("/admin", "Admin Area"),
}

internal class PanelSite private constructor(val origin: HttpUrl) {
    val host = origin.host + if (origin.port == 443) "" else ":${origin.port}"

    fun url(path: String): HttpUrl = checkNotNull(origin.resolve(path))

    fun owns(url: HttpUrl): Boolean =
        url.isHttps && url.host == origin.host && url.port == origin.port &&
            url.username.isEmpty() && url.password.isEmpty()

    fun area(url: HttpUrl): PanelArea? {
        if (!owns(url)) return null
        return when {
            url.under("/admin") -> PanelArea.ADMIN
            url.under("/panel") || url.under("/server") || url.under("/account") -> PanelArea.CONTROL
            url.under("/client") || url.under("/billing/orders") || url.under("/cart") || url.isVpsCheckout() -> PanelArea.CLIENT
            else -> null
        }
    }

    fun isAuth(url: HttpUrl): Boolean = owns(url) && url.under("/auth")

    fun isServerDownload(url: HttpUrl): Boolean {
        if (!url.isHttps || url.username.isNotEmpty() || url.password.isNotEmpty()) return false
        return when (url.encodedPath) {
            "/download/file", "/download/backup" -> !url.queryParameter("token").isNullOrEmpty()
            else -> url.queryParameter("X-Amz-Algorithm") == "AWS4-HMAC-SHA256" &&
                !url.queryParameter("X-Amz-Signature").isNullOrEmpty()
        }
    }

    fun isProvider(url: HttpUrl): Boolean {
        if (!url.isHttps || url.port != 443 || url.username.isNotEmpty() || url.password.isNotEmpty()) return false
        return when (url.host) {
            "discord.com" -> url.under("/oauth2") || url.under("/login") || url.under("/register")
            "checkout.stripe.com", "billing.stripe.com", "hooks.stripe.com" -> true
            else -> false
        }
    }

    fun notificationPath(route: String): String? {
        return when (route) {
            "admin" -> "/admin"
            "client/notifications" -> "/client/notifications"
            else -> TICKET_NOTIFICATION.matchEntire(route)?.let { "/${it.groupValues[1]}/tickets/${it.groupValues[2]}" }
        }
    }

    companion object {
        private val TICKET_NOTIFICATION = Regex("(admin|client)/ticket/([0-9]+)")

        fun parse(input: String): PanelSite? {
            val url = Session.normalize(input).toHttpUrlOrNull() ?: return null
            if (!url.isHttps || url.username.isNotEmpty() || url.password.isNotEmpty() ||
                url.encodedPath != "/" || url.query != null || url.fragment != null
            ) return null
            if (url.host == "panel.nordicnode.org" && url.port == 443) return parse(Session.DEFAULT_URL)
            return PanelSite(url)
        }
    }
}

private fun HttpUrl.under(path: String): Boolean = encodedPath == path || encodedPath.startsWith("$path/")

private fun HttpUrl.isVpsCheckout(): Boolean =
    pathSegments.size == 4 && pathSegments[0] == "vps" && pathSegments[1] == "orders" && pathSegments[3] == "checkout"
