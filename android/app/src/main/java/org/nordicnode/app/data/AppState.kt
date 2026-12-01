package org.nordicnode.app.data

import android.content.Context
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.setValue

/** App-wide session state: one API client, the signed-in profile and logout. */
class AppState(context: Context) {
    private val appContext = context.applicationContext

    /** Screen to open after tapping a phone notification. */
    var pendingRoute by mutableStateOf<String?>(null)

    val session = Session(context.applicationContext)
    val api = Api(session)

    var profile by mutableStateOf(session.userJson?.let { runCatching { Profile.from(AppJson.parseToJsonElement(it).obj()) }.getOrNull() })
        private set

    val signedIn: Boolean get() = profile != null && session.token != null

    /** Shown on the login screen after an automatic sign-out. */
    var signOutReason by mutableStateOf<String?>(null)

    /** Nodexa version reported by the website (null until known). */
    var websiteVersion by mutableStateOf<String?>(null)
        private set

    init {
        api.onUnauthorized = {
            android.os.Handler(android.os.Looper.getMainLooper()).post {
                if (profile != null) signOutReason = "Du blev logget ud, fordi hjemmesiden ikke godkendte appens adgang. Log ind igen."
                signOutLocally()
            }
        }
        org.nordicnode.app.ui.theme.NN.apply(session.themeJson)
    }

    /** Fetches theme colours + version from the website. Safe to call often. */
    suspend fun syncWebsite(): Boolean = try {
        val data = api.get("/api/mobile/app").o("data")
        websiteVersion = data.s("version")
        val theme = data.o("theme").toString()
        if (org.nordicnode.app.ui.theme.NN.apply(theme)) session.themeJson = theme
        true
    } catch (e: Exception) {
        false
    }

    fun signIn(token: String, user: kotlinx.serialization.json.JsonObject) {
        signOutReason = null
        session.token = token
        session.userJson = user.toString()
        profile = Profile.from(user)
        Notifier.schedule(appContext)
        Notifier.checkNow(appContext)
    }

    fun updateProfile(user: kotlinx.serialization.json.JsonObject) {
        session.userJson = user.toString()
        profile = Profile.from(user)
    }

    /** Revokes the app key on the website, then forgets it locally. */
    suspend fun signOut() {
        runCatching { api.post("/api/mobile/auth/logout") }
        signOutLocally()
    }

    fun signOutLocally() {
        Notifier.cancel(appContext)
        appContext.stopService(android.content.Intent(appContext, PushConnectionService::class.java))
        session.clear()
        profile = null
    }
}
