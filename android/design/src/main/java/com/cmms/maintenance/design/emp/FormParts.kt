package com.cmms.maintenance.design.emp

import androidx.compose.foundation.background
import androidx.compose.foundation.border
import androidx.compose.foundation.clickable
import androidx.compose.foundation.layout.*
import androidx.compose.foundation.shape.CircleShape
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.material3.Icon
import androidx.compose.runtime.Composable
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.clip
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp
import com.cmms.maintenance.design.i18n.Lang
import com.cmms.maintenance.design.i18n.s
import com.cmms.maintenance.design.model.CatalogOption
import com.cmms.maintenance.design.model.Equipment
import com.cmms.maintenance.design.model.OpenRequest
import com.cmms.maintenance.design.ui.*

private val WarningText = Color(0xFF664D03)
private val WarningAccent = Color(0xFF997404)

@Composable
internal fun EquipmentCard(equipment: Equipment) {
    CmmsCard {
        Row(verticalAlignment = Alignment.CenterVertically) {
            EquipmentIcon(size = 46.dp, iconSize = 24.dp, corner = 10.dp)
            Spacer(Modifier.width(10.dp))
            Column(Modifier.weight(1f)) {
                BodyText(equipment.name, fontSize = 15.sp, weight = FontWeight.SemiBold, maxLines = 1)
                MutedText("${equipment.code} • ${equipment.dept.text}")
                LocationText(equipment.location)
            }
        }
    }
}

@Composable
internal fun GeneralFaultCard(
    departments: List<CatalogOption>,
    departmentId: Int?,
    onDepartment: (Int) -> Unit,
    location: String,
    onLocation: (String) -> Unit,
) {
    CmmsCard {
        SectionTitle(s("GeneralFault"))
        Spacer(Modifier.height(8.dp))
        CatalogDropdown(s("Department"), departments, departmentId, onDepartment, numbered = false)
        Spacer(Modifier.height(10.dp))
        BodyText(s("FaultLocation"))
        CmmsField(location, onLocation, placeholder = s("FaultLocationHint"))
    }
}

@Composable
internal fun OpenRequestWarning(request: OpenRequest, onTrack: (() -> Unit)?) {
    Column(
        Modifier
            .fillMaxWidth()
            .clip(CardShape)
            .background(Color(0xFFFFF3CD))
            .border(1.dp, Color(0xFFFFECB5), CardShape)
            .padding(12.dp),
    ) {
        Row(verticalAlignment = Alignment.CenterVertically) {
            Icon(CmmsIcons.AlertTriangle, contentDescription = null, tint = WarningAccent, modifier = Modifier.size(16.dp))
            Spacer(Modifier.width(6.dp))
            BodyText(s("Quick_OpenRequestExists"), fontSize = 12.5.sp, weight = FontWeight.Medium, color = WarningText)
        }
        Spacer(Modifier.height(6.dp))
        Row(verticalAlignment = Alignment.CenterVertically) {
            BodyText(request.number, Modifier.weight(1f), fontSize = 12.5.sp, weight = FontWeight.Bold, color = WarningText)
            StatusBadge(request.status)
        }
        BodyText(s("Quick_OpenRequestHint"), Modifier.padding(top = 4.dp), fontSize = 11.5.sp, color = WarningText)
        if (onTrack != null) {
            Spacer(Modifier.height(8.dp))
            CmmsOutlineButton(s("Quick_Track"), onTrack, color = WarningAccent, minHeight = 32.dp)
        }
    }
}

@OptIn(ExperimentalLayoutApi::class)
@Composable
internal fun ProblemStep(issues: List<String>, description: String, onDescription: (String) -> Unit) {
    StepCard(1, s("Quick_Step1")) {
        FlowRow(horizontalArrangement = Arrangement.spacedBy(8.dp), verticalArrangement = Arrangement.spacedBy(8.dp)) {
            issues.forEach { issue ->
                SelectChip(issue, issue in issuesIn(description)) { onDescription(toggleIssue(description, issue)) }
            }
        }
        Spacer(Modifier.height(10.dp))
        CmmsField(description, onDescription, placeholder = s("Quick_DescPlaceholder"), singleLine = false, minHeight = 84.dp)
    }
}

private fun issuesIn(description: String): List<String> =
    description.split('،', ',').map { it.trim() }.filter { it.isNotEmpty() }

private fun toggleIssue(description: String, issue: String): String {
    val separator = if (Lang.isRtl) "، " else ", "
    val issues = issuesIn(description)
    return when {
        issue in issues -> (issues - issue).joinToString(separator)
        description.isBlank() -> issue
        else -> description.trim() + separator + issue
    }
}

