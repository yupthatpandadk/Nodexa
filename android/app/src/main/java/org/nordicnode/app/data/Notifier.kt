package org.nordicnode.app.data

import android.Manifest
import android.app.NotificationChannel
import android.app.NotificationManager
import android.app.PendingIntent
import android.content.Context
import android.content.Intent
import android.content.pm.PackageManager
import android.os.Build
import androidx.core.app.NotificationCompat
import androidx.core.app.NotificationManagerCompat
import androidx.core.content.ContextCompat
import androidx.work.Constraints
import androidx.work.CoroutineWorker
import androidx.work.ExistingPeriodicWorkPolicy
import androidx.work.ExistingWorkPolicy
import androidx.work.NetworkType
import androidx.work.OneTimeWorkRequestBuilder
import androidx.work.PeriodicWorkRequestBuilder
import androidx.work.WorkManager
import androidx.work.WorkerParameters
import org.nordicnode.app.MainActivity
import org.nordicnode.app.NordicNodeApp
import org.nordicnode.app.R
import java.util.concurrent.TimeUnit

/** Phone notifications: channels, background polling of /api/mobile/notifications/feed. */
object Notifier {
    const val EXTRA_ROUTE = "nn_route"
    private const val WORK = "nn_notification_feed"

    val categories = listOf(
        Triple("general", "Notifikationer", "Fakturaer, ordrer, VPS og andet fra hjemmesiden"),
        Triple("support", "Support", "Svar på dine support-tickets"),
        Triple("admin", "Admin", "Nye tickets, kundesvar og betalte ordrer"),
    )

    fun createChannels(context: Context) {
        if (Build.VERSION.SDK_INT < Build.VERSION_CODES.O) return
        val manager = context.getSystemService(NotificationManager::class.java)
        categories.forEach { (id, name, description) ->
            manager.createNotificationChannel(NotificationChannel(id, name, NotificationManager.IMPORTANCE_DEFAULT).apply { this.description = description })
        }
    }

    fun schedule(context: Context) {
        val constraints = Constraints.Builder().setRequiredNetworkType(NetworkType.CONNECTED).build()
        val periodic = PeriodicWorkRequestBuilder<FeedWorker>(15, TimeUnit.MINUTES).setConstraints(constraints).build()
        WorkManager.getInstance(context).enqueueUniquePeriodicWork(WORK, ExistingPeriodicWorkPolicy.KEEP, periodic)
    }

    /** Runs one check now, e.g. right after login to set the starting point. */
    fun checkNow(context: Context) {
        val constraints = Constraints.Builder().setRequiredNetworkType(NetworkType.CONNECTED).build()
        WorkManager.getInstance(context).enqueueUniqueWork(
            "$WORK-now", ExistingWorkPolicy.REPLACE,
            OneTimeWorkRequestBuilder<FeedWorker>().setConstraints(constraints).build(),
        )
    }

    fun cancel(context: Context) {
        WorkManager.getInstance(context).cancelUniqueWork(WORK)
        WorkManager.getInstance(context).cancelUniqueWork("$WORK-now")
    }

    fun canPost(context: Context): Boolean =
        (Build.VERSION.SDK_INT < 33 || ContextCompat.checkSelfPermission(context, Manifest.permission.POST_NOTIFICATIONS) == PackageManager.PERMISSION_GRANTED) &&
            NotificationManagerCompat.from(context).areNotificationsEnabled()

    fun post(context: Context, key: String, category: String, title: String, text: String, route: String?) {
        if (!canPost(context)) return
        val intent = Intent(context, MainActivity::class.java).apply {
            flags = Intent.FLAG_ACTIVITY_NEW_TASK or Intent.FLAG_ACTIVITY_SINGLE_TOP
            if (route != null) putExtra(EXTRA_ROUTE, route)
        }
        val pending = PendingIntent.getActivity(context, key.hashCode(), intent, PendingIntent.FLAG_UPDATE_CURRENT or PendingIntent.FLAG_IMMUTABLE)
        val notification = NotificationCompat.Builder(context, category)
            .setSmallIcon(R.drawable.ic_stat_nordicnode)
            .setColor(org.nordicnode.app.ui.theme.NN.Accent.let { android.graphics.Color.argb((it.alpha * 255).toInt(), (it.red * 255).toInt(), (it.green * 255).toInt(), (it.blue * 255).toInt()) })
            .setContentTitle(title)
            .setContentText(text)
            .setStyle(NotificationCompat.BigTextStyle().bigText(text))
            .setAutoCancel(true)
            .setContentIntent(pending)
            .build()
        try {
            NotificationManagerCompat.from(context).notify(key.hashCode(), notification)
        } catch (_: SecurityException) {
        }
    }
}

class FeedWorker(context: Context, params: WorkerParameters) : CoroutineWorker(context, params) {
    override suspend fun doWork(): Result {
        val app = (applicationContext as NordicNodeApp).state
        if (!app.signedIn) return Result.success()
        val session = app.session
        return try {
            val query = mutableMapOf<String, String?>()
            session.feedNotificationCursor?.let { query["notification"] = it.toString() }
            if (session.feedOrderCursor > 0) query["order_paid_at"] = session.feedOrderCursor.toString()
            val res = app.api.get("/api/mobile/notifications/feed", query)
            val first = session.feedNotificationCursor == null
            if (!first) {
                res.a("data").map { it.obj() }.forEach { item ->
                    val category = item.str("category", "general")
                    if (session.notificationsEnabled(category)) {
                        Notifier.post(applicationContext, item.str("id"), category, item.str("title"), item.str("message"), item.s("route"))
                    }
                }
            }
            val cursor = res.o("cursor")
            cursor.long("notification")?.let { session.feedNotificationCursor = it }
            session.feedOrderCursor = cursor.long("order_paid_at") ?: 0
            Result.success()
        } catch (e: ApiException) {
            if (e.status == 0 || e.status >= 500) Result.retry() else Result.success()
        } catch (e: Exception) {
            Result.retry()
        }
    }
}
