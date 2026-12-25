package com.cmms.maintenance.design.model

import androidx.compose.ui.graphics.Color
import com.cmms.maintenance.design.i18n.LocalText
import com.cmms.maintenance.design.i18n.s
import com.cmms.maintenance.design.ui.CmmsDanger
import com.cmms.maintenance.design.ui.CmmsDark
import com.cmms.maintenance.design.ui.CmmsInfo
import com.cmms.maintenance.design.ui.CmmsLight
import com.cmms.maintenance.design.ui.CmmsOrange
import com.cmms.maintenance.design.ui.CmmsPrimary
import com.cmms.maintenance.design.ui.CmmsPrimaryEmphasis
import com.cmms.maintenance.design.ui.CmmsPrimaryLight
import com.cmms.maintenance.design.ui.CmmsSecondary
import com.cmms.maintenance.design.ui.CmmsSuccess
import com.cmms.maintenance.design.ui.CmmsWarning

enum class ReqStatus(val labelKey: String, val bg: Color, val fg: Color) {
    New("Status_New", CmmsPrimary, Color.White),
    UnderReview("Status_UnderReview", CmmsInfo, CmmsDark),
    Assigned("Status_Assigned", CmmsSecondary, Color.White),
    Accepted("Status_Accepted", CmmsPrimaryLight, CmmsPrimaryEmphasis),
    InProgress("Status_InProgress", CmmsWarning, CmmsDark),
    WaitingParts("Status_WaitingParts", CmmsOrange, Color.White),
    Completed("Status_Completed", CmmsSuccess, Color.White),
    Closed("Status_Closed", CmmsDark, Color.White),
    Reopened("Status_Reopened", CmmsDanger, Color.White),
    Cancelled("Status_Cancelled", CmmsLight, CmmsDark),
}

data class CmmsRequest(
    val id: Int,
    val number: String,
    val status: ReqStatus,
    val equipment: Equipment,
    val isGeneral: Boolean,
    val description: String,
    val priorityLabel: LocalText,
    val priorityColor: Color,
    val dueAt: String,
    val overdue: Boolean,
    val createdAt: String,
    val createdAgo: String,
    val assignedAgo: String,
    val completedAt: String,
    val requester: String,
    val phone: String,
    val technicianName: String,
    val isLead: Boolean,
    val isReopened: Boolean,
    val foodSafety: Boolean,
    val resolution: String,
    val costLabor: Double,
    val costParts: Double,
    val team: List<TeamMember>,
    val timeline: List<TimelineEntry>,
    val attachments: List<RequestAttachment>,
    val checklist: List<CatalogOption>,
    val spareParts: List<StockPart>,
) {
    val isOpen: Boolean get() = status != ReqStatus.Closed && status != ReqStatus.Cancelled
    val dueLabel: String?
        get() = when {
            dueAt.isEmpty() -> null
            overdue -> "${s("Overdue")} · $dueAt"
            else -> "${s("DueAt")} $dueAt"
        }
}

data class TeamMember(
    val id: Int,
    val name: String,
    val isLead: Boolean,
    val specialty: LocalText,
    val confirmed: Boolean,
    val worked: Boolean,
)

data class TimelineEntry(val status: ReqStatus?, val by: String, val note: String, val at: String) {
    val label: String
        get() = listOf(status?.let { s(it.labelKey) }.orEmpty(), by, note).filter { it.isNotBlank() }.joinToString(" · ")
}

data class RequestAttachment(val name: String, val url: String)

data class StockPart(val id: Int, val name: String, val quantity: Int, val partNumber: String)

data class CatalogOption(val id: Int, val name: LocalText) {
    val label: String get() = name.text
}

data class RequestOptions(
    val priorities: List<CatalogOption>,
    val defaultPriorityId: Int,
    val departments: List<CatalogOption>,
    val defaultDepartmentId: Int?,
    val faultTypes: List<CatalogOption>,
    val faultCauses: List<CatalogOption>,
    val repairActions: List<CatalogOption>,
    val postponeReasons: List<CatalogOption>,
)
