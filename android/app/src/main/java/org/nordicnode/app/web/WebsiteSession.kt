package org.nordicnode.app.web

import android.webkit.CookieManager
import kotlinx.coroutines.Dispatchers
import kotlinx.coroutines.withContext
import kotlinx.serialization.json.JsonArray
import kotlinx.serialization.json.JsonObject
import okhttp3.HttpUrl
import okhttp3.MediaType.Companion.toMediaType
import okhttp3.OkHttpClient
import okhttp3.Request
import okhttp3.RequestBody
import okhttp3.RequestBody.Companion.toRequestBody
import org.nordicnode.app.data.Api
import org.nordicnode.app.data.AppJson
import org.nordicnode.app.data.attrs
import org.nordicnode.app.data.bool
import org.nordicnode.app.data.int
import org.nordicnode.app.data.o
import org.nordicnode.app.data.obj
import org.nordicnode.app.data.s
import java.net.URLDecoder

internal data class WebsiteAccount(val id: Int, val admin: Boolean)

/** Uses the website session for the same account API requests made by the panel. */
internal class WebsiteSession(private val site: PanelSite, private val http: OkHttpClient) {
    suspend fun account(): WebsiteAccount? {
        val account = request("/api/client/account", "GET")?.attrs() ?: return null
        val id = account.int("id") ?: error("Hjemmesiden returnerede ikke en konto.")
        return WebsiteAccount(id, account.bool("admin_panel_access") || account.bool("admin"))
    }

    suspend fun notificationProfile(token: String): JsonObject? =
        request("/api/mobile/me", "GET", token = token)?.o("data")

    suspend fun createNotificationKey(device: String, account: WebsiteAccount): Pair<String, JsonObject> {
        val key = request(
            KEY_PATH, "POST",
            Api.body("description" to "NordicNode Android – ${device.take(60)}", "allowed_ips" to JsonArray(emptyList()))
                .toString().toRequestBody(JSON),
        ) ?: error("Log ind på Nodexa igen.")
        val identifier = key.attrs().s("identifier") ?: error("Hjemmesiden returnerede ikke en nøgle.")
        try {
            val token = identifier + (key.o("meta").s("secret_token") ?: error("Nøglen mangler en værdi."))
            val profile = notificationProfile(token) ?: error("Notifikationer er ikke tilgængelige på hjemmesiden.")
            check(profile.int("id") == account.id) { "Kontoen er ændret. Prøv igen." }
            return token to profile
        } catch (e: Exception) {
            // The key was created on the website. Remove it if pairing could not finish.
            withContext(kotlinx.coroutines.NonCancellable) {
                runCatching { request("$KEY_PATH/$identifier", "DELETE") }
            }
            throw e
        }
    }

    suspend fun signOut() {
        withContext(Dispatchers.IO) {
            val req = websiteRequest(site.url("/auth/logout"))
                .post("".toRequestBody(JSON))
                .build()
            http.newCall(req).execute().use {
                check(it.isSuccessful || it.isRedirect || it.code == 401) { "Kunne ikke logge ud (${it.code})." }
            }
        }
    }

    private suspend fun request(path: String, method: String, body: RequestBody? = null, token: String? = null): JsonObject? =
        withContext(Dispatchers.IO) {
            val url = site.url(path)
            val request = if (token == null) websiteRequest(url) else
                Request.Builder().url(url).header("Authorization", "Bearer $token")
            http.newCall(request.header("Accept", "application/json").method(method, body).build()).execute().use { response ->
                if (response.code == 401) return@use null
                check(response.isSuccessful) { "Hjemmesiden svarede med fejl ${response.code}." }
                val data = response.body?.string().orEmpty()
                if (data.isEmpty()) JsonObject(emptyMap()) else AppJson.parseToJsonElement(data).obj()
            }
        }

    private fun websiteRequest(url: HttpUrl): Request.Builder {
        val cookies = CookieManager.getInstance().getCookie(url.toString()).orEmpty()
        val csrf = cookies.split(';').map(String::trim).firstOrNull { it.startsWith("XSRF-TOKEN=") }
        return Request.Builder().url(url)
            .header("Cookie", cookies)
            .header("Origin", site.origin.toString().trimEnd('/'))
            .header("Referer", site.url("/client").toString())
            .apply {
                if (csrf != null) header("X-XSRF-TOKEN", URLDecoder.decode(csrf.substringAfter('='), "UTF-8"))
            }
    }

    private companion object {
        const val KEY_PATH = "/api/client/account/api-keys"
        val JSON = "application/json".toMediaType()
    }
}
