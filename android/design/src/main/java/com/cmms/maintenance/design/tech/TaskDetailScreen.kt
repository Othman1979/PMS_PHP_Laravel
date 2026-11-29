package com.cmms.maintenance.design.tech

import android.content.Intent
import android.net.Uri
import androidx.compose.runtime.LaunchedEffect
import androidx.compose.runtime.rememberCoroutineScope
import androidx.compose.ui.platform.LocalContext
import com.cmms.maintenance.design.Api
import com.cmms.maintenance.design.ApiException
import com.cmms.maintenance.design.AppState
import com.cmms.maintenance.design.Session
import com.cmms.maintenance.design.model.RequestOptions
import com.cmms.maintenance.design.ui.CmmsDanger
import kotlinx.coroutines.CancellationException
import kotlinx.coroutines.launch
import org.json.JSONArray
import org.json.JSONObject
import androidx.compose.foundation.background
import androidx.compose.foundation.border
import androidx.compose.foundation.clickable
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.Spacer
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.height
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.layout.width
import androidx.compose.foundation.lazy.LazyColumn
import androidx.compose.foundation.shape.CircleShape
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.material3.Icon
import androidx.compose.material3.Switch
import androidx.compose.material3.SwitchDefaults
import androidx.compose.material3.Text
import androidx.compose.runtime.Composable
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.saveable.rememberSaveable
import androidx.compose.runtime.setValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.clip
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.text.style.TextOverflow
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp
import com.cmms.maintenance.design.Lang
import com.cmms.maintenance.design.model.Mock
import com.cmms.maintenance.design.model.CmmsRequest
import com.cmms.maintenance.design.model.ReqStatus
import com.cmms.maintenance.design.model.TimelineEntry
import com.cmms.maintenance.design.s
import com.cmms.maintenance.design.ui.Badge
import com.cmms.maintenance.design.ui.DueBadge
import com.cmms.maintenance.design.ui.KeyVal
import com.cmms.maintenance.design.ui.CmmsBackground
import com.cmms.maintenance.design.ui.CmmsBorder
import com.cmms.maintenance.design.ui.CmmsButton
import com.cmms.maintenance.design.ui.CmmsCard
import com.cmms.maintenance.design.ui.CmmsControlBorder
import com.cmms.maintenance.design.ui.CmmsDark
import com.cmms.maintenance.design.ui.CmmsDropdown
import com.cmms.maintenance.design.ui.CmmsField
import com.cmms.maintenance.design.ui.CmmsIcons
import com.cmms.maintenance.design.ui.CmmsInfo
import com.cmms.maintenance.design.ui.CmmsLight
import com.cmms.maintenance.design.ui.CmmsMuted
import com.cmms.maintenance.design.ui.CmmsOrange
import com.cmms.maintenance.design.ui.CmmsOutlineButton
import com.cmms.maintenance.design.ui.CmmsPrimary
import com.cmms.maintenance.design.ui.CmmsPrimaryEmphasis
import com.cmms.maintenance.design.ui.CmmsPrimaryLight
import com.cmms.maintenance.design.ui.CmmsSuccess
import com.cmms.maintenance.design.ui.CmmsText
import com.cmms.maintenance.design.ui.CmmsWarning
import com.cmms.maintenance.design.ui.PriorityBadge
import com.cmms.maintenance.design.ui.SectionTitle
import com.cmms.maintenance.design.ui.StatusBadge
import com.cmms.maintenance.design.ui.TechTitleBar

private typealias SubmitAction = (String, JSONObject, () -> Unit) -> Unit

