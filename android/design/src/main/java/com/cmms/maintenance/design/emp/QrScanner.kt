package com.cmms.maintenance.design.emp

import android.annotation.SuppressLint
import android.content.Context
import android.net.Uri
import android.webkit.PermissionRequest
import android.webkit.WebChromeClient
import android.webkit.WebResourceRequest
import android.webkit.WebView
import android.webkit.WebViewClient
import androidx.compose.foundation.background
import androidx.compose.foundation.layout.*
import androidx.compose.runtime.Composable
import androidx.compose.ui.Modifier
import androidx.compose.ui.unit.dp
import androidx.compose.ui.viewinterop.AndroidView
import androidx.compose.ui.window.Dialog
import com.cmms.maintenance.design.data.Session
import com.cmms.maintenance.design.i18n.Lang
import com.cmms.maintenance.design.i18n.s
import com.cmms.maintenance.design.ui.CmmsOutlineButton
import com.cmms.maintenance.design.ui.CmmsSurface

@Composable
internal fun QrScanner(onClose: () -> Unit, onCode: (String) -> Unit) {
    Dialog(onDismissRequest = onClose) {
        Column(Modifier.fillMaxSize().background(CmmsSurface).padding(12.dp)) {
            CmmsOutlineButton(s("Back"), onClose)
            AndroidView(
                modifier = Modifier.weight(1f).fillMaxWidth(),
                factory = { context -> scannerView(context, onCode) },
                onRelease = { view ->
                    view.stopLoading()
                    view.loadUrl("about:blank")
                    view.destroy()
                },
            )
        }
    }
}

@SuppressLint("SetJavaScriptEnabled")
private fun scannerView(context: Context, onCode: (String) -> Unit) = WebView(context).apply {
    settings.javaScriptEnabled = true
    settings.mediaPlaybackRequiresUserGesture = false
    settings.allowFileAccess = false
    settings.allowContentAccess = false
    webChromeClient = CameraGrant(Uri.parse(Session.serverUrl))
    webViewClient = object : WebViewClient() {
        override fun shouldOverrideUrlLoading(view: WebView, request: WebResourceRequest): Boolean {
            val url = request.url
            if (url.scheme == "cmms" && url.host == "equipment") url.getQueryParameter("code")?.let(onCode)
            return true
        }
    }
    loadUrl("${Session.serverUrl}/mobile-scanner.html?lang=${Lang.current}")
}

private class CameraGrant(private val server: Uri) : WebChromeClient() {
    override fun onPermissionRequest(request: PermissionRequest) {
        val camera = PermissionRequest.RESOURCE_VIDEO_CAPTURE
        val fromServer = request.origin.scheme == server.scheme && request.origin.encodedAuthority == server.encodedAuthority
        if (fromServer && camera in request.resources) request.grant(arrayOf(camera)) else request.deny()
    }
}
