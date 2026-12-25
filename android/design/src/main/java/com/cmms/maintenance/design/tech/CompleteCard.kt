package com.cmms.maintenance.design.tech

import androidx.compose.foundation.layout.*
import androidx.compose.material3.Checkbox
import androidx.compose.material3.CheckboxDefaults
import androidx.compose.material3.Icon
import androidx.compose.material3.Switch
import androidx.compose.material3.SwitchDefaults
import androidx.compose.runtime.*
import androidx.compose.runtime.saveable.rememberSaveable
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp
import com.cmms.maintenance.design.data.Session
import com.cmms.maintenance.design.i18n.s
import com.cmms.maintenance.design.model.CmmsRequest
import com.cmms.maintenance.design.model.RequestOptions
import com.cmms.maintenance.design.model.StockPart
import com.cmms.maintenance.design.ui.*
import org.json.JSONArray
import org.json.JSONObject

private const val MAX_QUANTITY_DIGITS = 7
private const val MAX_PART_MATCHES = 10

@Composable
internal fun CompleteCard(request: CmmsRequest, options: RequestOptions, submit: Submit) {
    var workers by rememberSaveable(request.id) { mutableStateOf(request.team.filter { it.isLead }.map { it.id }.toSet()) }
    var checked by rememberSaveable(request.id) { mutableStateOf(emptySet<Int>()) }
    var faultType by rememberSaveable(request.id) { mutableStateOf<Int?>(null) }
    var faultCause by rememberSaveable(request.id) { mutableStateOf<Int?>(null) }
    var repairAction by rememberSaveable(request.id) { mutableStateOf<Int?>(null) }
    var resolution by rememberSaveable(request.id) { mutableStateOf("") }
    var showMore by rememberSaveable(request.id) { mutableStateOf(false) }
    var technicianNotes by rememberSaveable(request.id) { mutableStateOf("") }
    var temporary by rememberSaveable(request.id) { mutableStateOf(false) }
    var permanentDue by rememberSaveable(request.id) { mutableStateOf("") }
    var parts by rememberSaveable(request.id) { mutableStateOf(emptyMap<Int, Int>()) }

    fun complete() {
        val usedParts = JSONArray()
        parts.forEach { (id, quantity) -> usedParts.put(JSONObject().put("spare_part_id", id).put("quantity", quantity)) }
        val checklist = JSONObject()
        request.checklist.forEach { checklist.put("${it.id}", it.id in checked) }
        submit(
            "complete",
            JSONObject()
                .put("resolution_notes", resolution)
                .put("technician_notes", technicianNotes)
                .put("repair_action_id", repairAction)
                .put("fault_type_id", faultType)
                .put("fault_cause_id", faultCause)
                .put("is_temporary_repair", temporary)
                .put("permanent_repair_due", permanentDue.takeIf { temporary })
                .put("worked_technician_ids", JSONArray(workers.ifEmpty { setOf(Session.userId) }))
                .put("parts", usedParts)
                .put("check", checklist),
        )
    }

    CmmsCard {
        SectionTitle(s("MarkComplete"))
        MutedText(s("CompleteHint"), fontSize = 11.5.sp)
        Spacer(Modifier.height(10.dp))

        if (request.team.size > 1) {
            SectionTitle(s("ConfirmActualParticipants"))
            request.team.forEach { member ->
                CheckRow(member.name, member.id in workers) { workers = workers.toggled(member.id) }
            }
            Spacer(Modifier.height(8.dp))
        }
        if (request.checklist.isNotEmpty()) {
            request.checklist.forEach { item ->
                CheckRow(item.label, item.id in checked, Modifier.padding(vertical = 3.dp)) { checked = checked.toggled(item.id) }
            }
            Spacer(Modifier.height(8.dp))
        }

        CatalogDropdown(s("FaultType"), options.faultTypes, faultType, { faultType = it })
        Spacer(Modifier.height(8.dp))
        CatalogDropdown(s("FaultCause"), options.faultCauses, faultCause, { faultCause = it })
        Spacer(Modifier.height(10.dp))

        if (options.repairActions.isNotEmpty()) {
            CatalogDropdown(s("RepairAction"), options.repairActions, repairAction, { repairAction = it })
            Spacer(Modifier.height(8.dp))
            CmmsField(resolution, { resolution = it }, placeholder = s("NoteOptional"), singleLine = false, minHeight = 48.dp)
        } else {
            FieldLabel(s("ResolutionNotes"))
            CmmsField(resolution, { resolution = it }, placeholder = s("ResolutionNotes"), singleLine = false, minHeight = 72.dp)
        }
        Spacer(Modifier.height(10.dp))
        CmmsOutlineButton((if (showMore) "▾ " else "▸ ") + s("MoreDetails"), { showMore = !showMore }, Modifier.fillMaxWidth())

        if (showMore) {
            Spacer(Modifier.height(8.dp))
            FieldLabel(s("TechnicianNotes"))
            CmmsField(technicianNotes, { technicianNotes = it }, placeholder = s("TechnicianNotes"), singleLine = false, minHeight = 56.dp)
            Spacer(Modifier.height(10.dp))
            TemporaryRepair(temporary, { temporary = it }, permanentDue, { permanentDue = it })
            Spacer(Modifier.height(12.dp))
            SparePartsPicker(request.spareParts, parts, { parts = it })
        }
        Spacer(Modifier.height(14.dp))
        CmmsButton(
            text = s(if (submit.busy) "Loading" else "MarkComplete"),
            onClick = ::complete,
            modifier = Modifier.fillMaxWidth(),
            icon = CmmsIcons.CheckCircle,
            bg = CmmsSuccess,
            enabled = !submit.busy && (request.team.size <= 1 || workers.isNotEmpty()) && parts.values.all { it > 0 },
            minHeight = 48.dp,
        )
    }
}

