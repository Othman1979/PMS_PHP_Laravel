package com.cmms.maintenance.design.ui

import androidx.compose.foundation.background
import androidx.compose.foundation.border
import androidx.compose.foundation.layout.*
import androidx.compose.material3.Icon
import androidx.compose.material3.Text
import androidx.compose.runtime.Composable
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.clip
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp
import com.cmms.maintenance.design.i18n.s
import com.cmms.maintenance.design.model.CmmsRequest
import com.cmms.maintenance.design.model.ReqStatus

@Composable
fun StatusBadge(status: ReqStatus) {
    val border = when (status) {
        ReqStatus.Accepted -> CmmsPrimary
        ReqStatus.Cancelled -> CmmsControlBorder
        else -> Color.Transparent
    }
    Badge(s(status.labelKey), status.bg, status.fg, border)
}

@Composable
fun PriorityBadge(request: CmmsRequest) {
    val color = request.priorityColor
    val brightness = (color.red * 299 + color.green * 587 + color.blue * 114) / 1000
    Badge(request.priorityLabel.text, bg = color, fg = if (brightness > 150f / 255f) Color(0xFF111111) else Color.White)
}

@Composable
fun DueBadge(request: CmmsRequest) {
    val label = request.dueLabel ?: return
    val color = if (request.overdue) CmmsDanger else CmmsMuted
    Row(verticalAlignment = Alignment.CenterVertically) {
        Icon(CmmsIcons.Clock, contentDescription = null, tint = color, modifier = Modifier.size(12.dp))
        Spacer(Modifier.width(3.dp))
        Text(label, color = color, fontSize = 11.sp, fontWeight = FontWeight.Medium)
    }
}

@Composable
private fun Badge(text: String, bg: Color, fg: Color, border: Color = Color.Transparent) {
    Text(
        text, color = fg, fontSize = 11.sp, fontWeight = FontWeight.SemiBold, maxLines = 1,
        modifier = Modifier
            .clip(ControlShape)
            .border(1.dp, border, ControlShape)
            .background(bg)
            .padding(horizontal = 8.dp, vertical = 3.dp),
    )
}
