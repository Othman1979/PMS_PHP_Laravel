package com.cmms.maintenance.design.ui

import androidx.compose.foundation.background
import androidx.compose.foundation.clickable
import androidx.compose.foundation.layout.*
import androidx.compose.foundation.lazy.LazyColumn
import androidx.compose.foundation.lazy.LazyListScope
import androidx.compose.material3.Icon
import androidx.compose.runtime.Composable
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.clip
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.unit.Dp
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp
import com.cmms.maintenance.design.data.AppState
import com.cmms.maintenance.design.data.Session
import com.cmms.maintenance.design.i18n.s

@Composable
fun TechPage(content: LazyListScope.() -> Unit) {
    Column(Modifier.fillMaxSize().background(CmmsBackground)) {
        TechBar()
        PageList(content)
    }
}

@Composable
fun EmployeePage(onMyRequests: () -> Unit, content: LazyListScope.() -> Unit) {
    Column(Modifier.fillMaxSize().background(CmmsBackground)) {
        EmployeeBar(onMyRequests)
        PageList(content)
    }
}

@Composable
private fun PageList(content: LazyListScope.() -> Unit) {
    LazyColumn(
        modifier = Modifier.fillMaxSize(),
        contentPadding = PaddingValues(start = 12.dp, top = 12.dp, end = 12.dp, bottom = 34.dp),
        verticalArrangement = Arrangement.spacedBy(10.dp),
        content = content,
    )
}

@Composable
fun EmployeeBar(onMyRequests: () -> Unit) {
    TopBar(CmmsBackground, verticalPadding = 8.dp, minHeight = 44.dp) {
        BrandIcon(30.dp)
        Spacer(Modifier.width(8.dp))
        BarTitle(s("QuickRequest"))
        BarIcon(CmmsIcons.Globe, AppState::toggleLanguage)
        Spacer(Modifier.width(2.dp))
        Row(
            modifier = Modifier.clip(ControlShape).clickable(onClick = onMyRequests).padding(6.dp),
            verticalAlignment = Alignment.CenterVertically,
        ) {
            Icon(CmmsIcons.List, contentDescription = null, tint = CmmsPrimary, modifier = Modifier.size(18.dp))
            Spacer(Modifier.width(4.dp))
            BodyText(s("MyRequests"), fontSize = 12.sp, weight = FontWeight.SemiBold, color = CmmsPrimary, maxLines = 1)
        }
        Spacer(Modifier.width(2.dp))
        BarIcon(CmmsIcons.Logout, AppState::signOut)
    }
}

@Composable
private fun TechBar() {
    TopBar(CmmsSurface, verticalPadding = 0.dp, minHeight = 48.dp) {
        BrandIcon(26.dp)
        Spacer(Modifier.width(8.dp))
        BarTitle(s("AppName"))
        BarIcon(CmmsIcons.Bell, AppState::markAllRead, badge = AppState.unread)
        BarIcon(CmmsIcons.Globe, AppState::toggleLanguage)
        Spacer(Modifier.width(4.dp))
        InitialAvatar(Session.displayName, size = 28.dp, fontSize = 12.sp)
        Spacer(Modifier.width(6.dp))
        BodyText(Session.displayName, fontSize = 12.5.sp, weight = FontWeight.Medium, maxLines = 1)
        BarIcon(CmmsIcons.Logout, AppState::signOut)
    }
}

@Composable
private fun TopBar(background: Color, verticalPadding: Dp, minHeight: Dp, content: @Composable RowScope.() -> Unit) {
    Row(
        modifier = Modifier
            .fillMaxWidth()
            .background(background)
            .padding(horizontal = 12.dp, vertical = verticalPadding)
            .heightIn(min = minHeight),
        verticalAlignment = Alignment.CenterVertically,
        content = content,
    )
    Box(Modifier.fillMaxWidth().height(1.dp).background(CmmsBorder))
}

@Composable
private fun RowScope.BarTitle(text: String) {
    BodyText(text, Modifier.weight(1f), fontSize = 14.sp, weight = FontWeight.SemiBold, maxLines = 1)
}
