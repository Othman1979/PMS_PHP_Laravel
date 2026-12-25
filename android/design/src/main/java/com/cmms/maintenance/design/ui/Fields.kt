package com.cmms.maintenance.design.ui

import androidx.compose.foundation.background
import androidx.compose.foundation.border
import androidx.compose.foundation.clickable
import androidx.compose.foundation.layout.*
import androidx.compose.foundation.text.BasicTextField
import androidx.compose.material3.DropdownMenu
import androidx.compose.material3.DropdownMenuItem
import androidx.compose.material3.Icon
import androidx.compose.material3.Text
import androidx.compose.runtime.*
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.clip
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.graphics.SolidColor
import androidx.compose.ui.text.TextStyle
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.text.input.PasswordVisualTransformation
import androidx.compose.ui.text.input.VisualTransformation
import androidx.compose.ui.unit.Dp
import androidx.compose.ui.unit.TextUnit
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp
import com.cmms.maintenance.design.model.CatalogOption

@Composable
fun FieldLabel(text: String, fontSize: TextUnit = 11.sp) {
    MutedText(text, fontSize = fontSize, weight = FontWeight.Medium)
    Spacer(Modifier.height(4.dp))
}

@Composable
fun CmmsField(
    value: String,
    onValue: (String) -> Unit,
    placeholder: String,
    modifier: Modifier = Modifier,
    singleLine: Boolean = true,
    minHeight: Dp = 40.dp,
    password: Boolean = false,
) {
    BasicTextField(
        value = value,
        onValueChange = onValue,
        singleLine = singleLine,
        visualTransformation = if (password) PasswordVisualTransformation() else VisualTransformation.None,
        textStyle = TextStyle(fontSize = 13.5.sp, color = CmmsText),
        cursorBrush = SolidColor(CmmsPrimary),
        modifier = modifier
            .fillMaxWidth()
            .heightIn(min = minHeight)
            .clip(ControlShape)
            .border(1.dp, CmmsControlBorder, ControlShape)
            .background(Color.White)
            .padding(horizontal = 12.dp, vertical = 10.dp),
        decorationBox = { input ->
            Box(contentAlignment = if (singleLine) Alignment.CenterStart else Alignment.TopStart) {
                if (value.isEmpty()) MutedText(placeholder, fontSize = 13.sp, maxLines = if (singleLine) 1 else 3)
                input()
            }
        },
    )
}

@Composable
fun CatalogDropdown(
    label: String,
    options: List<CatalogOption>,
    selectedId: Int?,
    onSelect: (Int) -> Unit,
    numbered: Boolean = true,
) {
    var open by remember { mutableStateOf(false) }
    val title = { option: CatalogOption -> if (numbered) "${option.id} · ${option.label}" else option.label }
    val selected = options.find { it.id == selectedId }
    Column {
        FieldLabel(label)
        Box {
            Row(
                modifier = Modifier
                    .fillMaxWidth()
                    .heightIn(min = 40.dp)
                    .clip(ControlShape)
                    .border(1.dp, CmmsControlBorder, ControlShape)
                    .background(Color.White)
                    .clickable { open = true }
                    .padding(horizontal = 12.dp),
                verticalAlignment = Alignment.CenterVertically,
            ) {
                Text(
                    selected?.let(title) ?: label,
                    fontSize = 13.5.sp,
                    color = if (selected == null) CmmsMuted else CmmsText,
                    modifier = Modifier.weight(1f),
                )
                Icon(CmmsIcons.ChevronDown, contentDescription = null, tint = CmmsMuted, modifier = Modifier.size(16.dp))
            }
            DropdownMenu(expanded = open, onDismissRequest = { open = false }, modifier = Modifier.background(Color.White)) {
                options.forEach { option ->
                    DropdownMenuItem(
                        text = { Text(title(option), fontSize = 13.sp) },
                        onClick = {
                            onSelect(option.id)
                            open = false
                        },
                    )
                }
            }
        }
    }
}