@Composable
fun TaskDetailScreen(request: CmmsRequest, onBack: () -> Unit, onLogout: () -> Unit) {
    var detail by remember(request.id) { mutableStateOf<CmmsRequest?>(null) }
    var options by remember { mutableStateOf<RequestOptions?>(null) }
    var busy by remember { mutableStateOf(false) }
    var error by remember { mutableStateOf<String?>(null) }
    var revision by remember { mutableStateOf(0) }
    var reload by remember { mutableStateOf(0) }
    val scope = rememberCoroutineScope()
    LaunchedEffect(request.id, AppState.tasks, AppState.done, reload, Lang.isRtl) {
        val version = revision
        try {
            val fresh = Api.request(request.id)
            val catalog = Api.options()
            if (version == revision) { detail = fresh; options = catalog; error = null }
        } catch (e: Exception) {
            if (e is CancellationException) throw e
            if (version == revision) { error = e.message; if (e is ApiException && e.code in listOf(401, 403, 404)) detail = null }
        }
    }
    val submit: SubmitAction = { action, data, onSuccess ->
        if (!busy) {
            busy = true
            error = null
            revision++
            scope.launch {
                try {
                    detail = Api.mutate(request.id, action, data)
                    onSuccess()
                    AppState.refreshTasks()
                } catch (e: Exception) {
                    if (e is CancellationException) throw e
                    error = e.message
                    if (e is ApiException && e.code == 409) detail = try { Api.request(request.id) } catch (refreshError: Exception) {
                        if (refreshError is CancellationException) throw refreshError
                        null
                    }
                    if (e is ApiException && e.code in listOf(401, 403, 404)) detail = null
                } finally { busy = false }
            }
        }
    }
    Column(Modifier.fillMaxSize().background(CmmsBackground)) {
        TechTitleBar(
            onLang = { Lang.toggle() },
            onLogout = onLogout,
            nameEn = com.cmms.maintenance.design.Session.displayName ?: Mock.technicianNameEn,
            nameAr = com.cmms.maintenance.design.Session.displayName ?: Mock.technicianNameAr,
        )
        LazyColumn(
            modifier = Modifier.fillMaxSize(),
            contentPadding = androidx.compose.foundation.layout.PaddingValues(12.dp),
            verticalArrangement = Arrangement.spacedBy(10.dp),
        ) {
            item { HeaderRow(detail ?: request, onBack) }
            error?.let { message -> item {
                Text(message, color = CmmsDanger)
                CmmsOutlineButton(s("Retry"), { reload++ }, enabled = !busy)
            } }
            if (detail == null && error == null) item { Text(s("Loading")) }
            val current = detail
            if (current != null) {
            if (current.isReopened || current.status == ReqStatus.Reopened) {
                item { ReopenedAlert() }
            }
            item { DetailsCard(current) }
            if (current.team.size > 1) item { TeamCard(current) }
            if (current.attachments.isNotEmpty()) item { AttachmentsCard(current) }
            item { ActionsCard(current, options, busy, submit) }
            if (current.isLead && (current.status == ReqStatus.InProgress || current.status == ReqStatus.WaitingParts) && options != null) {
                item(key = "complete-${current.id}") { CompleteCard(current, options!!, busy, submit) }
            }
            if (current.status != ReqStatus.Cancelled) item(key = "comment-${current.id}") { CommentCard(busy, submit) }
            error?.let { message -> item { Text(message, color = CmmsDanger) } }
            item { TimelineCard(current) }
            }
            item { Spacer(Modifier.height(12.dp)) }
        }
    }
}

@Composable
private fun HeaderRow(request: CmmsRequest, onBack: () -> Unit) {
    Row(verticalAlignment = Alignment.Top) {
        Column(Modifier.weight(1f)) {
            Text(request.number, fontSize = 18.sp, fontWeight = FontWeight.Bold, color = CmmsText)
            Spacer(Modifier.height(6.dp))
            Row(horizontalArrangement = Arrangement.spacedBy(6.dp), verticalAlignment = Alignment.CenterVertically) {
                StatusBadge(request.status)
                PriorityBadge(request)
                request.dueLabel?.let { DueBadge(it, request.dueOverdue) }
            }
        }
        CmmsOutlineButton(text = s("Back"), onClick = onBack, icon = CmmsIcons.Back, color = CmmsMuted)
    }
}

@Composable
private fun ReopenedAlert() {
    Row(
        Modifier
            .fillMaxWidth()
            .clip(RoundedCornerShape(8.dp))
            .background(Color(0xFFF8D7DA))
            .padding(12.dp),
    ) {
        Icon(CmmsIcons.AlertTriangle, contentDescription = null, tint = com.cmms.maintenance.design.ui.CmmsDanger, modifier = Modifier.size(18.dp))
        Spacer(Modifier.width(8.dp))
        Text(s("NotResolvedNextStep"), fontSize = 12.5.sp, color = Color(0xFF842029), lineHeight = 18.sp)
    }
}

