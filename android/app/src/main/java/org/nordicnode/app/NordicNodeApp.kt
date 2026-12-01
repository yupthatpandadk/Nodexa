package org.nordicnode.app

import android.app.Application
import org.nordicnode.app.data.AppState

class NordicNodeApp : Application() {
    lateinit var state: AppState
        private set

    override fun onCreate() {
        super.onCreate()
        state = AppState(this)
    }
}
