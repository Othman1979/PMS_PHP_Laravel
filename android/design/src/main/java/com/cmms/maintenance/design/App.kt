package com.cmms.maintenance.design

import android.Manifest
import android.content.Context
import android.content.Intent
import android.content.pm.PackageManager
import android.net.Uri
import android.os.Build
import android.os.PowerManager
import android.provider.Settings
import androidx.activity.compose.BackHandler
import androidx.activity.compose.rememberLauncherForActivityResult
import androidx.activity.result.contract.ActivityResultContracts
import androidx.compose.runtime.*
import androidx.compose.runtime.saveable.listSaver
import androidx.compose.runtime.saveable.rememberSaveable
import androidx.compose.ui.platform.LocalContext
import com.cmms.maintenance.design.data.AppState
import com.cmms.maintenance.design.data.Session
import com.cmms.maintenance.design.emp.DoneScreen
import com.cmms.maintenance.design.emp.FindScreen
import com.cmms.maintenance.design.emp.FormScreen
import com.cmms.maintenance.design.emp.MyRequestsScreen
import com.cmms.maintenance.design.i18n.LocalText
import com.cmms.maintenance.design.model.CmmsRequest
import com.cmms.maintenance.design.model.EquipCategory
import com.cmms.maintenance.design.model.Equipment
import com.cmms.maintenance.design.model.OpenRequest
import com.cmms.maintenance.design.model.ReqStatus
import com.cmms.maintenance.design.tech.TaskDetailScreen
import com.cmms.maintenance.design.tech.TasksScreen

private const val WEB_ACTIVITY = "com.cmms.maintenance.MainActivity"

private sealed interface Screen {
    data object Tasks : Screen
    data class TaskDetail(val id: Int) : Screen
    data object Find : Screen
    data class Form(val equipment: Equipment?) : Screen
    data class Done(val request: CmmsRequest) : Screen
    data object MyRequests : Screen
}

private fun homeScreen(): Screen = if (Session.role == "Technician") Screen.Tasks else Screen.Find

private val ScreenSaver = listSaver<Screen, Any>(
    save = { screen ->
        when (screen) {
            is Screen.TaskDetail -> listOf("detail", screen.id)
            is Screen.Form -> listOf("form") + screen.equipment?.let(::saveEquipment).orEmpty()
            Screen.MyRequests -> listOf("mine")
            else -> listOf("home")
        }
    },
    restore = { saved ->
        when (saved[0]) {
            "detail" -> Screen.TaskDetail(saved[1] as Int)
            "form" -> Screen.Form(if (saved.size > 1) restoreEquipment(saved.drop(1)) else null)
            "mine" -> Screen.MyRequests
            else -> homeScreen()
        }
    },
)

private fun saveEquipment(item: Equipment): List<Any> =
    listOf(
        item.id, item.code, item.givenName, item.dept.en, item.dept.ar, item.location, item.category.name, item.autoEscalates,
        item.openRequest?.number.orEmpty(), item.openRequest?.status?.name.orEmpty(),
    )

private fun restoreEquipment(saved: List<Any>) = Equipment(
    id = saved[0] as Int,
    code = saved[1] as String,
    givenName = saved[2] as String,
    dept = LocalText(saved[3] as String, saved[4] as String),
    location = saved[5] as String,
    category = EquipCategory.valueOf(saved[6] as String),
    autoEscalates = saved[7] as Boolean,
    openRequest = (saved[9] as String).ifEmpty { null }?.let { OpenRequest(saved[8] as String, ReqStatus.valueOf(it)) },
)

@Composable
fun App() {
    val context = LocalContext.current
    var screen by rememberSaveable(stateSaver = ScreenSaver) { mutableStateOf(homeScreen()) }
    AskNotificationPermission()

    if (!Session.isLoggedIn) {
        LoginScreen { login ->
            if (login.role == "Technician" || login.role == "Employee") {
                AppState.signIn(login)
                screen = homeScreen()
            } else {
                context.openWebApp()
            }
        }
        return
    }

    LaunchedEffect(Unit) {
        RealtimeService.start(context)
        AppState.refreshAll()
        context.askBatteryExemption()
    }

    BackHandler(enabled = screen != homeScreen()) { screen = homeScreen() }

    when (val current = screen) {
        Screen.Tasks -> TasksScreen(onOpen = { screen = Screen.TaskDetail(it) })
        is Screen.TaskDetail -> TaskDetailScreen(current.id, onBack = { screen = Screen.Tasks })
        Screen.Find -> FindScreen(
            onReport = { screen = Screen.Form(it) },
            onMyRequests = { screen = Screen.MyRequests },
        )
        is Screen.Form -> FormScreen(
            equipment = current.equipment,
            onMyRequests = { screen = Screen.MyRequests },
            onSent = { screen = Screen.Done(it) },
        )
        is Screen.Done -> DoneScreen(
            request = current.request,
            onMyRequests = { screen = Screen.MyRequests },
            onAnother = { screen = Screen.Form(current.request.equipment.takeUnless { current.request.isGeneral }) },
        )
        Screen.MyRequests -> MyRequestsScreen(onBack = { screen = Screen.Find })
    }
}

@Composable
private fun AskNotificationPermission() {
    val context = LocalContext.current
    val launcher = rememberLauncherForActivityResult(ActivityResultContracts.RequestPermission()) { }
    LaunchedEffect(Unit) {
        if (Build.VERSION.SDK_INT >= Build.VERSION_CODES.TIRAMISU &&
            context.checkSelfPermission(Manifest.permission.POST_NOTIFICATIONS) != PackageManager.PERMISSION_GRANTED
        ) {
            launcher.launch(Manifest.permission.POST_NOTIFICATIONS)
        }
    }
}

private fun Context.openWebApp() {
    val intent = Intent().setClassName(packageName, WEB_ACTIVITY)
    if (intent.resolveActivity(packageManager) != null) startActivity(intent)
}

private fun Context.askBatteryExemption() {
    if (Session.batteryAsked) return
    if (getSystemService(PowerManager::class.java).isIgnoringBatteryOptimizations(packageName)) return
    Session.batteryAsked = true
    runCatching {
        startActivity(Intent(Settings.ACTION_REQUEST_IGNORE_BATTERY_OPTIMIZATIONS, Uri.parse("package:$packageName")))
    }
}
