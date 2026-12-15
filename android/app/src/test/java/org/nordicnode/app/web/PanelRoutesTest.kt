package org.nordicnode.app.web

import okhttp3.HttpUrl.Companion.toHttpUrl
import org.junit.Assert.assertEquals
import org.junit.Assert.assertFalse
import org.junit.Assert.assertNull
import org.junit.Assert.assertTrue
import org.junit.Test

class PanelRoutesTest {
    private val site = requireNotNull(PanelSite.parse("panel.example.test"))

    @Test
    fun `all panel sections are reachable on the configured origin`() {
        val sections = mapOf(
            "/client" to PanelArea.CLIENT,
            "/client/tickets/12" to PanelArea.CLIENT,
            "/cart/orders/123/stripe/success" to PanelArea.CLIENT,
            "/vps/orders/123/checkout" to PanelArea.CLIENT,
            "/billing/orders/123/checkout" to PanelArea.CLIENT,
            "/panel" to PanelArea.CONTROL,
            "/server/001aa2bc/files" to PanelArea.CONTROL,
            "/account/api" to PanelArea.CONTROL,
            "/admin" to PanelArea.ADMIN,
            "/admin/sftp-servers/1/files" to PanelArea.ADMIN,
            "/admin/settings/mail" to PanelArea.ADMIN,
        )
        sections.forEach { (path, area) -> assertEquals(area, site.area(site.url(path))) }
    }

    @Test
    fun `public pages and URLs outside the configured origin stay outside panel areas`() {
        val urls = listOf(
            site.url("/"),
            site.url("/store"),
            site.url("/admin-reports"),
            site.url("/client-preview"),
            "https://panel.example.test:444/admin".toHttpUrl(),
            "https://panel.example.test.evil.test/admin".toHttpUrl(),
            "https://user@panel.example.test/admin".toHttpUrl(),
            "http://panel.example.test/admin".toHttpUrl(),
        )
        urls.forEach { assertNull(site.area(it)) }
        assertTrue(site.isAuth(site.url("/auth/login/checkpoint")))
        assertNull(PanelSite.parse("http://panel.example.test"))
        assertNull(PanelSite.parse("https://panel.example.test/unexpected"))
        assertNull(PanelSite.parse("https://user@panel.example.test"))
        assertEquals("nordicnode.org", PanelSite.parse("https://panel.nordicnode.org")?.host)
    }

    @Test
    fun `notification routes use the website ticket and hub URLs`() {
        assertEquals("/client/tickets/19", site.notificationPath("client/ticket/19"))
        assertEquals("/admin/tickets/18", site.notificationPath("admin/ticket/18"))
        assertEquals("/client/notifications", site.notificationPath("client/notifications"))
        assertNull(site.notificationPath("admin/ticket/18/../../settings"))
        assertNull(site.notificationPath("https://elsewhere.test/"))
    }

    @Test
    fun `only signed HTTPS server downloads qualify for panel handling`() {
        assertTrue(site.isServerDownload("https://node.example.test/download/file?token=valid".toHttpUrl()))
        assertTrue(site.isServerDownload("https://storage.example.test/file?X-Amz-Algorithm=AWS4-HMAC-SHA256&X-Amz-Signature=valid".toHttpUrl()))
        assertFalse(site.isServerDownload("https://node.example.test/download/file".toHttpUrl()))
        assertFalse(site.isServerDownload("http://node.example.test/download/backup?token=valid".toHttpUrl()))
    }
}
