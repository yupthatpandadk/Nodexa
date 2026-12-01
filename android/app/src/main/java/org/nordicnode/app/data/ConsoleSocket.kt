package org.nordicnode.app.data

import kotlinx.coroutines.CoroutineScope
import kotlinx.coroutines.Dispatchers
import kotlinx.coroutines.Job
import kotlinx.coroutines.delay
import kotlinx.coroutines.launch
import kotlinx.serialization.json.JsonArray
import kotlinx.serialization.json.JsonPrimitive
import kotlinx.serialization.json.buildJsonObject
import kotlinx.serialization.json.put
import okhttp3.Request
import okhttp3.Response
import okhttp3.WebSocket
import okhttp3.WebSocketListener

/**
 * Live console + stats over the Wings websocket, the same way the website does it:
 * fetch a short-lived token from /api/client/servers/{id}/websocket and authenticate.
 */
class ConsoleSocket(
    private val api: Api,
    private val serverId: String,
    private val scope: CoroutineScope,
    private val listener: Listener,
) {
    interface Listener {
        fun onLine(line: String)
        fun onStatus(status: String)
        fun onStats(json: String)
        fun onConnection(connected: Boolean, message: String? = null)
    }

    private var socket: WebSocket? = null
    private var closed = false
    private var retry: Job? = null

    fun connect() {
        closed = false
        scope.launch(Dispatchers.IO) {
            try {
                val data = api.get("/api/client/servers/$serverId/websocket").o("data")
                val token = data.str("token")
                val url = data.str("socket")
                val request = Request.Builder().url(url).header("Origin", api.baseUrl).build()
                socket = api.http.newWebSocket(request, object : WebSocketListener() {
                    override fun onOpen(webSocket: WebSocket, response: Response) {
                        send("auth", token)
                    }

                    override fun onMessage(webSocket: WebSocket, text: String) {
                        handle(text)
                    }

                    override fun onFailure(webSocket: WebSocket, t: Throwable, response: Response?) {
                        listener.onConnection(false, "Forbindelsen til konsollen blev afbrudt.")
                        scheduleRetry()
                    }

                    override fun onClosed(webSocket: WebSocket, code: Int, reason: String) {
                        listener.onConnection(false, null)
                        scheduleRetry()
                    }
                })
            } catch (e: Exception) {
                listener.onConnection(false, e.message ?: "Kunne ikke forbinde til konsollen.")
                scheduleRetry()
            }
        }
    }

    private fun handle(text: String) {
        val msg = try { AppJson.parseToJsonElement(text).obj() } catch (e: Exception) { return }
        val args = msg.a("args").map { (it as? JsonPrimitive)?.content ?: it.toString() }
        when (msg.str("event")) {
            "auth success" -> {
                listener.onConnection(true)
                send("send logs", null)
                send("send stats", null)
            }
            "console output", "install output", "transfer logs" -> args.firstOrNull()?.let { listener.onLine(stripAnsi(it)) }
            "daemon message" -> args.firstOrNull()?.let { listener.onLine("[NordicNode] " + stripAnsi(it)) }
            "daemon error" -> args.firstOrNull()?.let { listener.onLine("[Fejl] " + stripAnsi(it)) }
            "status" -> args.firstOrNull()?.let { listener.onStatus(it) }
            "stats" -> args.firstOrNull()?.let { listener.onStats(it) }
            "token expiring", "token expired" -> refreshToken()
            "jwt error" -> { listener.onConnection(false, "Konsollen kunne ikke godkende forbindelsen."); refreshToken() }
        }
    }

    private fun refreshToken() {
        scope.launch(Dispatchers.IO) {
            try {
                val token = api.get("/api/client/servers/$serverId/websocket").o("data").str("token")
                send("auth", token)
            } catch (_: Exception) {
            }
        }
    }

    private fun scheduleRetry() {
        if (closed) return
        retry?.cancel()
        retry = scope.launch {
            delay(5000)
            if (!closed) connect()
        }
    }

    fun send(event: String, arg: String?) {
        val payload = buildJsonObject {
            put("event", event)
            put("args", JsonArray(if (arg == null) emptyList() else listOf(JsonPrimitive(arg))))
        }
        socket?.send(payload.toString())
    }

    fun command(cmd: String) = send("send command", cmd)
    fun power(signal: String) = send("set state", signal)

    fun close() {
        closed = true
        retry?.cancel()
        socket?.close(1000, null)
        socket = null
    }
}