private fun Set<Int>.toggled(id: Int): Set<Int> = if (id in this) this - id else this + id

@Composable
private fun CheckRow(label: String, checked: Boolean, modifier: Modifier = Modifier, onToggle: () -> Unit) {
    Row(modifier, verticalAlignment = Alignment.CenterVertically) {
        Checkbox(checked, { onToggle() }, colors = CheckboxDefaults.colors(checkedColor = CmmsPrimary))
        BodyText(label)
    }
}

@Composable
private fun TemporaryRepair(temporary: Boolean, onTemporary: (Boolean) -> Unit, dueDate: String, onDueDate: (String) -> Unit) {
    Row(verticalAlignment = Alignment.CenterVertically) {
        Switch(temporary, onTemporary, colors = SwitchDefaults.colors(checkedTrackColor = CmmsPrimary))
        Spacer(Modifier.width(8.dp))
        Column(Modifier.weight(1f)) {
            BodyText(s("TemporaryRepair"), weight = FontWeight.Medium)
            MutedText(s("TemporaryRepairHint"), fontSize = 11.sp, lineHeight = 15.sp)
        }
    }
    if (temporary) {
        Spacer(Modifier.height(6.dp))
        CmmsField(dueDate, onDueDate, placeholder = "${s("PermanentRepairDue")} (YYYY-MM-DD)")
    }
}

@Composable
private fun SparePartsPicker(stock: List<StockPart>, used: Map<Int, Int>, onUsed: (Map<Int, Int>) -> Unit) {
    var query by rememberSaveable { mutableStateOf("") }
    SectionTitle(s("SparePartsUsed"))
    Spacer(Modifier.height(6.dp))
    used.forEach { (id, quantity) ->
        Row(Modifier.fillMaxWidth().padding(vertical = 4.dp), verticalAlignment = Alignment.CenterVertically) {
            Icon(CmmsIcons.Package, contentDescription = null, tint = CmmsMuted, modifier = Modifier.size(16.dp))
            Spacer(Modifier.width(6.dp))
            BodyText(stock.find { it.id == id }?.name ?: "#$id", Modifier.weight(1f))
            CmmsField(
                value = if (quantity == 0) "" else "$quantity",
                onValue = { onUsed(used + (id to quantityOf(it))) },
                placeholder = s("Quantity"),
                modifier = Modifier.width(64.dp),
            )
            CmmsOutlineButton("×", { onUsed(used - id) })
        }
    }
    CmmsField(query, { query = it }, placeholder = s("SearchPartPlaceholder"))
    if (query.isBlank()) return
    stock.filter { it.name.contains(query, true) || it.partNumber.contains(query, true) }.take(MAX_PART_MATCHES).forEach { part ->
        CmmsOutlineButton(
            text = "${part.name} (${part.quantity})",
            onClick = {
                onUsed(used + (part.id to (used[part.id] ?: 0) + 1))
                query = ""
            },
            icon = CmmsIcons.Plus,
        )
    }
}

private fun quantityOf(text: String): Int = text.filter(Char::isDigit).take(MAX_QUANTITY_DIGITS).toIntOrNull() ?: 0
