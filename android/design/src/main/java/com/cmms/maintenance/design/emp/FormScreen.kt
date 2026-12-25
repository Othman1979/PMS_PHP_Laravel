package com.cmms.maintenance.design.emp

import android.net.Uri
import androidx.activity.compose.rememberLauncherForActivityResult
import androidx.activity.result.contract.ActivityResultContracts
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.runtime.*
import androidx.compose.runtime.saveable.rememberSaveable
import androidx.compose.ui.Modifier
import androidx.compose.ui.unit.dp
import com.cmms.maintenance.design.data.Api
import com.cmms.maintenance.design.data.ApiException
import com.cmms.maintenance.design.data.AppState
import com.cmms.maintenance.design.i18n.s
import com.cmms.maintenance.design.model.CmmsRequest
import com.cmms.maintenance.design.model.Equipment
import com.cmms.maintenance.design.model.OpenRequest
import com.cmms.maintenance.design.ui.*
import kotlinx.coroutines.launch
import org.json.JSONObject

private const val MAX_LOCATION_LENGTH = 255

@Composable
fun FormScreen(equipment: Equipment?, onMyRequests: () -> Unit, onSent: (CmmsRequest) -> Unit) {
    val options = AppState.options
    var description by rememberSaveable { mutableStateOf("") }
    var pickedPriority by rememberSaveable { mutableStateOf<Int?>(null) }
    var pickedDepartment by rememberSaveable { mutableStateOf<Int?>(null) }
    val priorityId = pickedPriority ?: options?.defaultPriorityId
    val departmentId = pickedDepartment ?: options?.defaultDepartmentId
    var location by rememberSaveable { mutableStateOf("") }
    var foodSafety by rememberSaveable { mutableStateOf(equipment?.autoEscalates == true) }
    var faultTypeId by rememberSaveable { mutableStateOf<Int?>(null) }
    var photo by rememberSaveable { mutableStateOf<Uri?>(null) }
    var error by remember { mutableStateOf<String?>(null) }
    var busy by remember { mutableStateOf(false) }
    var reload by remember { mutableIntStateOf(0) }
    val scope = rememberCoroutineScope()
    val photoPicker = rememberLauncherForActivityResult(ActivityResultContracts.GetContent()) { if (it != null) photo = it }

    LaunchedEffect(reload) {
        try {
            AppState.loadOptions()
            error = null
        } catch (e: ApiException) {
            if (AppState.options == null) error = e.message
        }
    }

    fun send() {
        if (busy) return
        busy = true
        error = null
        val data = JSONObject()
            .put("equipment_id", equipment?.id)
            .put("description", description)
            .put("priority_id", priorityId)
            .put("fault_type_id", faultTypeId)
            .put("food_safety_impact", foodSafety)
        if (equipment == null) data.put("department_id", departmentId).put("location", location)
        scope.launch {
            try {
                val request = Api.createRequest(data, photo)
                AppState.refreshMine()
                onSent(request)
            } catch (e: ApiException) {
                error = e.message
            } finally {
                busy = false
            }
        }
    }

    val placeKnown = equipment != null || (departmentId != null && location.isNotBlank())
    val myRequest = equipment?.let { AppState.myRequests?.find { request -> request.equipment.code == it.code && request.isOpen } }
    val openRequest = myRequest?.let { OpenRequest(it.number, it.status) } ?: equipment?.openRequest
    EmployeePage(onMyRequests) {
        item {
            if (equipment != null) {
                EquipmentCard(equipment)
            } else {
                GeneralFaultCard(
                    options?.departments.orEmpty(), departmentId, { pickedDepartment = it },
                    location, { location = it.take(MAX_LOCATION_LENGTH) },
                )
            }
        }
        error?.let { message ->
            item {
                ErrorText(message)
                if (options == null) CmmsOutlineButton(s("Retry"), { reload++ })
            }
        }
        if (openRequest != null) item { OpenRequestWarning(openRequest, onTrack = onMyRequests.takeIf { myRequest != null }) }
        item { ProblemStep(equipment?.category?.issues.orEmpty(), description, { description = it }) }
        item {
            UrgencyStep(
                options?.priorities.orEmpty(), priorityId, { pickedPriority = it },
                foodSafety, { foodSafety = it }, mustEscalate = equipment?.autoEscalates == true,
            )
        }
        item { FaultTypeStep(options?.faultTypes.orEmpty(), faultTypeId, { faultTypeId = it }) }
        item { PhotoStep(photo != null, onPick = { photoPicker.launch("image/*") }, onRemove = { photo = null }) }
        item {
            CmmsButton(
                text = s(if (busy) "Loading" else "Quick_Send"),
                onClick = ::send,
                modifier = Modifier.fillMaxWidth(),
                icon = CmmsIcons.Send,
                enabled = !busy && options != null && description.isNotBlank() && placeKnown,
                minHeight = 52.dp,
            )
        }
    }
}