@Composable
internal fun UrgencyStep(
    priorities: List<CatalogOption>,
    priorityId: Int?,
    onPriority: (Int) -> Unit,
    foodSafety: Boolean,
    onFoodSafety: (Boolean) -> Unit,
    mustEscalate: Boolean,
) {
    StepCard(2, s("Quick_Step2")) {
        priorities.forEach { priority ->
            SelectChip(priority.label, priority.id == priorityId) { onPriority(priority.id) }
            Spacer(Modifier.height(6.dp))
        }
        Spacer(Modifier.height(12.dp))
        Row(verticalAlignment = Alignment.CenterVertically) {
            Icon(CmmsIcons.AlertTriangle, contentDescription = null, tint = CmmsWarning, modifier = Modifier.size(18.dp))
            Spacer(Modifier.width(6.dp))
            SectionTitle(s("FoodSafetyImpactQuestion"))
        }
        MutedText(s("FoodSafetyImpactHint"), Modifier.padding(top = 4.dp), fontSize = 11.sp, lineHeight = 15.sp)
        Spacer(Modifier.height(8.dp))
        Row(horizontalArrangement = Arrangement.spacedBy(8.dp)) {
            if (!mustEscalate) SelectChip(s("No"), !foodSafety) { onFoodSafety(false) }
            SelectChip(s("Yes"), foodSafety, CmmsDanger) { onFoodSafety(true) }
        }
    }
}

@Composable
internal fun FaultTypeStep(faultTypes: List<CatalogOption>, selectedId: Int?, onSelect: (Int?) -> Unit) {
    StepCard(3, "${s("FaultType")} ${s("Optional")}") {
        faultTypes.forEach { type ->
            val selected = type.id == selectedId
            SelectChip(type.label, selected) { onSelect(if (selected) null else type.id) }
            Spacer(Modifier.height(6.dp))
        }
    }
}

@Composable
internal fun PhotoStep(attached: Boolean, onPick: () -> Unit, onRemove: () -> Unit) {
    val accent = if (attached) CmmsSuccess else CmmsPrimary
    StepCard(4, s("Quick_Step3")) {
        Row(
            modifier = Modifier
                .fillMaxWidth()
                .clip(CardShape)
                .border(1.5.dp, if (attached) CmmsSuccess else CmmsControlBorder, CardShape)
                .background(if (attached) CmmsSuccess.copy(alpha = 0.06f) else CmmsSurface)
                .clickable(onClick = onPick)
                .padding(vertical = 22.dp),
            horizontalArrangement = Arrangement.Center,
            verticalAlignment = Alignment.CenterVertically,
        ) {
            Icon(
                if (attached) CmmsIcons.CheckCircle else CmmsIcons.Camera,
                contentDescription = null, tint = accent, modifier = Modifier.size(26.dp),
            )
            Spacer(Modifier.width(10.dp))
            BodyText(s("AttachPhoto"), fontSize = 13.5.sp, weight = FontWeight.Medium, color = accent)
        }
        if (attached) CmmsOutlineButton(s("RemovePhoto"), onRemove)
    }
}

@Composable
private fun StepCard(step: Int, title: String, content: @Composable ColumnScope.() -> Unit) {
    CmmsCard {
        Row(verticalAlignment = Alignment.CenterVertically) {
            Box(Modifier.size(22.dp).clip(CircleShape).background(CmmsPrimary), contentAlignment = Alignment.Center) {
                BodyText("$step", fontSize = 11.sp, weight = FontWeight.Bold, color = Color.White)
            }
            Spacer(Modifier.width(8.dp))
            BodyText(title, fontSize = 13.5.sp, weight = FontWeight.SemiBold)
        }
        Spacer(Modifier.height(10.dp))
        content()
    }
}

@Composable
private fun SelectChip(text: String, selected: Boolean, color: Color = CmmsPrimary, onClick: () -> Unit) {
    val shape = RoundedCornerShape(20.dp)
    BodyText(
        text,
        Modifier
            .clip(shape)
            .border(1.dp, if (selected) color else CmmsControlBorder, shape)
            .background(if (selected) color.copy(alpha = 0.1f) else CmmsSurface)
            .clickable(onClick = onClick)
            .padding(horizontal = 14.dp, vertical = 8.dp),
        fontSize = 12.5.sp,
        weight = if (selected) FontWeight.SemiBold else FontWeight.Normal,
        color = if (selected) color else CmmsText,
    )
}
