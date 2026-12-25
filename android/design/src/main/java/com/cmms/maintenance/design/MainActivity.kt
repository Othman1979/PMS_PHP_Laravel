package com.cmms.maintenance.design

import android.graphics.Color
import android.os.Bundle
import androidx.activity.ComponentActivity
import androidx.activity.SystemBarStyle
import androidx.activity.compose.setContent
import androidx.activity.enableEdgeToEdge
import androidx.compose.foundation.background
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.systemBarsPadding
import androidx.compose.ui.Modifier
import com.cmms.maintenance.design.data.Notifier
import com.cmms.maintenance.design.data.Session
import com.cmms.maintenance.design.ui.CmmsBackground
import com.cmms.maintenance.design.ui.CmmsTheme

// The library defaults, except that the phone's dark mode is ignored: the app is always light.
private val StatusBar = SystemBarStyle.auto(Color.TRANSPARENT, Color.TRANSPARENT) { false }
private val NavigationBar = SystemBarStyle.auto(Color.argb(0xe6, 0xff, 0xff, 0xff), Color.argb(0x80, 0x1b, 0x1b, 0x1b)) { false }

class MainActivity : ComponentActivity() {
    override fun onCreate(savedInstanceState: Bundle?) {
        super.onCreate(savedInstanceState)
        Session.init(this)
        Notifier.init()
        enableEdgeToEdge(StatusBar, NavigationBar)
        setContent {
            CmmsTheme {
                Box(Modifier.fillMaxSize().background(CmmsBackground).systemBarsPadding()) { App() }
            }
        }
    }

    // The system may have stopped the service while the app was in the background.
    override fun onStart() {
        super.onStart()
        if (Session.isLoggedIn) RealtimeService.start(this)
    }
}
