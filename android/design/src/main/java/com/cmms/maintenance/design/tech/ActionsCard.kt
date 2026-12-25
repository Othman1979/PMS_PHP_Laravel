package com.cmms.maintenance.design.tech

import androidx.compose.foundation.layout.*
import androidx.compose.material3.Icon
import androidx.compose.runtime.*
import androidx.compose.runtime.saveable.rememberSaveable
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp
import com.cmms.maintenance.design.data.Session
import com.cmms.maintenance.design.i18n.s
import com.cmms.maintenance.design.model.CatalogOption
import com.cmms.maintenance.design.model.CmmsRequest
import com.cmms.maintenance.design.model.ReqStatus
import com.cmms.maintenance.design.ui.*
import org.json.JSONObject

@Composable
internal fun ActionsCard(request: CmmsRequest, postponeReasons: List<CatalogOption>, submit: Submit) {
    if (!request.isLead) {
        ParticipationCard(request, submit)
        return
    }
    var note by rememberSaveable(request.id) { mutableStateOf("") }
    var postponeReason by rememberSaveable(request.id) { mutableStateOf<Int?>(null) }
    CmmsCard {
        SectionTitle(s("Actions"))
        Spacer(Modifier.height(8.dp))
        when (request.status) {
            ReqStatus.Assigned -> {
                CmmsButton(
                    text = s("AcceptAndStart"),
                    onClick = { submit("actions/accept-start") },
                    modifier = Modifier.fillMaxWidth(),
                    icon = CmmsIcons.Play,
                    bg = CmmsWarning,
                    fg = CmmsDark,
                    enabled = !submit.busy,
                    minHeight = 48.dp,
                )
                Hint("AcceptAndStartHint")
                Spacer(Modifier.height(8.dp))
                CmmsOutlineButton(
                    text = s("AcceptOnly"),
                    onClick = { submit("actions/accept") },
                    modifier = Modifier.fillMaxWidth(),
                    color = CmmsMuted,
                    enabled = !submit.busy,
                )
            }
            ReqStatus.Accepted -> {
                CmmsButton(
                    text = s("StartWork"),
                    onClick = { submit("actions/start") },
                    modifier = Modifier.fillMaxWidth(),
                    icon = CmmsIcons.Play,
                    enabled = !submit.busy,
                    minHeight = 48.dp,
                )
                Hint("StartHint")
            }
            ReqStatus.InProgress -> {
                if (postponeReasons.isNotEmpty()) {
                    CatalogDropdown(s("PostponeReason"), postponeReasons, postponeReason, { postponeReason = it })
                    Spacer(Modifier.height(8.dp))
                }
                CmmsButton(
                    text = s("Postpone"),
                    onClick = {
                        submit("actions/wait-parts", JSONObject().put("postpone_reason_id", postponeReason).put("note", note)) { note = "" }
                    },
                    modifier = Modifier.fillMaxWidth(),
                    icon = CmmsIcons.Package,
                    bg = CmmsOrange,
                    enabled = !submit.busy,
                )
                NoteForm(note, { note = it }, submit)
            }
            ReqStatus.WaitingParts -> {
                CmmsButton(
                    text = s("ResumeWork"),
                    onClick = { submit("actions/resume") },
                    modifier = Modifier.fillMaxWidth(),
                    icon = CmmsIcons.Play,
                    bg = CmmsSuccess,
                    enabled = !submit.busy,
                )
                NoteForm(note, { note = it }, submit)
            }
            ReqStatus.Completed -> Row(verticalAlignment = Alignment.CenterVertically) {
                Icon(CmmsIcons.Clock, contentDescription = null, tint = CmmsMuted, modifier = Modifier.size(16.dp))
                Spacer(Modifier.width(6.dp))
                MutedText(s("CompletedAwaitingConfirmation"), fontSize = 12.5.sp)
            }
            else -> {}
        }
    }
}

@Composable
private fun ParticipationCard(request: CmmsRequest, submit: Submit) {
    val finished = !request.isOpen || request.status == ReqStatus.Completed
    val unconfirmed = request.team.any { it.id == Session.userId && !it.confirmed }
    CmmsCard {
        MutedText(s("LeadControlsWorkflow"), fontSize = 13.sp)
        if (unconfirmed && !finished) {
            Spacer(Modifier.height(8.dp))
            CmmsButton(s("ConfirmParticipation"), { submit("participate") }, enabled = !submit.busy)
        }
    }
}

@Composable
private fun NoteForm(note: String, onNote: (String) -> Unit, submit: Submit) {
    Spacer(Modifier.height(10.dp))
    CmmsField(note, onNote, placeholder = s("ProgressNotePlaceholder"), minHeight = 42.dp)
    Spacer(Modifier.height(8.dp))
    CmmsOutlineButton(
        text = s("AddNote"),
        onClick = { submit("comments", JSONObject().put("note", note)) { onNote("") } },
        icon = CmmsIcons.Plus,
        enabled = !submit.busy && note.isNotBlank(),
    )
}

@Composable
private fun Hint(key: String) {
    MutedText(s(key), Modifier.padding(top = 6.dp), fontSize = 11.5.sp)
}
