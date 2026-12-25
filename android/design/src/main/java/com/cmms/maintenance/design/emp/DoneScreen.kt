package com.cmms.maintenance.design.emp

import androidx.compose.foundation.background
import androidx.compose.foundation.layout.*
import androidx.compose.foundation.shape.CircleShape
import androidx.compose.material3.Icon
import androidx.compose.material3.Text
import androidx.compose.runtime.Composable
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.clip
import androidx.compose.ui.text.font.FontFamily
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.text.style.TextAlign
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp
import com.cmms.maintenance.design.i18n.s
import com.cmms.maintenance.design.model.CmmsRequest
import com.cmms.maintenance.design.ui.*

@Composable
fun DoneScreen(request: CmmsRequest, onMyRequests: () -> Unit, onAnother: () -> Unit) {
    Column(Modifier.fillMaxSize().background(CmmsBackground)) {
        EmployeeBar(onMyRequests)
        Column(Modifier.fillMaxSize().padding(16.dp), verticalArrangement = Arrangement.Center) {
            CmmsCard {
                Column(Modifier.fillMaxWidth(), horizontalAlignment = Alignment.CenterHorizontally) {
                    Summary(request)
                    Spacer(Modifier.height(18.dp))
                    CmmsButton(s("Quick_Track"), onMyRequests, Modifier.fillMaxWidth(), icon = CmmsIcons.Eye, minHeight = 46.dp)
                    Spacer(Modifier.height(8.dp))
                    CmmsOutlineButton(
                        text = s(if (request.isGeneral) "Quick_AnotherGeneral" else "Quick_Another"),
                        onClick = onAnother,
                        modifier = Modifier.fillMaxWidth(),
                        minHeight = 42.dp,
                    )
                }
            }
        }
    }
}

@Composable
private fun Summary(request: CmmsRequest) {
    Box(Modifier.size(64.dp).clip(CircleShape).background(CmmsSuccess.copy(alpha = 0.12f)), contentAlignment = Alignment.Center) {
        Icon(CmmsIcons.CheckCircle, contentDescription = null, tint = CmmsSuccess, modifier = Modifier.size(38.dp))
    }
    Spacer(Modifier.height(14.dp))
    BodyText(s("Quick_Sent"), fontSize = 18.sp, weight = FontWeight.SemiBold)
    Spacer(Modifier.height(10.dp))
    Text(request.number, fontSize = 22.sp, fontWeight = FontWeight.Bold, color = CmmsText, fontFamily = FontFamily.Monospace)
    Spacer(Modifier.height(10.dp))
    Row(horizontalArrangement = Arrangement.spacedBy(8.dp)) {
        StatusBadge(request.status)
        PriorityBadge(request)
    }
    Spacer(Modifier.height(10.dp))
    BodyText(request.equipment.name, fontSize = 13.5.sp, weight = FontWeight.Medium)
    Spacer(Modifier.height(6.dp))
    Text(s("Quick_SentHint"), fontSize = 12.5.sp, color = CmmsMuted, textAlign = TextAlign.Center, lineHeight = 18.sp)
}
