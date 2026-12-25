package com.cmms.maintenance.design.data

import android.net.Uri
import com.cmms.maintenance.design.i18n.s
import com.cmms.maintenance.design.model.CmmsRequest
import com.cmms.maintenance.design.model.Equipment
import com.cmms.maintenance.design.model.RequestOptions
import kotlinx.coroutines.Dispatchers
import kotlinx.coroutines.withContext
import okhttp3.MediaType.Companion.toMediaType
import okhttp3.MultipartBody
import okhttp3.RequestBody
import okhttp3.RequestBody.Companion.toRequestBody
import okio.buffer
import okio.source
import org.json.JSONObject
import java.net.URLEncoder

sealed interface LoginResult {
    data class Ok(val id: Int, val token: String, val name: String, val username: String, val role: String) : LoginResult
    data object Invalid : LoginResult
    data object TooManyAttempts : LoginResult
    data object Unreachable : LoginResult
    data class Failed(val code: Int) : LoginResult
}

data class NotifItem(val id: Long, val title: String, val body: String, val read: Boolean)
data class NotifPage(val unread: Int, val items: List<NotifItem>)
data class TaskLists(val open: List<CmmsRequest>, val done: List<CmmsRequest>)

object Api {
    private const val MAX_PHOTO_BYTES = 10 * 1024 * 1024
    private val PHOTO_EXTENSIONS = mapOf("image/jpeg" to "jpg", "image/png" to "png", "image/webp" to "webp", "image/gif" to "gif")

    suspend fun login(serverUrl: String, username: String, password: String): LoginResult {
        val credentials = JSONObject().put("username", username).put("password", password)
        val reply = Http.send("/api/login", Http.jsonBody(credentials), server = Session.normalizeUrl(serverUrl), token = null)
        val message = reply.json?.optString("message").orEmpty()
        return when {
            reply.ok -> reply.readOrNull {
                LoginResult.Ok(
                    id = it.getInt("id"),
                    token = it.getString("token"),
                    name = it.optString("name", username),
                    username = it.optString("username", username),
                    role = it.getString("role"),
                )
            } ?: LoginResult.Unreachable
            reply.code == 0 -> LoginResult.Unreachable
            reply.code == 429 || "Too many" in message || "محاولات" in message -> LoginResult.TooManyAttempts
            reply.code == 422 -> LoginResult.Invalid
            else -> LoginResult.Failed(reply.code)
        }
    }

    suspend fun configuration(): JSONObject? = Http.get("/api/mobile-config").readOrNull { it }

    suspend fun broadcastAuth(socketId: String, channel: String): String? =
        Http.post("/api/broadcasting/auth", JSONObject().put("socket_id", socketId).put("channel_name", channel))
            .readOrNull { it.getString("auth") }

    suspend fun notifications(): NotifPage? = Http.get("/api/notifications").readOrNull { json ->
        NotifPage(
            unread = json.optInt("unread"),
            items = json.getJSONArray("items").mapObjects {
                NotifItem(it.optLong("id"), it.text("title"), it.text("body"), it.optBoolean("read"))
            },
        )
    }

    suspend fun markAllNotificationsRead(): Boolean = Http.post("/api/notifications/read-all").ok

    suspend fun tasks(): TaskLists? = Http.get("/api/tasks").readOrNull { json ->
        TaskLists(json.getJSONArray("tasks").mapObjects(::parseRequest), json.getJSONArray("done").mapObjects(::parseRequest))
    }

    suspend fun myRequests(): List<CmmsRequest>? = Http.get("/api/my-requests").readOrNull {
        it.getJSONArray("items").mapObjects(::parseRequest)
    }

    suspend fun options(): RequestOptions = Http.get("/api/request-options").read(::parseOptions)

    suspend fun equipment(query: String): List<Equipment> =
        Http.get("/api/equipment?q=" + URLEncoder.encode(equipmentCode(query), "UTF-8"))
            .read { it.getJSONArray("items").mapObjects(::parseEquipment) }

    fun equipmentCode(query: String): String {
        val text = query.trim()
        if ("://" !in text) return text
        val path = Uri.parse(text).path.orEmpty().trimEnd('/')
        return path.substringAfter("/r/", missingDelimiterValue = path.substringAfterLast('/'))
    }

    suspend fun request(id: Int): CmmsRequest = Http.get("/api/requests/$id").readRequest()

    suspend fun mutate(id: Int, action: String, data: JSONObject): CmmsRequest =
        Http.post("/api/requests/$id/$action", data).readRequest()

    suspend fun createRequest(data: JSONObject, photo: Uri?): CmmsRequest {
        val body = if (photo == null) Http.jsonBody(data) else photoForm(data, photo)
        return Http.send("/api/requests", body).readRequest()
    }

    private fun Reply.readRequest(): CmmsRequest = read { parseRequest(it.getJSONObject("request")) }

    private suspend fun photoForm(data: JSONObject, photo: Uri): RequestBody = withContext(Dispatchers.IO) {
        val mime = Session.context.contentResolver.getType(photo).orEmpty()
        val extension = PHOTO_EXTENSIONS[mime] ?: throw ApiException(s("PhotoType"))
        val form = MultipartBody.Builder().setType(MultipartBody.FORM)
        data.keys().forEach { key ->
            val value = data.get(key)
            form.addFormDataPart(key, if (value is Boolean) (if (value) "1" else "0") else value.toString())
        }
        form.addFormDataPart("photo", "photo.$extension", readPhoto(photo).toRequestBody(mime.toMediaType())).build()
    }

    private fun readPhoto(photo: Uri): ByteArray {
        val bytes = runCatching {
            Session.context.contentResolver.openInputStream(photo)!!.source().buffer().use { source ->
                if (source.request(MAX_PHOTO_BYTES + 1L)) null else source.readByteArray()
            }
        }.getOrElse { throw ApiException(s("PhotoUnreadable")) }
        return bytes ?: throw ApiException(s("PhotoTooLarge"))
    }
}
