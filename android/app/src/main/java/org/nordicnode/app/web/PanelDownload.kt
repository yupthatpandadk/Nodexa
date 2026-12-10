package org.nordicnode.app.web

import android.content.ContentResolver
import android.net.Uri
import android.util.Base64
import android.webkit.CookieManager
import kotlinx.coroutines.Dispatchers
import kotlinx.coroutines.withContext
import okhttp3.HttpUrl
import okhttp3.OkHttpClient
import okhttp3.Request
import org.json.JSONObject

internal class PanelDownload(
    name: String,
    val url: HttpUrl? = null,
    private val userAgent: String? = null,
    private val bytes: ByteArray? = null,
) {
    val filename: String = name.substringAfterLast('/').substringAfterLast('\\')
        .filterNot(Char::isISOControl).take(180).ifBlank { "nodexa-download" }

    suspend fun save(resolver: ContentResolver, destination: Uri, site: PanelSite, http: OkHttpClient) {
        withContext(Dispatchers.IO) {
            if (bytes != null) {
                requireNotNull(resolver.openOutputStream(destination)).use { it.write(bytes) }
            } else {
                saveFromNetwork(resolver, destination, site, http, checkNotNull(url))
            }
        }
    }

    private fun saveFromNetwork(
        resolver: ContentResolver,
        destination: Uri,
        site: PanelSite,
        http: OkHttpClient,
        start: HttpUrl,
    ) {
        var address = start
        repeat(5) {
            check(address.isHttps && address.username.isEmpty() && address.password.isEmpty() && !site.isAuth(address))
            val req = Request.Builder().url(address).apply {
                userAgent?.let { header("User-Agent", it) }
                if (site.owns(address)) CookieManager.getInstance().getCookie(address.toString())?.let { header("Cookie", it) }
            }.build()
            http.newCall(req).execute().use { res ->
                val redirect = res.header("Location")
                if (res.isRedirect && redirect != null) {
                    address = checkNotNull(address.resolve(redirect))
                } else {
                    check(res.isSuccessful)
                    val body = checkNotNull(res.body)
                    requireNotNull(resolver.openOutputStream(destination)).use { output ->
                        body.byteStream().use { it.copyTo(output) }
                    }
                    return
                }
            }
        }
        error("For mange omdirigeringer.")
    }

    companion object {
        fun fromWebMessage(message: String): PanelDownload? = runCatching {
            require(message.length <= 6 * 1024 * 1024)
            val payload = JSONObject(message)
            val data = payload.getString("data")
            require(data.startsWith("data:") && data.substringBefore(',').endsWith(";base64"))
            PanelDownload(payload.getString("name"), bytes = Base64.decode(data.substringAfter(','), Base64.DEFAULT))
        }.getOrNull()
    }
}
