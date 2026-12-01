package org.nordicnode.app.data

import android.content.Context
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.setValue

/** App-wide session state: one API client, the signed-in profile and logout. */
class AppState(context: Context) {
    val session = Session(context.applicationContext)
    val api = Api(session)

    var profile by mutableStateOf(session.userJson?.let { runCatching { Profile.from(AppJson.parseToJsonElement(it).obj()) }.getOrNull() })
        private set

    val signedIn: Boolean get() = profile != null && session.token != null

    init {
        api.onUnauthorized = { signOutLocally() }
    }

    fun signIn(token: String, user: kotlinx.serialization.json.JsonObject) {
        session.token = token
        session.userJson = user.toString()
        profile = Profile.from(user)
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
        session.clear()
        profile = null
    }
}
