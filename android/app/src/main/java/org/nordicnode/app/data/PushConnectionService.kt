package org.nordicnode.app.data

import android.app.Service
import android.content.BroadcastReceiver
import android.content.Context
import android.content.Intent
import android.content.pm.ServiceInfo
import android.os.Build
import android.os.IBinder
import androidx.core.app.NotificationCompat
import androidx.core.app.ServiceCompat
import androidx.core.content.ContextCompat
import kotlinx.coroutines.CoroutineScope
import kotlinx.coroutines.Dispatchers
import kotlinx.coroutines.Job
import kotlinx.coroutines.SupervisorJob
import kotlinx.coroutines.cancel
import kotlinx.coroutines.delay
import kotlinx.coroutines.isActive
import kotlinx.coroutines.launch
import okhttp3.Call
import okhttp3.OkHttpClient
import okhttp3.Request
import org.nordicnode.app.MainActivity
import org.nordicnode.app.NordicNodeApp
import org.nordicnode.app.R
import java.util.concurrent.TimeUnit

/**
 * Keeps one streaming connection open to the self-hosted ntfy server
 * (GET {push}/{secret topic}/json). Each message is only a "something changed" ping;
 * the app then fetches the real notifications from the website with its own key.
 */
class PushConnectionService : Service() {
    private val scope = CoroutineScope(SupervisorJob() + Dispatchers.IO)
    private var loop: Job? = null
    @Volatile private var call: Call? = null

    private val http = OkHttpClient.Builder()
        .connectTimeout(15, TimeUnit.SECONDS)
        .readTimeout(120, TimeUnit.SECONDS) // ntfy sends a keepalive every 45s
        .retryOnConnectionFailure(true)
        .build()

    override fun onBind(intent: Intent?): IBinder? = null

    override fun onStartCommand(intent: Intent?, flags: Int, startId: Int): Int {
        startInForeground()
        if (loop?.isActive != true) loop = scope.launch { run() }
        return START_STICKY
    }

    private fun startInForeground() {
        // Tapping the notice opens its own channel settings, so it can be switched off in one tap.
        // Instant notifications keep working; only this notice disappears.
        val hide = if (Build.VERSION.SDK_INT >= Build.VERSION_CODES.O) {
            Intent(android.provider.Settings.ACTION_CHANNEL_NOTIFICATION_SETTINGS)
                .putExtra(android.provider.Settings.EXTRA_APP_PACKAGE, packageName)
                .putExtra(android.provider.Settings.EXTRA_CHANNEL_ID, Notifier.CHANNEL_CONNECTION)
        } else Intent(this, MainActivity::class.java)
        val open = android.app.PendingIntent.getActivity(
            this, 1, hide.addFlags(Intent.FLAG_ACTIVITY_NEW_TASK), android.app.PendingIntent.FLAG_IMMUTABLE,
        )
        val notification = NotificationCompat.Builder(this, Notifier.CHANNEL_CONNECTION)
            .setSmallIcon(R.drawable.ic_stat_nordicnode)
            .setContentTitle("NordicNode er forbundet")
            .setContentText("Tryk for at skjule denne besked. Notifikationer virker stadig.")
            .setPriority(NotificationCompat.PRIORITY_MIN)
            .setShowWhen(false)
            .setContentIntent(open)
            .build()
        val type = if (Build.VERSION.SDK_INT >= 34) ServiceInfo.FOREGROUND_SERVICE_TYPE_SPECIAL_USE else 0
        ServiceCompat.startForeground(this, 4711, notification, type)
    }

    private suspend fun run() {
        val app = (applicationContext as NordicNodeApp).state
        var backoff = 2_000L
        while (scope.isActive) {
            val profile = app.profile
            val base = profile?.pushUrl
            val topic = profile?.pushTopic
            if (!app.signedIn || base == null || topic == null || !app.session.instantPush) {
                stopSelf()
                return
            }
            try {
                val since = app.session.pushLastId ?: "10m"
                val request = Request.Builder().url("$base/$topic/json?since=$since").header("User-Agent", "NordicNode-Android").build()
                val c = http.newCall(request)
                call = c
                c.execute().use { resp ->
                    if (!resp.isSuccessful) throw IllegalStateException("HTTP ${resp.code}")
                    backoff = 2_000L
                    // Catch up on anything missed while disconnected.
                    runCatching { FeedCheck.run(applicationContext) }
                    val source = resp.body?.source() ?: return@use
                    while (scope.isActive) {
                        val line = source.readUtf8Line() ?: break
                        val msg = runCatching { AppJson.parseToJsonElement(line).obj() }.getOrNull() ?: continue
                        if (msg.s("event") == "message") {
                            msg.s("id")?.let { app.session.pushLastId = it }
                            runCatching { FeedCheck.run(applicationContext) }
                        }
                    }
                }
            } catch (e: Exception) {
                if (!scope.isActive) return
            }
            delay(backoff)
            backoff = (backoff * 2).coerceAtMost(60_000L)
        }
    }

    override fun onDestroy() {
        call?.cancel()
        scope.cancel()
        super.onDestroy()
    }

    companion object {
        fun wanted(context: Context): Boolean {
            val app = (context.applicationContext as NordicNodeApp).state
            val p = app.profile
            return app.signedIn && app.session.instantPush && p?.pushUrl != null && p.pushTopic != null
        }

        /** Starts or stops the service to match the current settings. Call while the app is in the foreground. */
        fun sync(context: Context) {
            val intent = Intent(context, PushConnectionService::class.java)
            if (wanted(context)) {
                try { ContextCompat.startForegroundService(context, intent) } catch (_: Exception) { }
            } else {
                context.stopService(intent)
            }
        }
    }
}

/** Restarts the push connection after a reboot or an app update. */
class BootReceiver : BroadcastReceiver() {
    override fun onReceive(context: Context, intent: Intent) {
        if (intent.action == Intent.ACTION_BOOT_COMPLETED || intent.action == Intent.ACTION_MY_PACKAGE_REPLACED) {
            PushConnectionService.sync(context)
        }
    }
}
