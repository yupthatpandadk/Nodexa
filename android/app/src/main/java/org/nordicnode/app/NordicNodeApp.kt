package org.nordicnode.app

import android.app.Application
import org.nordicnode.app.data.AppState

class NordicNodeApp : Application() {
    lateinit var state: AppState
        private set

    override fun onCreate() {
        super.onCreate()
        state = AppState(this)
        org.nordicnode.app.data.Notifier.createChannels(this)
        if (state.signedIn) org.nordicnode.app.data.Notifier.schedule(this)
    }
}
