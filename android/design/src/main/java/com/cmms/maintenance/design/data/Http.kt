package com.cmms.maintenance.design.data

import com.cmms.maintenance.design.i18n.Lang
import com.cmms.maintenance.design.i18n.s
import kotlinx.coroutines.Dispatchers
import kotlinx.coroutines.currentCoroutineContext
import kotlinx.coroutines.ensureActive
import kotlinx.coroutines.withContext
import okhttp3.MediaType.Companion.toMediaType
import okhttp3.RequestBody
import okhttp3.RequestBody.Companion.toRequestBody
import okio.buffer
import okio.sink
import org.json.JSONException
import org.json.JSONObject
import java.net.HttpURLConnection
import java.net.URL

class ApiException(message: String, val code: Int = 0) : Exception(message)

internal class Reply(val code: Int, body: String) {
    val ok = code in 200..299
    val json: JSONObject? = runCatching { JSONObject(body) }.getOrNull()

    fun <T> read(parse: (JSONObject) -> T): T {
        if (!ok || json == null) throw ApiException(errorMessage(), code)
        return try {
            parse(json)
        } catch (e: JSONException) {
            throw ApiException(s("ServerUncertain"))
        }
    }

    fun <T> readOrNull(parse: (JSONObject) -> T): T? = try {
        read(parse)
    } catch (e: ApiException) {
        null
    }

    private fun errorMessage(): String {
        val errors = json?.optJSONObject("errors")
        val messages = errors?.keys()?.asSequence()?.mapNotNull { errors.optJSONArray(it)?.optString(0) }
        return messages?.joinToString("\n").orEmpty().ifBlank {
            when (code) {
                401 -> s("SessionExpired")
                403 -> s("NoRequestAccess")
                409 -> s("RequestChanged")
                else -> s("ServerUncertain")
            }
        }
    }
}

internal object Http {
    private const val TIMEOUT_MS = 10_000
    private val JSON = "application/json".toMediaType()

    suspend fun get(path: String): Reply = send(path)

    suspend fun post(path: String, data: JSONObject = JSONObject()): Reply = send(path, jsonBody(data))

    fun jsonBody(data: JSONObject): RequestBody = data.toString().toByteArray().toRequestBody(JSON)

    suspend fun send(
        path: String,
        body: RequestBody? = null,
        server: String = Session.serverUrl,
        token: String? = Session.token,
    ): Reply {
        val reply = withContext(Dispatchers.IO) {
            try {
                exchange(server + path, body, token)
            } catch (e: Exception) {
                Reply(0, "")
            }
        }
        if (reply.code == 401 && token != null) {
            AppState.expireSession(token)
            currentCoroutineContext().ensureActive()
        }
        return reply
    }

    private fun exchange(url: String, body: RequestBody?, token: String?): Reply {
        val connection = URL(url).openConnection() as HttpURLConnection
        connection.connectTimeout = TIMEOUT_MS
        connection.readTimeout = TIMEOUT_MS
        connection.setRequestProperty("Accept", "application/json")
        connection.setRequestProperty("Accept-Language", if (Lang.isRtl) "ar" else "en")
        if (token != null) connection.setRequestProperty("Authorization", "Bearer $token")
        if (body != null) {
            connection.requestMethod = "POST"
            connection.doOutput = true
            connection.setRequestProperty("Content-Type", body.contentType().toString())
            connection.outputStream.sink().buffer().use(body::writeTo)
        }
        val code = connection.responseCode
        val stream = if (code in 200..299) connection.inputStream else connection.errorStream
        val text = stream?.bufferedReader()?.use { it.readText() }.orEmpty()
        connection.disconnect()
        return Reply(code, text)
    }
}
