package org.nordicnode.app.data

import kotlinx.coroutines.Dispatchers
import kotlinx.coroutines.withContext
import kotlinx.serialization.json.JsonElement
import kotlinx.serialization.json.JsonObject
import kotlinx.serialization.json.JsonPrimitive
import kotlinx.serialization.json.buildJsonObject
import kotlinx.serialization.json.put
import okhttp3.HttpUrl.Companion.toHttpUrl
import okhttp3.MediaType.Companion.toMediaType
import okhttp3.OkHttpClient
import okhttp3.Request
import okhttp3.RequestBody
import okhttp3.RequestBody.Companion.toRequestBody
import okhttp3.Response
import java.io.IOException
import java.util.concurrent.TimeUnit

class ApiException(val status: Int, message: String) : Exception(message)

/**
 * HTTP access to the website. Uses the account API key from [Session] for both the
 * NordicNode app API (/api/mobile) and the regular client API (/api/client).
 */
class Api(private val session: Session) {
    val http: OkHttpClient = OkHttpClient.Builder()
        .connectTimeout(15, TimeUnit.SECONDS)
        .readTimeout(45, TimeUnit.SECONDS)
        .writeTimeout(45, TimeUnit.SECONDS)
        .build()

    var onUnauthorized: (() -> Unit)? = null

    val baseUrl: String get() = session.baseUrl

    private val jsonType = "application/json; charset=utf-8".toMediaType()

    private fun request(path: String, query: Map<String, String?> = emptyMap()): Request.Builder {
        val url = (session.baseUrl + path).toHttpUrl().newBuilder().apply {
            query.forEach { (k, v) -> if (v != null) addQueryParameter(k, v) }
        }.build()
        return Request.Builder().url(url)
            .header("Accept", "application/json")
            .header("User-Agent", "NordicNode-Android")
            .apply { session.token?.let { header("Authorization", "Bearer $it") } }
    }

    private suspend fun execute(req: Request): Response = withContext(Dispatchers.IO) {
        try {
            http.newCall(req).execute()
        } catch (e: IOException) {
            throw ApiException(0, "Ingen forbindelse til ${req.url.host}. Tjek din internetforbindelse.")
        }
    }

    private suspend fun readJson(resp: Response): JsonElement? = withContext(Dispatchers.IO) {
        resp.use {
            val body = it.body?.string().orEmpty()
            if (!it.isSuccessful) throw error(it.code, body)
            if (body.isBlank()) null else try { AppJson.parseToJsonElement(body) } catch (e: Exception) {
                throw ApiException(it.code, "Uventet svar fra serveren.")
            }
        }
    }

    private fun error(code: Int, body: String): ApiException {
        if (code == 401) onUnauthorized?.invoke()
        val detail = try {
            val root = AppJson.parseToJsonElement(body).obj()
            root.a("errors").firstOrNull()?.obj()?.s("detail") ?: root.s("message") ?: root.s("error")
        } catch (e: Exception) { null }
        val fallback = when (code) {
            401 -> "Du er blevet logget ud. Log ind igen."
            403 -> "Du har ikke adgang til dette."
            404 -> "Ikke fundet."
            409 -> "Serveren er optaget lige nu. Prøv igen om lidt."
            429 -> "For mange forespørgsler. Vent lidt, og prøv igen."
            in 500..599 -> "Serverfejl ($code). Prøv igen senere."
            else -> "Fejl ($code)."
        }
        return ApiException(code, detail?.takeIf { it.isNotBlank() } ?: fallback)
    }

    suspend fun get(path: String, query: Map<String, String?> = emptyMap()): JsonObject =
        readJson(execute(request(path, query).get().build())).obj()

    suspend fun post(path: String, body: JsonObject? = null, query: Map<String, String?> = emptyMap()): JsonObject =
        readJson(execute(request(path, query).post((body ?: JsonObject(emptyMap())).toString().toRequestBody(jsonType)).build())).obj()

    suspend fun put(path: String, body: JsonObject): JsonObject =
        readJson(execute(request(path).put(body.toString().toRequestBody(jsonType)).build())).obj()

    suspend fun delete(path: String): JsonObject =
        readJson(execute(request(path).delete().build())).obj()

    suspend fun getText(path: String, query: Map<String, String?>): String = withContext(Dispatchers.IO) {
        execute(request(path, query).get().build()).use {
            val body = it.body?.string().orEmpty()
            if (!it.isSuccessful) throw error(it.code, body)
            body
        }
    }

    suspend fun postText(path: String, query: Map<String, String?>, text: String) {
        val body: RequestBody = text.toRequestBody("text/plain; charset=utf-8".toMediaType())
        readJson(execute(request(path, query).post(body).build()))
    }

    // ---- Auth ----

    suspend fun login(login: String, password: String, device: String): JsonObject =
        post("/api/mobile/auth/login", buildJsonObject {
            put("login", login); put("password", password); put("device", device)
        })

    suspend fun checkpoint(ticket: String, code: String?, recovery: String?): JsonObject =
        post("/api/mobile/auth/checkpoint", buildJsonObject {
            put("ticket", ticket)
            if (code != null) put("code", code)
            if (recovery != null) put("recovery_code", recovery)
        })

    companion object {
        fun body(vararg pairs: Pair<String, Any?>): JsonObject = JsonObject(pairs.associate { (k, v) ->
            k to when (v) {
                null -> kotlinx.serialization.json.JsonNull
                is JsonElement -> v
                is Number -> JsonPrimitive(v)
                is Boolean -> JsonPrimitive(v)
                else -> JsonPrimitive(v.toString())
            }
        })
    }
}