@Composable
private fun DetailsCard(r: CmmsRequest) {
    val context = LocalContext.current
    CmmsCard {
        SectionTitle(s("RequestDetails"))
        Spacer(Modifier.height(8.dp))
        KeyVal(s("Description")) {
            Text(r.description, fontSize = 13.sp, color = CmmsText, lineHeight = 18.sp)
        }
        KeyVal(s("Department")) { Text(r.equipment.dept, fontSize = 13.sp, color = CmmsText) }
        KeyVal(s("Equipment")) {
            Column {
                Text(r.equipment.name, fontSize = 13.sp, color = CmmsText, fontWeight = FontWeight.Medium)
                Row(verticalAlignment = Alignment.CenterVertically) {
                    Icon(CmmsIcons.Pin, contentDescription = null, tint = CmmsMuted, modifier = Modifier.size(12.dp))
                    Spacer(Modifier.width(2.dp))
                    Text(r.equipment.location, fontSize = 12.sp, color = CmmsMuted)
                }
            }
        }
        KeyVal(s("Requester")) {
            Row(verticalAlignment = Alignment.CenterVertically) {
                Box(
                    Modifier.size(24.dp).clip(CircleShape).background(CmmsPrimaryLight),
                    contentAlignment = Alignment.Center,
                ) {
                    Text(r.requesterInitial.ifEmpty { "U" }, fontSize = 11.sp, fontWeight = FontWeight.Bold, color = CmmsPrimaryEmphasis)
                }
                Spacer(Modifier.width(6.dp))
                Text(r.requester, fontSize = 13.sp, color = CmmsText, modifier = Modifier.weight(1f))
                if (r.phone.isNotBlank()) CmmsOutlineButton(text = s("Call"), onClick = {
                    val intent = Intent(Intent.ACTION_DIAL, Uri.fromParts("tel", r.phone, null))
                    runCatching { context.startActivity(intent) }
                }, icon = CmmsIcons.Phone, minHeight = 30.dp)
            }
        }
        KeyVal(s("CreatedAt")) {
            Column {
                Text(r.createdAt, fontSize = 13.sp, color = CmmsText)
                Text(r.createdAgo, fontSize = 11.5.sp, color = CmmsMuted)
            }
        }
        r.dueLabel?.let { due ->
            KeyVal(s("DueAt")) { DueBadge(due, r.dueOverdue) }
        }
        KeyVal(s("AssignedTo")) {
            Column {
                Text(r.technicianName, fontSize = 13.sp, color = CmmsText)
                Text(r.assignedAgo, fontSize = 11.5.sp, color = CmmsMuted)
            }
        }
        if (r.foodSafety) {
            KeyVal(s("FoodSafetyImpact")) {
                Row(verticalAlignment = Alignment.CenterVertically) {
                    Icon(CmmsIcons.AlertTriangle, contentDescription = null, tint = CmmsWarning, modifier = Modifier.size(14.dp))
                    Spacer(Modifier.width(4.dp))
                    Text(s("Yes"), fontSize = 13.sp, color = CmmsText, fontWeight = FontWeight.Medium)
                }
            }
        }
        if (r.status == ReqStatus.Completed || r.status == ReqStatus.Closed) {
            KeyVal(s("CompletedAt")) { Text(r.completedAt, fontSize = 13.sp, color = CmmsText) }
            KeyVal(s("Cost")) {
                Row(horizontalArrangement = Arrangement.spacedBy(10.dp)) {
                    Text("${s("CostLabor")}: ${r.costLabor}", fontSize = 12.5.sp, color = CmmsMuted)
                    Text("${s("TotalCost")}: ${r.costLabor + r.costParts}", fontSize = 12.5.sp, color = CmmsText, fontWeight = FontWeight.SemiBold)
                }
            }
            KeyVal(s("ResolutionNotes")) {
                Text(
                    r.resolution,
                    fontSize = 13.sp, color = CmmsText, lineHeight = 18.sp,
                )
            }
        }
    }
}

@Composable
private fun AttachmentsCard(request: CmmsRequest) {
    val context = LocalContext.current
    CmmsCard {
        SectionTitle(s("Attachments"))
        Spacer(Modifier.height(8.dp))
        request.attachments.forEach { attachment ->
            CmmsOutlineButton(attachment.name, {
                val uri = Uri.parse(attachment.url)
                if (uri.scheme in listOf("https", "http")) runCatching { context.startActivity(Intent(Intent.ACTION_VIEW, uri)) }
            }, icon = CmmsIcons.Camera)
            Spacer(Modifier.height(6.dp))
        }
    }
}

