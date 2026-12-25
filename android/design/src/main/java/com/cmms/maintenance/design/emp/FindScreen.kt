package com.cmms.maintenance.design.emp

import android.Manifest
import androidx.activity.compose.rememberLauncherForActivityResult
import androidx.activity.result.contract.ActivityResultContracts
import androidx.compose.foundation.clickable
import androidx.compose.foundation.layout.*
import androidx.compose.foundation.lazy.items
import androidx.compose.material3.Icon
import androidx.compose.runtime.*
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp
import com.cmms.maintenance.design.data.Api
import com.cmms.maintenance.design.data.ApiException
import com.cmms.maintenance.design.data.AppState
import com.cmms.maintenance.design.i18n.s
import com.cmms.maintenance.design.model.CmmsRequest
import com.cmms.maintenance.design.model.Equipment
import com.cmms.maintenance.design.ui.*

@Composable
fun FindScreen(onReport: (Equipment?) -> Unit, onMyRequests: () -> Unit) {
    var query by remember { mutableStateOf("") }
    var search by remember { mutableStateOf("") }
    var searches by remember { mutableIntStateOf(0) }
    var openMatch by remember { mutableStateOf(false) }
    var equipment by remember { mutableStateOf(AppState.departmentEquipment) }
    var loading by remember { mutableStateOf(true) }
    var error by remember { mutableStateOf<String?>(null) }
    var scanning by remember { mutableStateOf(false) }

    fun find(text: String, openExactMatch: Boolean) {
        query = text
        search = text
        openMatch = openExactMatch
        searches++
    }

    LaunchedEffect(Unit) { AppState.refreshMine() }
    LaunchedEffect(searches) {
        loading = true
        error = null
        try {
            equipment = AppState.findEquipment(search)
            if (openMatch) {
                openMatch = false
                equipment.find { it.code.equals(Api.equipmentCode(search), ignoreCase = true) }?.let(onReport)
            }
        } catch (e: ApiException) {
            equipment = emptyList()
            error = e.message
        }
        loading = false
    }

    val cameraPermission = rememberLauncherForActivityResult(ActivityResultContracts.RequestPermission()) { allowed ->
        scanning = allowed
        if (!allowed) error = s("CameraDenied")
    }
    if (scanning) {
        QrScanner(
            onClose = { scanning = false },
            onCode = { code ->
                scanning = false
                find(code, openExactMatch = true)
            },
        )
    }

    val openRequests = AppState.myRequests.orEmpty().filter { it.isOpen }
    EmployeePage(onMyRequests) {
        item { BodyText(s("Quick_FindTitle"), fontSize = 14.5.sp, weight = FontWeight.Medium, lineHeight = 21.sp) }
        item {
            CmmsButton(
                text = s("Quick_ScanButton"),
                onClick = { cameraPermission.launch(Manifest.permission.CAMERA) },
                modifier = Modifier.fillMaxWidth(),
                icon = CmmsIcons.QrScan,
                minHeight = 54.dp,
            )
            Spacer(Modifier.height(4.dp))
            MutedText(s("Quick_ScanHint"), fontSize = 11.5.sp)
        }
        item { CmmsOutlineButton(s("ReportGeneralFault"), { onReport(null) }, Modifier.fillMaxWidth()) }
        item { SearchRow(query, { query = it }, onSearch = { find(query, openExactMatch = false) }) }

        item { MyRequestsHeader(onMyRequests) }
        if (openRequests.isEmpty()) item { MutedText(s("Quick_NoRequests"), fontSize = 12.5.sp) }
        items(openRequests, key = { "request-${it.id}" }) { OpenRequestRow(it) }

        item {
            Spacer(Modifier.height(4.dp))
            SectionTitle(s("Quick_MyDeptEquipment"))
        }
        if (loading) item { MutedText(s("Loading"), fontSize = 14.5.sp) }
        error?.let { message -> item { ErrorText(message) } }
        if (!loading && error == null && equipment.isEmpty()) item { MutedText(s("NoEquipmentFound"), fontSize = 14.5.sp) }
        items(equipment, key = { "equipment-${it.id}" }) { EquipmentRow(it, onReport) }
    }
}

@Composable
private fun SearchRow(query: String, onQuery: (String) -> Unit, onSearch: () -> Unit) {
    Row(verticalAlignment = Alignment.CenterVertically) {
        CmmsField(query, onQuery, placeholder = s("Quick_FindPlaceholder"), modifier = Modifier.weight(1f), minHeight = 46.dp)
        Spacer(Modifier.width(8.dp))
        CmmsOutlineButton(s("Search"), onSearch, icon = CmmsIcons.Search, minHeight = 46.dp)
    }
}

@Composable
private fun MyRequestsHeader(onMyRequests: () -> Unit) {
    Row(verticalAlignment = Alignment.CenterVertically) {
        SectionTitle(s("Quick_MyRequests"), Modifier.weight(1f))
        BodyText(
            s("Quick_AllMyRequests"), Modifier.clickable(onClick = onMyRequests),
            fontSize = 12.sp, weight = FontWeight.Medium, color = CmmsPrimary,
        )
    }
}

@Composable
private fun OpenRequestRow(request: CmmsRequest) {
    Row(
        modifier = Modifier.cardSurface().padding(horizontal = 12.dp, vertical = 10.dp),
        verticalAlignment = Alignment.CenterVertically,
    ) {
        Column(Modifier.weight(1f)) {
            BodyText(request.equipment.name, weight = FontWeight.Medium, maxLines = 1)
            MutedText("${request.number} • ${request.createdAgo}", fontSize = 11.5.sp)
        }
        Spacer(Modifier.width(8.dp))
        StatusBadge(request.status)
    }
}

@Composable
private fun EquipmentRow(equipment: Equipment, onPick: (Equipment) -> Unit) {
    Row(
        modifier = Modifier
            .cardSurface()
            .clickable { onPick(equipment) }
            .padding(horizontal = 12.dp, vertical = 10.dp),
        verticalAlignment = Alignment.CenterVertically,
    ) {
        EquipmentIcon(size = 38.dp, iconSize = 20.dp, corner = 8.dp)
        Spacer(Modifier.width(10.dp))
        Column(Modifier.weight(1f)) {
            BodyText(equipment.name, fontSize = 13.5.sp, weight = FontWeight.Medium, maxLines = 1)
            MutedText("${equipment.code} • ${equipment.location}", fontSize = 11.5.sp, maxLines = 1)
        }
        Icon(CmmsIcons.ChevronDown, contentDescription = null, tint = CmmsMuted, modifier = Modifier.size(16.dp))
    }
}
