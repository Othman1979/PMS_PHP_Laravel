package com.cmms.maintenance.design.data

import android.util.Log
import kotlinx.coroutines.CoroutineScope
import kotlinx.coroutines.Dispatchers
import kotlinx.coroutines.Job
import kotlinx.coroutines.SupervisorJob
import kotlinx.coroutines.cancelChildren
import kotlinx.coroutines.delay
import kotlinx.coroutines.launch
import okhttp3.HttpUrl.Companion.toHttpUrl
import okhttp3.OkHttpClient
import okhttp3.Request
import okhttp3.Response
import okhttp3.WebSocket
import okhttp3.WebSocketListener
import org.json.JSONObject
import java.util.concurrent.TimeUnit

object Realtime {
    private const val TAG = "CmmsRealtime"
    private const val MIN_BACKOFF_MS = 1_000L
    private const val MAX_BACKOFF_MS = 30_000L
    private const val DEFAULT_POLL_SECONDS = 15
    private const val TICKS_PER_CONFIG_CHECK = 4
    private val LOOPBACK_HOSTS = listOf("localhost", "127.0.0.1", "0.0.0.0")

    private val scope = CoroutineScope(SupervisorJob() + Dispatchers.Main.immediate)
    private val client by lazy {
        OkHttpClient.Builder()
            .pingInterval(25, TimeUnit.SECONDS)
            .readTimeout(0, TimeUnit.MILLISECONDS)
            .connectTimeout(10, TimeUnit.SECONDS)
            .build()
    }

    private var pollJob: Job? = null
    private var reconnectJob: Job? = null
    private var socket: WebSocket? = null
    private var socketUrl: String? = null
    private var everConnected = false
    private var backoffMs = MIN_BACKOFF_MS

    fun start() {
        if (pollJob?.isActive == true || !Session.isLoggedIn) return
        everConnected = false
        backoffMs = MIN_BACKOFF_MS
        pollJob = scope.launch { poll() }
    }

    fun stop() {
        scope.coroutineContext.cancelChildren()
        socket?.close(1000, "logout")
        socket = null
        socketUrl = null
    }

    private suspend fun poll() {
        var pollSeconds = DEFAULT_POLL_SECONDS
        var ticks = 0
        while (true) {
            AppState.refreshAll()
            if (ticks++ % TICKS_PER_CONFIG_CHECK == 0) {
                val config = Api.configuration()
                if (config != null) {
                    pollSeconds = config.optInt("pollSeconds", DEFAULT_POLL_SECONDS).coerceIn(10, 300)
                    useSocket(socketUrl(config))
                }
            }
            delay(pollSeconds * 1000L)
        }
    }

    private fun socketUrl(config: JSONObject): String? = runCatching {
        val offered = config.getJSONObject("websocket")
        val server = Session.serverUrl.toHttpUrl()
        server.newBuilder()
            .scheme(if (offered.getString("scheme") == "wss") "https" else "http")
            .host(offered.getString("host").takeUnless { it in LOOPBACK_HOSTS } ?: server.host)
            .port(offered.getInt("port"))
            .encodedPath("/app/").addPathSegment(offered.getString("key"))
            .query("protocol=7&client=cmms-android&version=1.1")
            .build().toString()
    }.getOrNull()

    private fun useSocket(url: String?) {
        if (url == socketUrl) return
        socketUrl = url
        reconnectJob?.cancel()
        socket?.close(1000, "configuration changed")
        socket = null
        if (url != null) connect()
    }

    private fun connect() {
        val url = socketUrl ?: return
        socket?.close(1000, "reconnect")
        socket = client.newWebSocket(Request.Builder().url(url).build(), Listener)
    }

    private fun scheduleReconnect() {
        if (socketUrl == null) return
        reconnectJob?.cancel()
        val wait = backoffMs
        backoffMs = (backoffMs * 2).coerceAtMost(MAX_BACKOFF_MS)
        reconnectJob = scope.launch {
            delay(wait)
            connect()
        }
    }

    private fun onEstablished(socketId: String) {
        if (everConnected) AppState.refreshAll()
        everConnected = true
        if (Session.role == "Technician") subscribe(socketId, "private-technician.${Session.userId}")
        subscribe(socketId, "private-user.${Session.userId}")
    }

    private fun subscribe(socketId: String, channel: String) {
        scope.launch {
            val auth = Api.broadcastAuth(socketId, channel)
            if (auth == null) {
                Log.w(TAG, "auth failed for $channel")
                scheduleReconnect()
            } else {
                val data = JSONObject().put("channel", channel).put("auth", auth)
                socket?.send(JSONObject().put("event", "pusher:subscribe").put("data", data).toString())
            }
        }
    }

    private fun onMessage(socket: WebSocket, message: JSONObject) {
        when (message.optString("event")) {
            "pusher:connection_established" -> onEstablished(JSONObject(message.optString("data")).optString("socket_id"))
            // Not on connection_established: a rejected token would then reconnect every second.
            "pusher_internal:subscription_succeeded" -> backoffMs = MIN_BACKOFF_MS
            "pusher:ping" -> socket.send("""{"event":"pusher:pong","data":{}}""")
            "pusher:error" -> {
                Log.w(TAG, "server error: $message")
                socket.close(4000, "error")
            }
            "request.changed" -> AppState.refreshRequests()
            "notification" -> AppState.refreshNotifications()
        }
    }

    private object Listener : WebSocketListener() {
        override fun onMessage(webSocket: WebSocket, text: String) = onCurrent(webSocket) {
            try {
                onMessage(webSocket, JSONObject(text))
            } catch (e: Exception) {
                Log.w(TAG, "bad frame", e)
            }
        }

        override fun onFailure(webSocket: WebSocket, t: Throwable, response: Response?) = onCurrent(webSocket) {
            Log.w(TAG, "failure: ${t.message}")
            scheduleReconnect()
        }

        override fun onClosed(webSocket: WebSocket, code: Int, reason: String) = onCurrent(webSocket) { scheduleReconnect() }

        private fun onCurrent(webSocket: WebSocket, action: () -> Unit) {
            scope.launch { if (webSocket === socket) action() }
        }
    }
}
