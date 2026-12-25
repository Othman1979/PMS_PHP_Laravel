package com.cmms.maintenance.design

import android.app.AlarmManager
import android.app.Notification
import android.app.PendingIntent
import android.app.Service
import android.content.Context
import android.content.Intent
import android.os.IBinder
import android.os.SystemClock
import android.util.Log
import androidx.core.app.NotificationChannelCompat
import androidx.core.app.NotificationCompat
import androidx.core.app.NotificationManagerCompat
import androidx.core.content.ContextCompat
import com.cmms.maintenance.design.data.Notifier
import com.cmms.maintenance.design.data.Realtime
import com.cmms.maintenance.design.data.Session
import com.cmms.maintenance.design.i18n.s

class RealtimeService : Service() {
    private var refusedBySystem = false

    override fun onBind(intent: Intent?): IBinder? = null

    override fun onCreate() {
        super.onCreate()
        Session.init(this)
        Notifier.init()
        NotificationManagerCompat.from(this).createNotificationChannel(
            NotificationChannelCompat.Builder(SYNC_CHANNEL, NotificationManagerCompat.IMPORTANCE_MIN)
                .setName(s("SyncChannelName"))
                .setShowBadge(false)
                .build(),
        )
        try {
            startForeground(SYNC_ID, syncNotification())
        } catch (e: IllegalStateException) {
            Log.w(TAG, "foreground start refused", e)
            stopWithoutRestart()
        }
    }

    override fun onStartCommand(intent: Intent?, flags: Int, startId: Int): Int {
        if (refusedBySystem || !Session.isLoggedIn) {
            stopSelf()
            return START_NOT_STICKY
        }
        Realtime.start()
        return START_STICKY
    }

    // Android 15 allows a dataSync service 6 hours in the background and crashes the app if it stays.
    override fun onTimeout(startId: Int, fgsType: Int) = stopWithoutRestart()

    override fun onTaskRemoved(rootIntent: Intent?) {
        if (Session.isLoggedIn) scheduleRestart()
        super.onTaskRemoved(rootIntent)
    }

    override fun onDestroy() {
        Realtime.stop()
        if (Session.isLoggedIn && !refusedBySystem) scheduleRestart()
        super.onDestroy()
    }

    private fun stopWithoutRestart() {
        refusedBySystem = true
        stopSelf()
    }

    private fun scheduleRestart() {
        val restart = PendingIntent.getBroadcast(
            this, RESTART_RC,
            Intent(this, BootReceiver::class.java).setAction(BootReceiver.ACTION_RESTART),
            PendingIntent.FLAG_UPDATE_CURRENT or PendingIntent.FLAG_IMMUTABLE,
        )
        getSystemService(AlarmManager::class.java).set(
            AlarmManager.ELAPSED_REALTIME_WAKEUP,
            SystemClock.elapsedRealtime() + RESTART_DELAY_MS,
            restart,
        )
    }

    private fun syncNotification(): Notification = NotificationCompat.Builder(this, SYNC_CHANNEL)
        .setSmallIcon(android.R.drawable.stat_notify_sync)
        .setContentTitle(s("AppName"))
        .setContentText(s("SyncNotification"))
        .setOngoing(true)
        .setContentIntent(Notifier.openAppIntent(0))
        .build()

    companion object {
        private const val TAG = "RealtimeService"
        private const val SYNC_CHANNEL = "cmms_sync"
        private const val SYNC_ID = 1
        private const val RESTART_RC = 7
        private const val RESTART_DELAY_MS = 1_000L

        // Android 12+ refuses background starts, and Android 15 refuses this type at boot.
        fun start(context: Context) {
            try {
                ContextCompat.startForegroundService(context, Intent(context, RealtimeService::class.java))
            } catch (e: IllegalStateException) {
                Log.w(TAG, "background start refused", e)
            }
        }

        fun stop(context: Context) {
            context.stopService(Intent(context, RealtimeService::class.java))
        }
    }
}
