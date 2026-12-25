package com.cmms.maintenance.design.data

import android.Manifest
import android.annotation.SuppressLint
import android.app.PendingIntent
import android.content.Intent
import android.content.pm.PackageManager
import android.os.Build
import androidx.core.app.NotificationChannelCompat
import androidx.core.app.NotificationCompat
import androidx.core.app.NotificationManagerCompat
import androidx.core.content.ContextCompat
import com.cmms.maintenance.design.i18n.s

object Notifier {
    private const val CHANNEL_ID = "cmms_notifications"
    private const val GROUP_KEY = "cmms_notifications_group"
    private const val GROUP_SUMMARY_ID = 2_000_000_001
    private val postedIds = mutableSetOf<Int>()
    private var shownUnread: Int? = null

    private val manager get() = NotificationManagerCompat.from(Session.context)

    fun init() {
        manager.createNotificationChannel(
            NotificationChannelCompat.Builder(CHANNEL_ID, NotificationManagerCompat.IMPORTANCE_HIGH)
                .setName(s("NotifChannelName"))
                .build(),
        )
    }

    fun post(item: NotifItem) {
        if (!canPost()) return
        val id = item.id.toInt()
        postedIds += id
        show(id, item.title.ifEmpty { s("AppName") }, item.body) {
            setStyle(NotificationCompat.BigTextStyle().bigText(item.body))
        }
        shownUnread = null
        syncBadge()
    }

    // Only the group summary carries a number: MIUI adds up setNumber() across every notification.
    fun syncBadge() {
        val unread = AppState.unread
        if (unread == shownUnread || !canPost()) return
        shownUnread = unread
        if (unread > 0) {
            show(GROUP_SUMMARY_ID, s("AppName"), newNotificationsText(unread)) {
                setNumber(unread)
                setGroupSummary(true)
                setSilent(true)
            }
        } else {
            (postedIds + GROUP_SUMMARY_ID).forEach(manager::cancel)
            postedIds.clear()
        }
    }

    fun openAppIntent(requestCode: Int): PendingIntent {
        val context = Session.context
        val launch = context.packageManager.getLaunchIntentForPackage(context.packageName) ?: Intent()
        return PendingIntent.getActivity(
            context, requestCode, launch,
            PendingIntent.FLAG_UPDATE_CURRENT or PendingIntent.FLAG_IMMUTABLE,
        )
    }

    @SuppressLint("MissingPermission")
    private fun show(id: Int, title: String, body: String, customize: NotificationCompat.Builder.() -> Unit) {
        val notification = NotificationCompat.Builder(Session.context, CHANNEL_ID)
            .setSmallIcon(android.R.drawable.stat_notify_more)
            .setContentTitle(title)
            .setContentText(body)
            .setAutoCancel(true)
            .setGroup(GROUP_KEY)
            .setContentIntent(openAppIntent(id))
            .apply(customize)
            .build()
        manager.notify(id, notification)
    }

    private fun canPost(): Boolean = Build.VERSION.SDK_INT < Build.VERSION_CODES.TIRAMISU ||
        ContextCompat.checkSelfPermission(Session.context, Manifest.permission.POST_NOTIFICATIONS) == PackageManager.PERMISSION_GRANTED
}
