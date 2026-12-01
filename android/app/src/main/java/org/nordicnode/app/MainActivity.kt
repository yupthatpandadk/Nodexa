package org.nordicnode.app

import android.os.Bundle
import androidx.activity.ComponentActivity
import androidx.activity.SystemBarStyle
import androidx.activity.compose.setContent
import androidx.activity.enableEdgeToEdge
import androidx.compose.runtime.remember
import androidx.core.splashscreen.SplashScreen.Companion.installSplashScreen
import org.nordicnode.app.data.AppState
import org.nordicnode.app.ui.AppRoot
import org.nordicnode.app.ui.theme.NordicNodeTheme

class MainActivity : ComponentActivity() {
    override fun onCreate(savedInstanceState: Bundle?) {
        installSplashScreen()
        enableEdgeToEdge(
            statusBarStyle = SystemBarStyle.dark(android.graphics.Color.TRANSPARENT),
            navigationBarStyle = SystemBarStyle.dark(android.graphics.Color.TRANSPARENT),
        )
        super.onCreate(savedInstanceState)
        val app = (application as? NordicNodeApp)?.state ?: AppState(this)
        setContent {
            NordicNodeTheme {
                AppRoot(remember { app })
            }
        }
    }
}