@Composable
private fun TeamCard(request: CmmsRequest) {
    CmmsCard {
        SectionTitle(s("RequestTeam"))
        request.team.forEach { member ->
            Spacer(Modifier.height(8.dp))
            Text(member.name, fontSize = 13.sp, color = CmmsText, fontWeight = FontWeight.SemiBold)
            Text(listOf(s(if (member.isLead) "LeadTechnician" else "Participant"), member.specialty)
                .filter { it.isNotBlank() }.joinToString(" · "), fontSize = 12.sp, color = CmmsMuted)
            if (member.confirmed) Text(s("ParticipationConfirmed"), fontSize = 11.sp, color = CmmsMuted)
            if (member.worked) Text(s("ActualParticipant"), fontSize = 11.sp, color = CmmsSuccess)
        }
    }
}

@Composable
private fun ActionsCard(request: CmmsRequest, options: RequestOptions?, busy: Boolean, submit: SubmitAction) {
    if (!request.isLead) {
        CmmsCard {
            Text(s("LeadControlsWorkflow"), fontSize = 13.sp, color = CmmsMuted)
            val member = request.team.firstOrNull { it.id == Session.userId }
            if (member != null && !member.confirmed && request.status !in listOf(ReqStatus.Completed, ReqStatus.Closed, ReqStatus.Cancelled)) {
                Spacer(Modifier.height(8.dp))
                CmmsButton(s("ConfirmParticipation"), { submit("participate", JSONObject()) {} }, enabled = !busy)
            }
        }
        return
    }
    var note by remember { mutableStateOf("") }
    var postponeReason by remember(request.id) { mutableStateOf<Int?>(null) }
    val reasons = options?.postponeReasons.orEmpty()
    CmmsCard {
        SectionTitle(s("Actions"))
        Spacer(Modifier.height(8.dp))
        when (request.status) {
            ReqStatus.Assigned -> {
                CmmsButton(
                    text = s("AcceptAndStart"),
                    onClick = { submit("actions/accept-start", JSONObject()) {} },
                    enabled = !busy,
                    icon = CmmsIcons.Play,
                    bg = CmmsWarning,
                    fg = CmmsDark,
                    modifier = Modifier.fillMaxWidth(),
                    minHeight = 48.dp,
                )
                Text(s("AcceptAndStartHint"), fontSize = 11.5.sp, color = CmmsMuted, modifier = Modifier.padding(top = 6.dp))
                Spacer(Modifier.height(8.dp))
                CmmsOutlineButton(
                    text = s("AcceptOnly"),
                    onClick = { submit("actions/accept", JSONObject()) {} },
                    enabled = !busy,
                    color = CmmsMuted,
                    modifier = Modifier.fillMaxWidth(),
                )
            }
            ReqStatus.Accepted -> {
                CmmsButton(
                    text = s("StartWork"),
                    onClick = { submit("actions/start", JSONObject()) {} },
                    enabled = !busy,
                    icon = CmmsIcons.Play,
                    modifier = Modifier.fillMaxWidth(),
                    minHeight = 48.dp,
                )
                Text(s("StartHint"), fontSize = 11.5.sp, color = CmmsMuted, modifier = Modifier.padding(top = 6.dp))
            }
            ReqStatus.InProgress -> {
                if (reasons.isNotEmpty()) {
                    CmmsDropdown(
                        label = "${s("PostponeReason")} *",
                        options = reasons.map { "${it.id} · ${it.label}" },
                        selected = reasons.firstOrNull { it.id == postponeReason }?.let { "${it.id} · ${it.label}" },
                        onSelect = { postponeReason = it.substringBefore(" · ").toInt() },
                    )
                    Spacer(Modifier.height(8.dp))
                }
                CmmsButton(
                    text = s("Postpone"),
                    onClick = { submit("actions/wait-parts", JSONObject().put("postpone_reason_id", postponeReason).put("note", note)) { note = "" } },
                    enabled = !busy && (reasons.isEmpty() || postponeReason != null),
                    icon = CmmsIcons.Package,
                    bg = CmmsOrange,
                    modifier = Modifier.fillMaxWidth(),
                )
                Spacer(Modifier.height(10.dp))
                CmmsField(value = note, onValue = { note = it }, placeholder = s("ProgressNotePlaceholder"), minHeight = 42.dp)
                Spacer(Modifier.height(8.dp))
                CmmsOutlineButton(text = s("AddNote"), onClick = { submit("comments", JSONObject().put("note", note)) { note = "" } }, enabled = !busy && note.isNotBlank(), icon = CmmsIcons.Plus, color = CmmsPrimary)
            }
            ReqStatus.WaitingParts -> {
                CmmsButton(
                    text = s("ResumeWork"),
                    onClick = { submit("actions/resume", JSONObject()) {} },
                    enabled = !busy,
                    icon = CmmsIcons.Play,
                    bg = CmmsSuccess,
                    modifier = Modifier.fillMaxWidth(),
                )
                Spacer(Modifier.height(10.dp))
                CmmsField(value = note, onValue = { note = it }, placeholder = s("ProgressNotePlaceholder"), minHeight = 42.dp)
                Spacer(Modifier.height(8.dp))
                CmmsOutlineButton(text = s("AddNote"), onClick = { submit("comments", JSONObject().put("note", note)) { note = "" } }, enabled = !busy && note.isNotBlank(), icon = CmmsIcons.Plus, color = CmmsPrimary)
            }
            ReqStatus.Completed -> {
                Row(verticalAlignment = Alignment.CenterVertically) {
                    Icon(CmmsIcons.Clock, contentDescription = null, tint = CmmsMuted, modifier = Modifier.size(16.dp))
                    Spacer(Modifier.width(6.dp))
                    Text(s("CompletedAwaitingConfirmation"), fontSize = 12.5.sp, color = CmmsMuted)
                }
            }
            else -> {}
        }
    }
}

