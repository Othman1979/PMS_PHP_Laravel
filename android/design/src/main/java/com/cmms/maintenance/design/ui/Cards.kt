package com.cmms.maintenance.design.ui

import androidx.compose.foundation.background
import androidx.compose.foundation.border
import androidx.compose.foundation.clickable
import androidx.compose.foundation.layout.*
import androidx.compose.foundation.shape.CircleShape
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.material3.Icon
import androidx.compose.material3.Text
import androidx.compose.runtime.Composable
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.clip
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.text.style.TextOverflow
import androidx.compose.ui.unit.Dp
import androidx.compose.ui.unit.TextUnit
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp
import com.cmms.maintenance.design.i18n.s

fun Modifier.cardSurface(): Modifier =
    fillMaxWidth().clip(CardShape).background(CmmsSurface).border(1.dp, CmmsBorder, CardShape)

@Composable
fun CmmsCard(content: @Composable ColumnScope.() -> Unit) {
    Column(Modifier.cardSurface().padding(14.dp), content = content)
}

@Composable
fun BodyText(
    text: String,
    modifier: Modifier = Modifier,
    fontSize: TextUnit = 13.sp,
    weight: FontWeight? = null,
    color: Color = CmmsText,
    maxLines: Int = Int.MAX_VALUE,
    lineHeight: TextUnit = TextUnit.Unspecified,
) {
    Text(
        text, modifier, color = color, fontSize = fontSize, fontWeight = weight,
        lineHeight = lineHeight, maxLines = maxLines, overflow = TextOverflow.Ellipsis,
    )
}

@Composable
fun MutedText(
    text: String,
    modifier: Modifier = Modifier,
    fontSize: TextUnit = 12.sp,
    weight: FontWeight? = null,
    maxLines: Int = Int.MAX_VALUE,
    lineHeight: TextUnit = TextUnit.Unspecified,
) {
    BodyText(text, modifier, fontSize, weight, CmmsMuted, maxLines, lineHeight)
}

@Composable
fun ErrorText(message: String) {
    BodyText(message, fontSize = 14.5.sp, color = CmmsDanger)
}

@Composable
fun SectionTitle(text: String, modifier: Modifier = Modifier) {
    BodyText(text, modifier, weight = FontWeight.SemiBold)
}

@Composable
fun KeyVal(label: String, value: @Composable () -> Unit) {
    Row(Modifier.fillMaxWidth().padding(vertical = 5.dp)) {
        MutedText(label, Modifier.width(110.dp), fontSize = 11.5.sp, weight = FontWeight.Medium)
        Box(Modifier.weight(1f)) { value() }
    }
}

@Composable
fun LocationText(location: String, maxLines: Int = 1) {
    Row(verticalAlignment = Alignment.CenterVertically) {
        Icon(CmmsIcons.Pin, contentDescription = null, tint = CmmsMuted, modifier = Modifier.size(12.dp))
        Spacer(Modifier.width(2.dp))
        MutedText(location, maxLines = maxLines)
    }
}

@Composable
fun InitialAvatar(name: String, size: Dp, fontSize: TextUnit) {
    Box(Modifier.size(size).clip(CircleShape).background(CmmsPrimaryLight), contentAlignment = Alignment.Center) {
        BodyText(name.take(1), fontSize = fontSize, weight = FontWeight.Bold, color = CmmsPrimaryEmphasis)
    }
}

@Composable
fun EquipmentIcon(size: Dp, iconSize: Dp, corner: Dp) {
    Box(
        Modifier.size(size).clip(RoundedCornerShape(corner)).background(CmmsPrimaryLight),
        contentAlignment = Alignment.Center,
    ) {
        Icon(CmmsIcons.Refrigerator, contentDescription = null, tint = CmmsPrimary, modifier = Modifier.size(iconSize))
    }
}

@Composable
fun BrandIcon(size: Dp) {
    Box(Modifier.size(size).clip(CardShape).background(CmmsPrimary), contentAlignment = Alignment.Center) {
        Icon(CmmsIcons.Wrench, contentDescription = null, tint = Color.White, modifier = Modifier.size(size * 0.55f))
    }
}

@Composable
fun LoadingCard(failed: Boolean, failedMessage: String, onRetry: () -> Unit) {
    Column(
        Modifier.fillMaxWidth().clip(CardShape).background(CmmsSurface).padding(16.dp),
        horizontalAlignment = Alignment.CenterHorizontally,
    ) {
        MutedText(if (failed) failedMessage else s("Loading"), fontSize = 13.sp)
        if (failed) {
            BodyText(
                s("Retry"), Modifier.padding(top = 8.dp).clickable(onClick = onRetry),
                weight = FontWeight.SemiBold, color = CmmsPrimary,
            )
        }
    }
}
