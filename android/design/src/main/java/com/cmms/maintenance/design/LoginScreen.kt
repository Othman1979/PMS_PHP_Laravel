package com.cmms.maintenance.design

import androidx.compose.foundation.background
import androidx.compose.foundation.clickable
import androidx.compose.foundation.layout.*
import androidx.compose.foundation.rememberScrollState
import androidx.compose.foundation.verticalScroll
import androidx.compose.material3.CircularProgressIndicator
import androidx.compose.material3.Icon
import androidx.compose.material3.Text
import androidx.compose.runtime.*
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.clip
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.text.style.TextAlign
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp
import com.cmms.maintenance.design.data.Api
import com.cmms.maintenance.design.data.AppState
import com.cmms.maintenance.design.data.LoginResult
import com.cmms.maintenance.design.data.Session
import com.cmms.maintenance.design.i18n.s
import com.cmms.maintenance.design.ui.*
import kotlinx.coroutines.launch

@Composable
fun LoginScreen(onLogin: (LoginResult.Ok) -> Unit) {
    var username by remember { mutableStateOf(Session.username) }
    var password by remember { mutableStateOf("") }
    var server by remember { mutableStateOf(Session.serverUrl) }
    var busy by remember { mutableStateOf(false) }
    var error by remember { mutableStateOf(if (AppState.sessionExpired) s("SessionExpired") else null) }
    val scope = rememberCoroutineScope()

    fun submit() {
        if (busy || username.isBlank() || password.isBlank()) return
        busy = true
        scope.launch {
            when (val result = Api.login(server, username.trim(), password)) {
                is LoginResult.Ok -> {
                    Session.serverUrl = server
                    onLogin(result)
                }
                LoginResult.Invalid -> error = s("InvalidLogin")
                LoginResult.TooManyAttempts -> error = s("TooManyAttempts")
                LoginResult.Unreachable -> error = s("ServerUnreachable")
                is LoginResult.Failed -> error = s("ServerUnreachable") + " (${result.code})"
            }
            busy = false
        }
    }

    Column(
        modifier = Modifier
            .fillMaxSize()
            .background(CmmsBackground)
            .verticalScroll(rememberScrollState())
            .padding(24.dp),
        horizontalAlignment = Alignment.CenterHorizontally,
        verticalArrangement = Arrangement.Center,
    ) {
        Row(Modifier.fillMaxWidth(), horizontalArrangement = Arrangement.End) {
            BarIcon(CmmsIcons.Globe, AppState::toggleLanguage)
        }
        Spacer(Modifier.height(16.dp))
        BrandIcon(64.dp)
        Spacer(Modifier.height(14.dp))
        BodyText(s("AppName"), fontSize = 20.sp, weight = FontWeight.SemiBold)
        Spacer(Modifier.height(4.dp))
        Text(s("LoginTagline"), fontSize = 12.sp, color = CmmsMuted, textAlign = TextAlign.Center, lineHeight = 17.sp)
        Spacer(Modifier.height(24.dp))

        CmmsCard {
            FieldLabel(s("UserName"), fontSize = 11.5.sp)
            CmmsField(username, { username = it; error = null }, placeholder = s("UserName"), minHeight = 46.dp)
            Spacer(Modifier.height(12.dp))
            FieldLabel(s("Password"), fontSize = 11.5.sp)
            CmmsField(password, { password = it; error = null }, placeholder = s("Password"), minHeight = 46.dp, password = true)
            error?.let { LoginError(it) }
            Spacer(Modifier.height(16.dp))
            CmmsButton(
                text = s(if (busy) "SigningIn" else "Login"),
                onClick = ::submit,
                modifier = Modifier.fillMaxWidth(),
                icon = if (busy) null else CmmsIcons.Send,
                enabled = !busy,
                minHeight = 48.dp,
            )
            if (busy) {
                Spacer(Modifier.height(8.dp))
                CircularProgressIndicator(
                    modifier = Modifier.align(Alignment.CenterHorizontally).size(18.dp),
                    color = CmmsPrimary,
                    strokeWidth = 2.dp,
                )
            }
        }
        Spacer(Modifier.height(16.dp))
        ServerCard(server, onServer = { server = it })
    }
}

@Composable
private fun LoginError(message: String) {
    Spacer(Modifier.height(10.dp))
    Row(
        Modifier
            .fillMaxWidth()
            .clip(ControlShape)
            .background(CmmsDanger.copy(alpha = 0.08f))
            .padding(horizontal = 10.dp, vertical = 8.dp),
    ) {
        Icon(CmmsIcons.AlertTriangle, contentDescription = null, tint = CmmsDanger, modifier = Modifier.size(15.dp))
        Spacer(Modifier.width(6.dp))
        BodyText(message, fontSize = 12.sp, color = CmmsDanger)
    }
}

@Composable
private fun ServerCard(server: String, onServer: (String) -> Unit) {
    var expanded by remember { mutableStateOf(false) }
    Column(Modifier.cardSurface().padding(horizontal = 12.dp, vertical = 10.dp)) {
        Row(
            modifier = Modifier.fillMaxWidth().clickable { expanded = !expanded },
            verticalAlignment = Alignment.CenterVertically,
        ) {
            Icon(CmmsIcons.ChevronDown, contentDescription = null, tint = CmmsMuted, modifier = Modifier.size(16.dp))
            Spacer(Modifier.width(6.dp))
            Column(Modifier.weight(1f)) {
                BodyText(s("ServerUrl"), fontSize = 11.5.sp, weight = FontWeight.Medium)
                if (!expanded) MutedText(server, fontSize = 11.sp, maxLines = 1)
            }
        }
        if (expanded) {
            Spacer(Modifier.height(8.dp))
            CmmsField(server, onServer, placeholder = Session.DEFAULT_URL)
            Spacer(Modifier.height(4.dp))
            MutedText(s("ServerUrlHint"), fontSize = 10.5.sp, lineHeight = 14.sp)
        }
    }
}
