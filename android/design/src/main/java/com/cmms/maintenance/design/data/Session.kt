package com.cmms.maintenance.design.data

import android.content.Context
import android.content.SharedPreferences
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.setValue
import com.cmms.maintenance.design.i18n.Lang

object Session {
    // The WebView activity in :app reads the same file and the server_url and last_notif_id keys.
    private const val PREFS = "cmms"
    private const val KEY_URL = "server_url"
    private const val KEY_ROLE = "auth_role"
    private const val KEY_NAME = "auth_name"
    private const val KEY_USERNAME = "auth_username"
    private const val KEY_USER_ID = "auth_user_id"
    private const val KEY_TOKEN = "auth_token"
    private const val KEY_LAST_NOTIF = "last_notif_id"
    private const val KEY_BATTERY_ASKED = "battery_asked"
    private const val KEY_LANGUAGE = "language"
    private const val OLD_DEFAULT_URL = "http://192.168.1.30:8000"
    const val DEFAULT_URL = "https://darkgreen-cattle-882066.hostingersite.com"

    lateinit var context: Context
        private set
    private lateinit var prefs: SharedPreferences

    var token by mutableStateOf<String?>(null)
        private set

    fun init(context: Context) {
        this.context = context.applicationContext
        prefs = context.getSharedPreferences(PREFS, Context.MODE_PRIVATE)
        if (prefs.getString(KEY_URL, null) == OLD_DEFAULT_URL) prefs.edit().remove(KEY_URL).apply()
        token = prefs.getString(KEY_TOKEN, null)
        Lang.current = language
    }

    var serverUrl: String
        get() = normalizeUrl(prefs.getString(KEY_URL, null).orEmpty()).ifEmpty { DEFAULT_URL }
        set(value) = prefs.edit().putString(KEY_URL, normalizeUrl(value)).apply()

    val role: String? get() = prefs.getString(KEY_ROLE, null)
    val displayName: String get() = prefs.getString(KEY_NAME, null).orEmpty()
    val username: String get() = prefs.getString(KEY_USERNAME, null).orEmpty()
    val userId: Int get() = prefs.getInt(KEY_USER_ID, 0)
    val isLoggedIn: Boolean get() = token != null && role != null

    var lastNotifId: Long
        get() = prefs.getLong(KEY_LAST_NOTIF, 0L)
        set(value) = prefs.edit().putLong(KEY_LAST_NOTIF, value).apply()

    var batteryAsked: Boolean
        get() = prefs.getBoolean(KEY_BATTERY_ASKED, false)
        set(value) = prefs.edit().putBoolean(KEY_BATTERY_ASKED, value).apply()

    var language: String
        get() = prefs.getString(KEY_LANGUAGE, "ar") ?: "ar"
        set(value) = prefs.edit().putString(KEY_LANGUAGE, value).apply()

    fun saveLogin(login: LoginResult.Ok) {
        prefs.edit()
            .putInt(KEY_USER_ID, login.id)
            .putString(KEY_TOKEN, login.token)
            .putString(KEY_NAME, login.name)
            .putString(KEY_USERNAME, login.username)
            .putString(KEY_ROLE, login.role)
            .putLong(KEY_LAST_NOTIF, 0L)
            .apply()
        token = login.token
    }

    fun clearLogin() {
        prefs.edit()
            .remove(KEY_ROLE).remove(KEY_NAME).remove(KEY_USERNAME)
            .remove(KEY_USER_ID).remove(KEY_TOKEN).remove(KEY_LAST_NOTIF)
            .apply()
        token = null
    }

    fun normalizeUrl(url: String): String {
        val trimmed = url.trim().removeSuffix("/")
        val hasScheme = trimmed.startsWith("http://") || trimmed.startsWith("https://")
        return if (trimmed.isEmpty() || hasScheme) trimmed else "http://$trimmed"
    }
}
