package org.nordicnode.app.data

import android.content.Context
import android.content.SharedPreferences
import androidx.security.crypto.EncryptedSharedPreferences
import androidx.security.crypto.MasterKey

/** Stores the website address and the app's API key encrypted on the device. */
class Session(context: Context) {
    private val prefs: SharedPreferences = try {
        val key = MasterKey.Builder(context).setKeyScheme(MasterKey.KeyScheme.AES256_GCM).build()
        EncryptedSharedPreferences.create(
            context,
            "nordicnode_session",
            key,
            EncryptedSharedPreferences.PrefKeyEncryptionScheme.AES256_SIV,
            EncryptedSharedPreferences.PrefValueEncryptionScheme.AES256_GCM,
        )
    } catch (e: Exception) {
        // Keystore problems (rare, e.g. after a restore): start clean rather than crash.
        context.deleteSharedPreferences("nordicnode_session")
        context.getSharedPreferences("nordicnode_session_fallback", Context.MODE_PRIVATE)
    }

    var baseUrl: String
        get() = prefs.getString("base_url", DEFAULT_URL) ?: DEFAULT_URL
        set(value) = prefs.edit().putString("base_url", normalize(value)).apply()

    var token: String?
        get() = prefs.getString("token", null)
        set(value) = prefs.edit().putString("token", value).apply()

    var userJson: String?
        get() = prefs.getString("user", null)
        set(value) = prefs.edit().putString("user", value).apply()

    var themeJson: String?
        get() = prefs.getString("theme", null)
        set(value) = prefs.edit().putString("theme", value).apply()

    var feedNotificationCursor: Long?
        get() = if (prefs.contains("feed_n")) prefs.getLong("feed_n", 0) else null
        set(value) = prefs.edit().apply { if (value == null) remove("feed_n") else putLong("feed_n", value) }.apply()

    var feedOrderCursor: Long
        get() = prefs.getLong("feed_o", 0)
        set(value) = prefs.edit().putLong("feed_o", value).apply()

    var askedNotificationPermission: Boolean
        get() = prefs.getBoolean("asked_notify", false)
        set(value) = prefs.edit().putBoolean("asked_notify", value).apply()

    var instantPush: Boolean
        get() = prefs.getBoolean("instant_push", true)
        set(value) = prefs.edit().putBoolean("instant_push", value).apply()

    /** Last control-panel server page the user had open, so the Servere tab can return to it. */
    var lastServerPath: String?
        get() = prefs.getString("last_server", null)
        set(value) = prefs.edit().putString("last_server", value).apply()

    var pushLastId: String?
        get() = prefs.getString("push_last", null)
        set(value) = prefs.edit().putString("push_last", value).apply()

    fun notificationsEnabled(category: String): Boolean = prefs.getBoolean("notify_$category", true)
    fun setNotificationsEnabled(category: String, enabled: Boolean) = prefs.edit().putBoolean("notify_$category", enabled).apply()

    fun clear() {
        prefs.edit().remove("token").remove("user").remove("feed_n").remove("feed_o").remove("push_last").apply()
    }

    companion object {
        const val DEFAULT_URL = "https://nordicnode.org"

        fun normalize(url: String): String {
            var u = url.trim().trimEnd('/')
            if (u.isEmpty()) return DEFAULT_URL
            if (!u.startsWith("http://") && !u.startsWith("https://")) u = "https://$u"
            return u
        }
    }
}
