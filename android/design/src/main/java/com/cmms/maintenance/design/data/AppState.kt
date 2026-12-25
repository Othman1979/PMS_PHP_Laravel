package com.cmms.maintenance.design.data

import android.util.Log
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableIntStateOf
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.setValue
import com.cmms.maintenance.design.RealtimeService
import com.cmms.maintenance.design.i18n.Lang
import com.cmms.maintenance.design.i18n.s
import com.cmms.maintenance.design.model.CmmsRequest
import com.cmms.maintenance.design.model.Equipment
import com.cmms.maintenance.design.model.RequestOptions
import kotlinx.coroutines.CoroutineExceptionHandler
import kotlinx.coroutines.CoroutineScope
import kotlinx.coroutines.Dispatchers
import kotlinx.coroutines.Job
import kotlinx.coroutines.SupervisorJob
import kotlinx.coroutines.cancelChildren
import kotlinx.coroutines.launch

object AppState {
    private const val SUMMARY_ID = 2_000_000_000L

    private val scope = CoroutineScope(
        SupervisorJob() + Dispatchers.Main.immediate + CoroutineExceptionHandler { _, e -> Log.w("AppState", "refresh failed", e) },
    )
    private var tasksJob: Job? = null
    private var mineJob: Job? = null
    private var notificationsJob: Job? = null

    var tasks by mutableStateOf<List<CmmsRequest>?>(null)
        private set
    var done by mutableStateOf<List<CmmsRequest>>(emptyList())
        private set
    var tasksFailed by mutableStateOf(false)
        private set
    var taskSyncs by mutableIntStateOf(0)
        private set

    var myRequests by mutableStateOf<List<CmmsRequest>?>(null)
        private set
    var myRequestsFailed by mutableStateOf(false)
        private set

    var unread by mutableIntStateOf(0)
        private set
    var options by mutableStateOf<RequestOptions?>(null)
        private set
    var departmentEquipment: List<Equipment> = emptyList()
        private set
    var sessionExpired by mutableStateOf(false)
        private set

    fun signIn(login: LoginResult.Ok) {
        sessionExpired = false
        Session.saveLogin(login)
    }

    fun signOut() {
        Realtime.stop()
        Session.clearLogin()
        RealtimeService.stop(Session.context)
        clear()
    }

    fun expireSession(token: String) {
        if (token != Session.token) return
        signOut()
        sessionExpired = true
    }

    fun toggleLanguage() {
        Lang.current = if (Lang.isRtl) "en" else "ar"
        Session.language = Lang.current
        if (Session.isLoggedIn) refreshAll()
    }

    fun refreshAll() {
        refreshNotifications()
        refreshRequests()
    }

    fun refreshRequests() {
        if (Session.role == "Technician") refreshTasks() else refreshMine()
    }

    fun refreshTasks() {
        tasksJob = tasksJob.orLaunch {
            val lists = Api.tasks()
            tasksFailed = lists == null
            if (lists != null) {
                tasks = lists.open
                done = lists.done
                taskSyncs++
            }
        }
    }

    fun refreshMine() {
        mineJob = mineJob.orLaunch {
            val items = Api.myRequests()
            myRequestsFailed = items == null
            if (items != null) myRequests = items
        }
    }

    fun refreshNotifications() {
        notificationsJob = notificationsJob.orLaunch {
            val page = Api.notifications() ?: return@orLaunch
            unread = page.unread
            Notifier.syncBadge()
            announce(page.items.filter { it.id > Session.lastNotifId && !it.read })
            val newest = page.items.maxOfOrNull { it.id } ?: 0L
            if (newest > Session.lastNotifId) Session.lastNotifId = newest
        }
    }

    fun markAllRead() {
        scope.launch { if (Api.markAllNotificationsRead()) refreshNotifications() }
    }

    suspend fun loadOptions() {
        options = Api.options()
    }

    suspend fun findEquipment(query: String): List<Equipment> {
        val found = Api.equipment(query)
        if (query.isBlank()) departmentEquipment = found
        return found
    }

    // MIUI mutes an app that posts several alerts at once, so a burst becomes one notification.
    private fun announce(fresh: List<NotifItem>) {
        when (fresh.size) {
            0 -> return
            1 -> Notifier.post(fresh.first())
            else -> Notifier.post(NotifItem(SUMMARY_ID, newNotificationsText(fresh.size), fresh.first().title, read = false))
        }
    }

    private fun Job?.orLaunch(block: suspend () -> Unit): Job =
        this?.takeIf { it.isActive } ?: scope.launch { block() }

    private fun clear() {
        scope.coroutineContext.cancelChildren()
        tasks = null
        done = emptyList()
        tasksFailed = false
        myRequests = null
        myRequestsFailed = false
        unread = 0
        options = null
        departmentEquipment = emptyList()
        Notifier.syncBadge()
    }
}

internal fun newNotificationsText(count: Int): String = s("NewNotifications").replace("{n}", "$count")
