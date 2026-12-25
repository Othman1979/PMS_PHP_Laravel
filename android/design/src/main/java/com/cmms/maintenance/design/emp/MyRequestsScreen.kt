package com.cmms.maintenance.design.emp

import androidx.compose.foundation.background
import androidx.compose.foundation.layout.*
import androidx.compose.foundation.lazy.items
import androidx.compose.foundation.shape.CircleShape
import androidx.compose.material3.Icon
import androidx.compose.runtime.Composable
import androidx.compose.runtime.LaunchedEffect
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.clip
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp
import com.cmms.maintenance.design.data.AppState
import com.cmms.maintenance.design.i18n.s
import com.cmms.maintenance.design.model.CmmsRequest
import com.cmms.maintenance.design.model.ReqStatus
import com.cmms.maintenance.design.ui.*

@Composable
fun MyRequestsScreen(onBack: () -> Unit) {
    LaunchedEffect(Unit) { AppState.refreshMine() }
    val requests = AppState.myRequests

    EmployeePage(onMyRequests = onBack) {
        item {
            Row(verticalAlignment = Alignment.CenterVertically) {
                BodyText(s("MyRequests"), Modifier.weight(1f), fontSize = 18.sp, weight = FontWeight.SemiBold)
                CmmsOutlineButton(s("QuickRequest"), onBack, icon = CmmsIcons.Plus, minHeight = 34.dp)
            }
        }
        if (requests == null) {
            item { LoadingCard(AppState.myRequestsFailed, s("CantLoadRequests"), AppState::refreshMine) }
        } else if (requests.isEmpty()) {
            item { MutedText(s("Quick_NoRequests"), fontSize = 12.5.sp) }
        }
        items(requests.orEmpty(), key = { it.id }) { RequestCard(it) }
    }
}

@Composable
private fun RequestCard(request: CmmsRequest) {
    Column(Modifier.cardSurface().padding(12.dp)) {
        Row(verticalAlignment = Alignment.CenterVertically) {
            Column(Modifier.weight(1f)) {
                BodyText(request.equipment.name, fontSize = 13.5.sp, weight = FontWeight.SemiBold, maxLines = 1)
                MutedText(request.number, fontSize = 11.5.sp)
            }
            Spacer(Modifier.width(8.dp))
            StatusBadge(request.status)
        }
        Spacer(Modifier.height(6.dp))
        MutedText(request.description, fontSize = 12.5.sp, maxLines = 2, lineHeight = 17.sp)
        if (request.status == ReqStatus.Completed) {
            Spacer(Modifier.height(8.dp))
            ConfirmationNotice()
        }
        Spacer(Modifier.height(6.dp))
        Row(verticalAlignment = Alignment.CenterVertically) {
            if (request.technicianName.isNotEmpty()) {
                Box(Modifier.size(18.dp).clip(CircleShape).background(CmmsPrimaryLight), contentAlignment = Alignment.Center) {
                    Icon(CmmsIcons.User, contentDescription = null, tint = CmmsPrimary, modifier = Modifier.size(11.dp))
                }
                Spacer(Modifier.width(4.dp))
                MutedText(request.technicianName, fontSize = 11.5.sp)
                Spacer(Modifier.width(10.dp))
            }
            Spacer(Modifier.weight(1f))
            MutedText(request.createdAgo, fontSize = 11.sp)
        }
    }
}

@Composable
private fun ConfirmationNotice() {
    Row(
        modifier = Modifier
            .fillMaxWidth()
            .clip(ControlShape)
            .background(CmmsWarning.copy(alpha = 0.12f))
            .padding(horizontal = 10.dp, vertical = 6.dp),
        verticalAlignment = Alignment.CenterVertically,
    ) {
        Icon(CmmsIcons.AlertTriangle, contentDescription = null, tint = CmmsOrange, modifier = Modifier.size(14.dp))
        Spacer(Modifier.width(6.dp))
        BodyText(s("Quick_ConfirmNeeded"), fontSize = 11.5.sp, weight = FontWeight.Medium, color = CmmsOrange)
    }
}