@Composable
private fun CompleteCard(request: CmmsRequest, options: RequestOptions, busy: Boolean, submit: SubmitAction) {
    var resolution by rememberSaveable(request.id) { mutableStateOf("") }
    var techNotes by rememberSaveable(request.id) { mutableStateOf("") }
    var repairAction by rememberSaveable(request.id) { mutableStateOf<Int?>(null) }
    var showMore by rememberSaveable(request.id) { mutableStateOf(false) }
    var tempRepair by rememberSaveable(request.id) { mutableStateOf(false) }
    var permDue by rememberSaveable(request.id) { mutableStateOf("") }
    var faultType by rememberSaveable(request.id) { mutableStateOf<Int?>(null) }
    var faultCause by rememberSaveable(request.id) { mutableStateOf<Int?>(null) }
    var partQuery by rememberSaveable(request.id) { mutableStateOf("") }
    var addedParts by rememberSaveable(request.id) { mutableStateOf(mapOf<Int, Int>()) }
    val checked = rememberSaveable(request.id) { mutableStateOf(emptySet<Int>()) }
    var workers by rememberSaveable(request.id) { mutableStateOf(request.team.filter { it.isLead }.map { it.id }.toSet()) }

    CmmsCard {
        SectionTitle(s("MarkComplete"))
        Text(s("CompleteHint"), fontSize = 11.5.sp, color = CmmsMuted)
        Spacer(Modifier.height(10.dp))

        if (request.team.size > 1) {
            Text(s("ConfirmActualParticipants"), fontSize = 13.sp, color = CmmsText, fontWeight = FontWeight.SemiBold)
            request.team.forEach { member ->
                Row(verticalAlignment = Alignment.CenterVertically) {
                    androidx.compose.material3.Checkbox(
                        checked = member.id in workers,
                        onCheckedChange = { on -> workers = if (on) workers + member.id else workers - member.id },
                        enabled = !busy,
                    )
                    Text(member.name, fontSize = 13.sp, color = CmmsText)
                }
            }
            Spacer(Modifier.height(8.dp))
        }

        if (request.checklist.isNotEmpty()) {
            request.checklist.forEach { item ->
                Row(
                    verticalAlignment = Alignment.CenterVertically,
                    modifier = Modifier.padding(vertical = 3.dp),
                ) {
                    androidx.compose.material3.Checkbox(
                        checked = checked.value.contains(item.id),
                        onCheckedChange = { on ->
                            checked.value = if (on) checked.value + item.id else checked.value - item.id
                        },
                        colors = androidx.compose.material3.CheckboxDefaults.colors(checkedColor = CmmsPrimary),
                    )
                    Text(item.label, fontSize = 13.sp, color = CmmsText)
                }
            }
            Spacer(Modifier.height(8.dp))
        }

        CmmsDropdown(
            label = s("FaultType"),
            options = options.faultTypes.map { "${it.id} · ${it.label}" },
            selected = options.faultTypes.firstOrNull { it.id == faultType }?.let { "${it.id} · ${it.label}" },
            onSelect = { faultType = it.substringBefore(" · ").toInt() },
        )
        Spacer(Modifier.height(8.dp))
        CmmsDropdown(
            label = s("FaultCause"),
            options = options.faultCauses.map { "${it.id} · ${it.label}" },
            selected = options.faultCauses.firstOrNull { it.id == faultCause }?.let { "${it.id} · ${it.label}" },
            onSelect = { faultCause = it.substringBefore(" · ").toInt() },
        )
        Spacer(Modifier.height(10.dp))

        val actions = options.repairActions
        if (actions.isNotEmpty()) {
            CmmsDropdown(
                label = "${s("RepairAction")} *",
                options = actions.map { "${it.id} · ${it.label}" },
                selected = actions.firstOrNull { it.id == repairAction }?.let { "${it.id} · ${it.label}" },
                onSelect = { repairAction = it.substringBefore(" · ").toInt() },
            )
            Spacer(Modifier.height(8.dp))
            CmmsField(value = resolution, onValue = { resolution = it }, placeholder = s("NoteOptional"), singleLine = false, minHeight = 48.dp)
        } else {
            Text("${s("ResolutionNotes")} *", fontSize = 11.sp, color = CmmsMuted, fontWeight = FontWeight.Medium)
            Spacer(Modifier.height(4.dp))
            CmmsField(value = resolution, onValue = { resolution = it }, placeholder = s("ResolutionNotes"), singleLine = false, minHeight = 72.dp)
        }
        Spacer(Modifier.height(10.dp))
        CmmsOutlineButton(
            text = (if (showMore) "▾ " else "▸ ") + s("MoreDetails"),
            onClick = { showMore = !showMore },
            color = CmmsPrimary,
            modifier = Modifier.fillMaxWidth(),
        )
        if (showMore) {
        Spacer(Modifier.height(8.dp))
        Text(s("TechnicianNotes"), fontSize = 11.sp, color = CmmsMuted, fontWeight = FontWeight.Medium)
        Spacer(Modifier.height(4.dp))
        CmmsField(value = techNotes, onValue = { techNotes = it }, placeholder = s("TechnicianNotes"), singleLine = false, minHeight = 56.dp)
        Spacer(Modifier.height(10.dp))

        Row(verticalAlignment = Alignment.CenterVertically) {
            Switch(
                checked = tempRepair,
                onCheckedChange = { tempRepair = it },
                colors = SwitchDefaults.colors(checkedTrackColor = CmmsPrimary),
            )
            Spacer(Modifier.width(8.dp))
            Column(Modifier.weight(1f)) {
                Text(s("TemporaryRepair"), fontSize = 13.sp, fontWeight = FontWeight.Medium, color = CmmsText)
                Text(s("TemporaryRepairHint"), fontSize = 11.sp, color = CmmsMuted, lineHeight = 15.sp)
            }
        }
        if (tempRepair) {
            Spacer(Modifier.height(6.dp))
            CmmsField(value = permDue, onValue = { permDue = it }, placeholder = "${s("PermanentRepairDue")} (YYYY-MM-DD)")
        }
        Spacer(Modifier.height(12.dp))

        SectionTitle(s("SparePartsUsed"))
        Spacer(Modifier.height(6.dp))
        addedParts.forEach { (id, qty) ->
            Row(
                Modifier.fillMaxWidth().padding(vertical = 4.dp),
                verticalAlignment = Alignment.CenterVertically,
            ) {
                Icon(CmmsIcons.Package, contentDescription = null, tint = CmmsMuted, modifier = Modifier.size(16.dp))
                Spacer(Modifier.width(6.dp))
                Text(request.spareParts.firstOrNull { it.id == id }?.name ?: "#$id", fontSize = 13.sp, color = CmmsText, modifier = Modifier.weight(1f))
                CmmsField("$qty", { value -> value.toIntOrNull()?.let { addedParts = addedParts + (id to it) } }, placeholder = s("Quantity"), modifier = Modifier.width(64.dp))
                CmmsOutlineButton("×", { addedParts = addedParts - id })
            }
        }
        Row(verticalAlignment = Alignment.CenterVertically) {
            CmmsField(
                value = partQuery,
                onValue = { partQuery = it },
                placeholder = s("SearchPartPlaceholder"),
                modifier = Modifier.weight(1f),
            )
        }
        if (partQuery.isNotBlank()) request.spareParts.filter { it.name.contains(partQuery, true) }.take(10).forEach { part ->
            CmmsOutlineButton("${part.name} (${part.quantity})", {
                addedParts = addedParts + (part.id to ((addedParts[part.id] ?: 0) + 1))
                partQuery = ""
            }, icon = CmmsIcons.Plus)
        }
        }
        Spacer(Modifier.height(14.dp))
        CmmsButton(
            text = s(if (busy) "Loading" else "MarkComplete"),
            enabled = !busy && (if (actions.isNotEmpty()) repairAction != null else resolution.isNotBlank()) && (request.team.size <= 1 || workers.isNotEmpty()),
            onClick = {
                val parts = JSONArray()
                addedParts.forEach { (id, qty) -> parts.put(JSONObject().put("spare_part_id", id).put("quantity", qty)) }
                val check = JSONObject()
                request.checklist.forEach { check.put(it.id.toString(), it.id in checked.value) }
                submit("complete", JSONObject().put("resolution_notes", resolution).put("technician_notes", techNotes)
                    .put("repair_action_id", repairAction).put("fault_type_id", faultType).put("fault_cause_id", faultCause)
                    .put("is_temporary_repair", tempRepair).put("permanent_repair_due", if (tempRepair) permDue else null)
                    .put("worked_technician_ids", JSONArray(workers.toList().ifEmpty { listOf(Session.userId) }))
                    .put("parts", parts).put("check", check)) {}
            },
            icon = CmmsIcons.CheckCircle,
            bg = CmmsSuccess,
            modifier = Modifier.fillMaxWidth(),
            minHeight = 48.dp,
        )
    }
}

