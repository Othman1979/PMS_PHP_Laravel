package com.cmms.maintenance.design.tech

import androidx.compose.foundation.background
import androidx.compose.foundation.clickable
import androidx.compose.foundation.layout.*
import androidx.compose.foundation.lazy.items
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.material3.Icon
import androidx.compose.runtime.Composable
import androidx.compose.runtime.LaunchedEffect
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.clip
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp
import com.cmms.maintenance.design.data.AppState
import com.cmms.maintenance.design.i18n.s
import com.cmms.maintenance.design.model.CmmsRequest
import com.cmms.maintenance.design.model.ReqStatus
import com.cmms.maintenance.design.ui.*

@Composable
fun TasksScreen(onOpen: (Int) -> Unit) {
    LaunchedEffect(Unit) { AppState.refreshTasks() }
    val tasks = AppState.tasks
    val done = AppState.done

    TechPage {
        item { TasksHeader(tasks?.size) }
        if (tasks == null) {
            item { LoadingCard(AppState.tasksFailed, s("CantLoadTasks"), AppState::refreshTasks) }
        } else if (tasks.isEmpty()) {
            item { NoTasksCard() }
        }
        items(tasks.orEmpty(), key = { "task-${it.id}" }) { task -> TaskCard(task, onOpen) }
        if (done.isNotEmpty()) {
            item {
                Spacer(Modifier.height(6.dp))
                MutedText(s("RecentlyCompleted"), fontSize = 13.sp, weight = FontWeight.SemiBold)
            }
            items(done, key = { "done-${it.id}" }) { task -> DoneRow(task) }
        }
    }
}

@Composable
private fun TasksHeader(count: Int?) {
    Row(verticalAlignment = Alignment.CenterVertically) {
        BodyText(s("MyTasks"), fontSize = 18.sp, weight = FontWeight.SemiBold)
        if (count != null) {
            Spacer(Modifier.width(8.dp))
            BodyText(
                "$count",
                Modifier.clip(RoundedCornerShape(10.dp)).background(CmmsPrimary).padding(horizontal = 8.dp, vertical = 1.dp),
                fontSize = 11.sp, weight = FontWeight.Bold, color = Color.White,
            )
        }
    }
}

@Composable
private fun NoTasksCard() {
    BodyText(
        s("NoTasks"),
        Modifier.fillMaxWidth().clip(CardShape).background(CmmsPrimaryLight).padding(16.dp),
        color = CmmsPrimaryEmphasis,
    )
}

@Composable
private fun TaskCard(task: CmmsRequest, onOpen: (Int) -> Unit) {
    Column(Modifier.cardSurface().clickable { onOpen(task.id) }) {
        Column(Modifier.padding(12.dp)) {
            Row(verticalAlignment = Alignment.CenterVertically) {
                BodyText(task.number, Modifier.weight(1f), fontSize = 13.5.sp, weight = FontWeight.Bold, maxLines = 1)
                PriorityBadge(task)
            }
            Spacer(Modifier.height(6.dp))
            Row(verticalAlignment = Alignment.CenterVertically, horizontalArrangement = Arrangement.spacedBy(6.dp)) {
                StatusBadge(task.status)
                DueBadge(task)
                if (task.foodSafety) {
                    Icon(CmmsIcons.AlertTriangle, contentDescription = null, tint = CmmsWarning, modifier = Modifier.size(14.dp))
                }
            }
            Spacer(Modifier.height(8.dp))
            BodyText(task.equipment.name, fontSize = 14.sp, weight = FontWeight.SemiBold, maxLines = 1)
            MutedText(s(if (task.isLead) "LeadTechnician" else "Participant"))
            Spacer(Modifier.height(2.dp))
            Row(verticalAlignment = Alignment.CenterVertically) {
                MutedText(task.equipment.dept.text, maxLines = 1)
                MutedText("  •  ")
                LocationText(task.equipment.location)
            }
            Spacer(Modifier.height(6.dp))
            MutedText(task.description, fontSize = 12.5.sp, maxLines = 2, lineHeight = 17.sp)
            Spacer(Modifier.height(6.dp))
            MutedText("${s("AssignedTo")}: ${task.assignedAgo}", fontSize = 11.sp)
        }
        Box(Modifier.fillMaxWidth().height(1.dp).background(CmmsBorder))
        TaskCardFooter(task)
    }
}

@Composable
private fun TaskCardFooter(task: CmmsRequest) {
    val waiting = task.status == ReqStatus.Assigned
    Row(
        modifier = Modifier.fillMaxWidth().background(if (waiting) CmmsWarning else CmmsPrimary).padding(vertical = 10.dp),
        horizontalArrangement = Arrangement.Center,
        verticalAlignment = Alignment.CenterVertically,
    ) {
        if (waiting) {
            Icon(CmmsIcons.Play, contentDescription = null, tint = CmmsDark, modifier = Modifier.size(14.dp))
            Spacer(Modifier.width(6.dp))
        }
        BodyText(
            s(if (waiting && task.isLead) "AcceptAndStart" else "OpenTask"),
            weight = FontWeight.SemiBold, color = if (waiting) CmmsDark else Color.White,
        )
    }
}

@Composable
private fun DoneRow(task: CmmsRequest) {
    Row(
        modifier = Modifier.cardSurface().padding(horizontal = 12.dp, vertical = 10.dp),
        verticalAlignment = Alignment.CenterVertically,
    ) {
        Column(Modifier.weight(1f)) {
            Row(verticalAlignment = Alignment.CenterVertically) {
                BodyText(task.number, fontSize = 12.5.sp, weight = FontWeight.SemiBold)
                MutedText(" — ${task.equipment.name}", fontSize = 12.5.sp, maxLines = 1)
            }
            MutedText(task.completedAt, fontSize = 11.sp)
        }
        Spacer(Modifier.width(8.dp))
        StatusBadge(task.status)
    }
}
