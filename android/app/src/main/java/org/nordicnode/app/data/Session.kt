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

    fun clear() {
        prefs.edit().remove("token").remove("user").apply()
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