@Composable
private fun CommentCard(busy: Boolean, submit: SubmitAction) {
    var comment by remember { mutableStateOf("") }
    CmmsCard {
        SectionTitle(s("AddComment"))
        Spacer(Modifier.height(8.dp))
        CmmsField(value = comment, onValue = { comment = it }, placeholder = s("CommentPlaceholder"), singleLine = false, minHeight = 56.dp)
        Spacer(Modifier.height(8.dp))
        Row(Modifier.fillMaxWidth(), horizontalArrangement = Arrangement.End) {
            CmmsButton(text = s("AddComment"), onClick = { submit("comments", JSONObject().put("note", comment)) { comment = "" } }, enabled = !busy && comment.isNotBlank(), icon = CmmsIcons.Send, minHeight = 36.dp)
        }
    }
}

@Composable
private fun TimelineCard(request: CmmsRequest) {
    val entries = request.timeline
    CmmsCard {
        SectionTitle(s("Timeline"))
        Spacer(Modifier.height(8.dp))
        entries.forEachIndexed { i, e ->
            Row {
                Column(horizontalAlignment = Alignment.CenterHorizontally) {
                    Box(
                        Modifier
                            .size(10.dp)
                            .clip(CircleShape)
                            .background(toneColor(e.tone)),
                    )
                    if (i < entries.lastIndex) {
                        Box(Modifier.width(2.dp).height(30.dp).background(CmmsBorder))
                    }
                }
                Spacer(Modifier.width(10.dp))
                Column(Modifier.padding(bottom = 10.dp)) {
                    Text(e.label, fontSize = 12.5.sp, fontWeight = FontWeight.Medium, color = CmmsText)
                    Text(e.at, fontSize = 11.sp, color = CmmsMuted)
                }
            }
        }
    }
}

private fun toneColor(tone: TimelineEntry.Tone): Color = when (tone) {
    TimelineEntry.Tone.Success -> CmmsSuccess
    TimelineEntry.Tone.Info -> CmmsInfo
    TimelineEntry.Tone.Warning -> CmmsWarning
    TimelineEntry.Tone.Danger -> com.cmms.maintenance.design.ui.CmmsDanger
    TimelineEntry.Tone.Muted -> CmmsControlBorder
}
