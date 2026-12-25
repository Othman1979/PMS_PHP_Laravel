package com.cmms.maintenance.design.model

import com.cmms.maintenance.design.i18n.LocalText
import com.cmms.maintenance.design.i18n.s

enum class EquipCategory(private val issuesEn: String, private val issuesAr: String) {
    Refrigeration(
        "Not cooling|Water leak|Loud noise|Door doesn't close well|Too much ice|Not working",
        "لا يبرد|تسريب ماء|صوت عالٍ|الباب لا يُغلق جيدًا|ثلج زائد|لا يعمل",
    ),
    KitchenEquipment(
        "Not working|Not heating|Gas smell|Water leak|Strange noise|Broken part",
        "لا يعمل|لا يسخن|رائحة غاز|تسريب ماء|صوت غير طبيعي|قطعة مكسورة",
    ),
    Administrative(
        "Not working|No internet|Screen not working|Printer not printing|Very slow",
        "لا يعمل|لا يوجد إنترنت|الشاشة لا تعمل|الطابعة لا تطبع|بطيء جدًا",
    ),
    SafetySystems(
        "False alarm|Not working|Warning light or sound|Needs inspection",
        "إنذار بدون سبب|لا يعمل|ضوء أو صوت تحذير|يحتاج فحص",
    ),
    Other(
        "Not working|Broken|Leak|Strange noise|Needs cleaning",
        "لا يعمل|مكسور|تسريب|صوت غير طبيعي|يحتاج تنظيف",
    );

    val issues: List<String> get() = LocalText(issuesEn, issuesAr).text.split("|")
}

/** The newest open request on a machine, whoever reported it. */
data class OpenRequest(val number: String, val status: ReqStatus)

data class Equipment(
    val id: Int,
    val code: String,
    val givenName: String,
    val dept: LocalText,
    val location: String,
    val category: EquipCategory,
    val autoEscalates: Boolean,
    val openRequest: OpenRequest? = null,
) {
    val name: String get() = givenName.ifEmpty { s("GeneralFault") }
}
