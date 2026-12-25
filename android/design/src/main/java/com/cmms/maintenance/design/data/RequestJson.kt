package com.cmms.maintenance.design.data

import androidx.compose.ui.graphics.Color
import com.cmms.maintenance.design.i18n.LocalText
import com.cmms.maintenance.design.model.CatalogOption
import com.cmms.maintenance.design.model.CmmsRequest
import com.cmms.maintenance.design.model.EquipCategory
import com.cmms.maintenance.design.model.Equipment
import com.cmms.maintenance.design.model.OpenRequest
import com.cmms.maintenance.design.model.ReqStatus
import com.cmms.maintenance.design.model.RequestAttachment
import com.cmms.maintenance.design.model.RequestOptions
import com.cmms.maintenance.design.model.StockPart
import com.cmms.maintenance.design.model.TeamMember
import com.cmms.maintenance.design.model.TimelineEntry
import com.cmms.maintenance.design.ui.CmmsMuted
import org.json.JSONArray
import org.json.JSONObject

// optString turns a JSON null into the text "null" on Android.
internal fun JSONObject.text(key: String): String = if (isNull(key)) "" else optString(key)

internal fun <T> JSONArray?.mapObjects(parse: (JSONObject) -> T): List<T> =
    if (this == null) emptyList() else List(length()) { parse(getJSONObject(it)) }

private fun JSONObject.localText(key: String): LocalText {
    val labels = optJSONObject(key) ?: return LocalText("", "")
    return LocalText(labels.text("en"), labels.text("ar"))
}

private fun JSONObject.catalog(key: String): List<CatalogOption> =
    optJSONArray(key).mapObjects { CatalogOption(it.getInt("id"), LocalText(it.text("en"), it.text("ar"))) }

private fun equipCategory(name: String): EquipCategory =
    EquipCategory.entries.find { it.name == name } ?: EquipCategory.Other

private fun reqStatus(name: String): ReqStatus? = ReqStatus.entries.find { it.name == name }

internal fun parseEquipment(json: JSONObject) = Equipment(
    id = json.getInt("id"),
    code = json.getString("code"),
    givenName = json.getString("name"),
    dept = LocalText(json.text("departmentEn"), json.text("departmentAr")),
    location = json.text("location"),
    category = equipCategory(json.text("category")),
    autoEscalates = json.optBoolean("autoEscalates"),
    openRequest = json.optJSONObject("openRequest")?.let {
        OpenRequest(it.text("number"), reqStatus(it.text("status")) ?: ReqStatus.New)
    },
)

internal fun parseOptions(json: JSONObject) = RequestOptions(
    priorities = json.catalog("priorities"),
    defaultPriorityId = json.getInt("defaultPriorityId"),
    departments = json.catalog("departments"),
    defaultDepartmentId = json.optInt("defaultDepartmentId").takeIf { it > 0 },
    faultTypes = json.catalog("faultTypes"),
    faultCauses = json.catalog("faultCauses"),
    repairActions = json.catalog("repairActions"),
    postponeReasons = json.catalog("postponeReasons"),
)

internal fun parseRequest(json: JSONObject) = CmmsRequest(
    id = json.getInt("id"),
    number = json.text("requestNumber"),
    status = reqStatus(json.text("status")) ?: ReqStatus.New,
    equipment = Equipment(
        id = json.optInt("equipmentId"),
        code = json.text("equipmentCode"),
        givenName = json.text("equipment"),
        dept = json.localText("department"),
        location = json.text("equipmentLocation").ifEmpty { json.text("location") },
        category = equipCategory(json.text("equipmentCategory")),
        autoEscalates = json.optBoolean("autoEscalates"),
    ),
    isGeneral = json.isNull("equipmentId"),
    description = json.text("descriptionFull").ifEmpty { json.text("description") },
    priorityLabel = json.localText("priorityLabel"),
    priorityColor = runCatching { Color(android.graphics.Color.parseColor(json.text("priorityColor"))) }.getOrDefault(CmmsMuted),
    dueAt = json.text("dueAt"),
    overdue = json.optBoolean("overdue"),
    createdAt = json.text("createdAt"),
    createdAgo = json.text("createdAgo"),
    assignedAgo = json.text("assignedAgo"),
    completedAt = json.text("completedAt"),
    requester = json.text("createdBy"),
    phone = json.text("phone"),
    technicianName = json.text("technician"),
    isLead = json.optInt("technicianId") == Session.userId,
    isReopened = json.optBoolean("isReopened"),
    foodSafety = json.optBoolean("foodSafety"),
    resolution = json.text("resolution"),
    costLabor = json.optDouble("costLabor", 0.0),
    costParts = json.optDouble("costParts", 0.0),
    team = json.optJSONArray("team").mapObjects {
        TeamMember(
            id = it.getInt("id"),
            name = it.getString("name"),
            isLead = it.optBoolean("isLead"),
            specialty = it.localText("specialty"),
            confirmed = it.text("confirmedAt").isNotEmpty(),
            worked = it.text("workedAt").isNotEmpty(),
        )
    },
    timeline = json.optJSONArray("timeline").mapObjects {
        TimelineEntry(reqStatus(it.text("status")), it.text("by"), it.text("note"), it.text("at"))
    }.asReversed(),
    attachments = json.optJSONArray("attachments").mapObjects { RequestAttachment(it.getString("name"), it.getString("url")) },
    checklist = json.catalog("checklist"),
    spareParts = json.optJSONArray("spareParts").mapObjects {
        StockPart(it.getInt("id"), it.getString("name"), it.getInt("quantity"), it.text("part_number"))
    },
)
