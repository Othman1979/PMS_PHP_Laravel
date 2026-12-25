package com.cmms.maintenance.design.tech

import androidx.compose.foundation.layout.*
import androidx.compose.runtime.*
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp
import com.cmms.maintenance.design.data.Api
import com.cmms.maintenance.design.data.ApiException
import com.cmms.maintenance.design.data.AppState
import com.cmms.maintenance.design.i18n.Lang
import com.cmms.maintenance.design.i18n.s
import com.cmms.maintenance.design.model.CmmsRequest
import com.cmms.maintenance.design.model.ReqStatus
import com.cmms.maintenance.design.ui.*
import kotlinx.coroutines.launch
import org.json.JSONObject

private val ACCESS_LOST = setOf(401, 403, 404)
private const val CHANGED_MEANWHILE = 409

internal class Submit(val busy: Boolean, private val send: (String, JSONObject, () -> Unit) -> Unit) {
    operator fun invoke(action: String, data: JSONObject = JSONObject(), onSuccess: () -> Unit = {}) = send(action, data, onSuccess)
}

@Composable
fun TaskDetailScreen(id: Int, onBack: () -> Unit) {
    val listed = (AppState.tasks.orEmpty() + AppState.done).find { it.id == id }
    val opened = remember(id) { listed }
    var detail by remember(id) { mutableStateOf<CmmsRequest?>(null) }
    var optionsLoaded by remember { mutableStateOf(false) }
    var busy by remember { mutableStateOf(false) }
    var loadError by remember { mutableStateOf<String?>(null) }
    var submitError by remember { mutableStateOf<String?>(null) }
    var revision by remember { mutableIntStateOf(0) }
    var reload by remember { mutableIntStateOf(0) }
    val scope = rememberCoroutineScope()

    LaunchedEffect(id, AppState.taskSyncs, reload, Lang.isRtl) {
        val startedAt = revision
        try {
            val fresh = Api.request(id)
            if (startedAt == revision) detail = fresh
            if (!optionsLoaded) {
                AppState.loadOptions()
                optionsLoaded = true
            }
            if (startedAt == revision) loadError = null
        } catch (e: ApiException) {
            if (startedAt == revision) {
                loadError = e.message
                if (e.code in ACCESS_LOST) detail = null
            }
        }
    }

    val submit = Submit(busy) { action, data, onSuccess ->
        if (busy) return@Submit
        busy = true
        submitError = null
        revision++
        scope.launch {
            try {
                detail = Api.mutate(id, action, data)
                onSuccess()
                AppState.refreshTasks()
            } catch (e: ApiException) {
                submitError = e.message
                if (e.code == CHANGED_MEANWHILE) detail = requestOrNull(id)
                if (e.code in ACCESS_LOST) detail = null
            } finally {
                busy = false
            }
        }
    }

    val error = submitError ?: loadError
    val options = AppState.options
    val request = detail
    TechPage {
        item { HeaderRow(request ?: listed ?: opened, onBack) }
        if (error != null) {
            item {
                ErrorText(error)
                CmmsOutlineButton(s("Retry"), { submitError = null; reload++ }, enabled = !busy)
            }
        }
        if (request == null) {
            if (error == null) item { BodyText(s("Loading"), fontSize = 14.5.sp) }
            return@TechPage
        }
        if (request.isReopened || request.status == ReqStatus.Reopened) item { ReopenedAlert() }
        item { DetailsCard(request) }
        if (request.team.size > 1) item { TeamCard(request.team) }
        if (request.attachments.isNotEmpty()) item { AttachmentsCard(request.attachments) }
        item(key = "actions-$id") { ActionsCard(request, options?.postponeReasons.orEmpty(), submit) }
        if (options != null && request.isLead && (request.status == ReqStatus.InProgress || request.status == ReqStatus.WaitingParts)) {
            item(key = "complete-$id") { CompleteCard(request, options, submit) }
        }
        if (request.status != ReqStatus.Cancelled) item(key = "comment-$id") { CommentCard(submit) }
        if (error != null) item { ErrorText(error) }
        item { TimelineCard(request.timeline) }
    }
}

private suspend fun requestOrNull(id: Int): CmmsRequest? = try {
    Api.request(id)
} catch (e: ApiException) {
    null
}

@Composable
private fun HeaderRow(request: CmmsRequest?, onBack: () -> Unit) {
    Row(verticalAlignment = Alignment.Top) {
        Column(Modifier.weight(1f)) {
            if (request != null) {
                BodyText(request.number, fontSize = 18.sp, weight = FontWeight.Bold)
                Spacer(Modifier.height(6.dp))
                Row(horizontalArrangement = Arrangement.spacedBy(6.dp), verticalAlignment = Alignment.CenterVertically) {
                    StatusBadge(request.status)
                    PriorityBadge(request)
                    DueBadge(request)
                }
            }
        }
        CmmsOutlineButton(s("Back"), onBack, icon = CmmsIcons.Back, color = CmmsMuted)
    }
}
