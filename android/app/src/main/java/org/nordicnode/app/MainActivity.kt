package org.nordicnode.app

import android.os.Bundle
import androidx.activity.ComponentActivity
import androidx.activity.SystemBarStyle
import androidx.activity.compose.setContent
import androidx.activity.enableEdgeToEdge
import androidx.core.splashscreen.SplashScreen.Companion.installSplashScreen
import androidx.lifecycle.lifecycleScope
import kotlinx.coroutines.launch
import org.nordicnode.app.data.AppState
import org.nordicnode.app.ui.AppRoot
import org.nordicnode.app.ui.theme.NordicNodeTheme

class MainActivity : ComponentActivity() {
    private lateinit var app: AppState

    override fun onCreate(savedInstanceState: Bundle?) {
        installSplashScreen()
        enableEdgeToEdge(
            statusBarStyle = SystemBarStyle.dark(android.graphics.Color.TRANSPARENT),
            navigationBarStyle = SystemBarStyle.dark(android.graphics.Color.TRANSPARENT),
        )
        super.onCreate(savedInstanceState)
        app = (application as NordicNodeApp).state
        setContent {
            NordicNodeTheme {
                AppRoot(app)
            }
        }
    }

    override fun onResume() {
        super.onResume()
        // Pick up colour changes made on the website (Settings -> Temaer).
        lifecycleScope.launch { app.syncWebsite() }
    }
}
