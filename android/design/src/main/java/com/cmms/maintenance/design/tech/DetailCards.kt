package com.cmms.maintenance.design.tech

import android.content.Context
import android.content.Intent
import android.net.Uri
import androidx.compose.foundation.background
import androidx.compose.foundation.layout.*
import androidx.compose.foundation.shape.CircleShape
import androidx.compose.material3.Icon
import androidx.compose.runtime.*
import androidx.compose.runtime.saveable.rememberSaveable
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.clip
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.platform.LocalContext
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp
import com.cmms.maintenance.design.i18n.s
import com.cmms.maintenance.design.model.CmmsRequest
import com.cmms.maintenance.design.model.ReqStatus
import com.cmms.maintenance.design.model.RequestAttachment
import com.cmms.maintenance.design.model.TeamMember
import com.cmms.maintenance.design.model.TimelineEntry
import com.cmms.maintenance.design.ui.*
import org.json.JSONObject
import java.util.Locale

@Composable
internal fun ReopenedAlert() {
    Row(Modifier.fillMaxWidth().clip(CardShape).background(Color(0xFFF8D7DA)).padding(12.dp)) {
        Icon(CmmsIcons.AlertTriangle, contentDescription = null, tint = CmmsDanger, modifier = Modifier.size(18.dp))
        Spacer(Modifier.width(8.dp))
        BodyText(s("NotResolvedNextStep"), fontSize = 12.5.sp, color = Color(0xFF842029), lineHeight = 18.sp)
    }
}

@Composable
internal fun DetailsCard(request: CmmsRequest) {
    CmmsCard {
        SectionTitle(s("RequestDetails"))
        Spacer(Modifier.height(8.dp))
        KeyVal(s("Description")) { BodyText(request.description, lineHeight = 18.sp) }
        KeyVal(s("Department")) { BodyText(request.equipment.dept.text) }
        KeyVal(s("Equipment")) {
            Column {
                BodyText(request.equipment.name, weight = FontWeight.Medium)
                LocationText(request.equipment.location, maxLines = Int.MAX_VALUE)
            }
        }
        KeyVal(s("Requester")) { RequesterRow(request.requester, request.phone) }
        KeyVal(s("CreatedAt")) { TextWithNote(request.createdAt, request.createdAgo) }
        if (request.dueLabel != null) KeyVal(s("DueAt")) { DueBadge(request) }
        KeyVal(s("AssignedTo")) { TextWithNote(request.technicianName, request.assignedAgo) }
        if (request.foodSafety) {
            KeyVal(s("FoodSafetyImpact")) {
                Row(verticalAlignment = Alignment.CenterVertically) {
                    Icon(CmmsIcons.AlertTriangle, contentDescription = null, tint = CmmsWarning, modifier = Modifier.size(14.dp))
                    Spacer(Modifier.width(4.dp))
                    BodyText(s("Yes"), weight = FontWeight.Medium)
                }
            }
        }
        if (request.status == ReqStatus.Completed || request.status == ReqStatus.Closed) {
            KeyVal(s("CompletedAt")) { BodyText(request.completedAt) }
            KeyVal(s("Cost")) {
                Row(horizontalArrangement = Arrangement.spacedBy(10.dp)) {
                    MutedText("${s("CostLabor")}: ${money(request.costLabor)}", fontSize = 12.5.sp)
                    BodyText("${s("TotalCost")}: ${money(request.costLabor + request.costParts)}", fontSize = 12.5.sp, weight = FontWeight.SemiBold)
                }
            }
            KeyVal(s("ResolutionNotes")) { BodyText(request.resolution, lineHeight = 18.sp) }
        }
    }
}

@Composable
private fun RequesterRow(name: String, phone: String) {
    val context = LocalContext.current
    Row(verticalAlignment = Alignment.CenterVertically) {
        InitialAvatar(name.ifEmpty { "U" }, size = 24.dp, fontSize = 11.sp)
        Spacer(Modifier.width(6.dp))
        BodyText(name, Modifier.weight(1f))
        if (phone.isNotBlank()) {
            CmmsOutlineButton(
                text = s("Call"),
                onClick = { context.open(Intent.ACTION_DIAL, Uri.fromParts("tel", phone, null)) },
                icon = CmmsIcons.Phone,
                minHeight = 30.dp,
            )
        }
    }
}

@Composable
private fun TextWithNote(text: String, note: String) {
    Column {
        BodyText(text)
        MutedText(note, fontSize = 11.5.sp)
    }
}

@Composable
internal fun AttachmentsCard(attachments: List<RequestAttachment>) {
    val context = LocalContext.current
    CmmsCard {
        SectionTitle(s("Attachments"))
        Spacer(Modifier.height(8.dp))
        attachments.forEach { attachment ->
            val uri = Uri.parse(attachment.url)
            CmmsOutlineButton(
                text = attachment.name,
                onClick = { if (uri.scheme == "https" || uri.scheme == "http") context.open(Intent.ACTION_VIEW, uri) },
                icon = CmmsIcons.Camera,
            )
            Spacer(Modifier.height(6.dp))
        }
    }
}

@Composable
internal fun TeamCard(team: List<TeamMember>) {
    CmmsCard {
        SectionTitle(s("RequestTeam"))
        team.forEach { member ->
            val role = s(if (member.isLead) "LeadTechnician" else "Participant")
            Spacer(Modifier.height(8.dp))
            BodyText(member.name, weight = FontWeight.SemiBold)
            MutedText(listOf(role, member.specialty.text).filter { it.isNotBlank() }.joinToString(" · "))
            if (member.confirmed) MutedText(s("ParticipationConfirmed"), fontSize = 11.sp)
            if (member.worked) BodyText(s("ActualParticipant"), fontSize = 11.sp, color = CmmsSuccess)
        }
    }
}

@Composable
internal fun CommentCard(submit: Submit) {
    var comment by rememberSaveable { mutableStateOf("") }
    CmmsCard {
        SectionTitle(s("AddComment"))
        Spacer(Modifier.height(8.dp))
        CmmsField(comment, { comment = it }, placeholder = s("CommentPlaceholder"), singleLine = false, minHeight = 56.dp)
        Spacer(Modifier.height(8.dp))
        CmmsButton(
            text = s("AddComment"),
            onClick = { submit("comments", JSONObject().put("note", comment)) { comment = "" } },
            modifier = Modifier.align(Alignment.End),
            icon = CmmsIcons.Send,
            enabled = !submit.busy && comment.isNotBlank(),
            minHeight = 36.dp,
        )
    }
}

@Composable
internal fun TimelineCard(timeline: List<TimelineEntry>) {
    CmmsCard {
        SectionTitle(s("Timeline"))
        Spacer(Modifier.height(8.dp))
        timeline.forEachIndexed { index, entry ->
            Row {
                Column(horizontalAlignment = Alignment.CenterHorizontally) {
                    Box(Modifier.size(10.dp).clip(CircleShape).background(CmmsControlBorder))
                    if (index < timeline.lastIndex) Box(Modifier.width(2.dp).height(30.dp).background(CmmsBorder))
                }
                Spacer(Modifier.width(10.dp))
                Column(Modifier.padding(bottom = 10.dp)) {
                    BodyText(entry.label, fontSize = 12.5.sp, weight = FontWeight.Medium)
                    MutedText(entry.at, fontSize = 11.sp)
                }
            }
        }
    }
}

private fun Context.open(action: String, uri: Uri) {
    runCatching { startActivity(Intent(action, uri)) }
}

private fun money(amount: Double): String = "%,.2f".format(Locale.ROOT, amount)
