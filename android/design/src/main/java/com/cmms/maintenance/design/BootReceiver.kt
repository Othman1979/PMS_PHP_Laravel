package com.cmms.maintenance.design

import android.content.BroadcastReceiver
import android.content.Context
import android.content.Intent
import com.cmms.maintenance.design.data.Session

class BootReceiver : BroadcastReceiver() {
    override fun onReceive(context: Context, intent: Intent) {
        if (intent.action !in WAKE_ACTIONS) return
        Session.init(context)
        if (Session.isLoggedIn) RealtimeService.start(context)
    }

    companion object {
        const val ACTION_RESTART = "com.cmms.maintenance.design.RESTART"
        private val WAKE_ACTIONS = setOf(Intent.ACTION_BOOT_COMPLETED, Intent.ACTION_MY_PACKAGE_REPLACED, ACTION_RESTART)
    }
}
