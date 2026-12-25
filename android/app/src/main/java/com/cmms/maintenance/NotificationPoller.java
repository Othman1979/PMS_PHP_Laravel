package com.cmms.maintenance;

import android.Manifest;
import android.app.Activity;
import android.app.Notification;
import android.app.NotificationChannel;
import android.app.NotificationManager;
import android.app.PendingIntent;
import android.content.Intent;
import android.content.SharedPreferences;
import android.content.pm.PackageManager;
import android.media.AudioAttributes;
import android.os.Build;
import android.provider.Settings;
import android.webkit.CookieManager;

import org.json.JSONArray;
import org.json.JSONObject;

import java.io.ByteArrayOutputStream;
import java.io.IOException;
import java.io.InputStream;
import java.net.HttpURLConnection;
import java.net.URL;
import java.util.concurrent.Executors;
import java.util.concurrent.ScheduledExecutorService;
import java.util.concurrent.TimeUnit;

final class NotificationPoller {

    private static final String KEY_LAST_NOTIF = "last_notif_id";
    private static final String CHANNEL_ID = "cmms_alerts";
    private static final int NOTIF_ID = 100;
    private static final int POLL_SECONDS = 30;
    private static final int TIMEOUT_MS = 8000;

    private final Activity activity;
    private final SharedPreferences prefs;
    private final NotificationManager manager;
    private final ScheduledExecutorService executor = Executors.newSingleThreadScheduledExecutor();
    private int shownUnread = -1;

    NotificationPoller(Activity activity, SharedPreferences prefs) {
        this.activity = activity;
        this.prefs = prefs;
        manager = activity.getSystemService(NotificationManager.class);
    }

    void start() {
        createChannel();
        if (Build.VERSION.SDK_INT >= Build.VERSION_CODES.TIRAMISU
                && activity.checkSelfPermission(Manifest.permission.POST_NOTIFICATIONS) != PackageManager.PERMISSION_GRANTED) {
            activity.requestPermissions(new String[]{Manifest.permission.POST_NOTIFICATIONS}, MainActivity.REQ_NOTIFY);
        }
        executor.scheduleWithFixedDelay(this::poll, 0, POLL_SECONDS, TimeUnit.SECONDS);
    }

    void stop() {
        executor.shutdownNow();
    }

    private void createChannel() {
        if (Build.VERSION.SDK_INT < Build.VERSION_CODES.O) {
            return;
        }
        NotificationChannel channel = new NotificationChannel(CHANNEL_ID, "CMMS Alerts / تنبيهات", NotificationManager.IMPORTANCE_HIGH);
        channel.setDescription("New maintenance alerts");
        channel.setShowBadge(true);
        channel.enableVibration(true);
        channel.setSound(Settings.System.DEFAULT_NOTIFICATION_URI,
                new AudioAttributes.Builder().setUsage(AudioAttributes.USAGE_NOTIFICATION).build());
        manager.createNotificationChannel(channel);
    }

    // An exception that escapes here would cancel every later poll.
    private void poll() {
        try {
            String url = prefs.getString(MainActivity.KEY_URL, null);
            if (url == null) {
                return;
            }
            String base = url.endsWith("/") ? url.substring(0, url.length() - 1) : url;
            JSONObject page = fetch(base);
            if (page != null && page.has("items")) {
                show(base, page.getJSONArray("items"), page.optInt("unread"));
            }
        } catch (Exception ignored) {
        }
    }

    private static JSONObject fetch(String base) throws Exception {
        HttpURLConnection connection = (HttpURLConnection) new URL(base + "/notifications").openConnection();
        connection.setConnectTimeout(TIMEOUT_MS);
        connection.setReadTimeout(TIMEOUT_MS);
        connection.setInstanceFollowRedirects(false);
        connection.setRequestProperty("Accept", "application/json");
        String cookie = CookieManager.getInstance().getCookie(base);
        if (cookie != null) {
            connection.setRequestProperty("Cookie", cookie);
        }
        return connection.getResponseCode() == 200 ? new JSONObject(readAll(connection.getInputStream())) : null;
    }

    private static String readAll(InputStream stream) throws IOException {
        try (InputStream in = stream) {
            ByteArrayOutputStream out = new ByteArrayOutputStream();
            byte[] buffer = new byte[4096];
            int count;
            while ((count = in.read(buffer)) != -1) {
                out.write(buffer, 0, count);
            }
            return out.toString("UTF-8");
        }
    }

    private void show(String base, JSONArray items, int unread) throws Exception {
        long lastSeen = prefs.getLong(KEY_LAST_NOTIF, 0);
        long maxId = lastSeen;
        int fresh = 0;
        JSONObject newest = new JSONObject();
        for (int i = 0; i < items.length(); i++) {
            JSONObject item = items.getJSONObject(i);
            long id = item.optLong("id");
            maxId = Math.max(maxId, id);
            if (item.optBoolean("read")) {
                continue;
            }
            if (id > lastSeen) {
                fresh++;
            }
            if (id > newest.optLong("id")) {
                newest = item;
            }
        }
        prefs.edit().putLong(KEY_LAST_NOTIF, maxId).apply();

        boolean unchanged = fresh == 0 && unread == shownUnread;
        shownUnread = unread;
        if (unread == 0) {
            manager.cancel(NOTIF_ID);
        } else if (!unchanged) {
            String link = newest.optString("url");
            String target = link.startsWith("http") ? link : base + link;
            if (fresh == 0) {
                post(activity.getString(R.string.app_name), unread + " new alerts / تنبيهات جديدة", target, unread, false);
            } else {
                String more = fresh > 1 ? "  (+" + (fresh - 1) + ")" : "";
                post(newest.optString("title", "CMMS"), newest.optString("body") + more, target, unread, lastSeen != 0);
            }
        }
    }

    private void post(String title, String body, String url, int count, boolean alert) {
        Intent intent = new Intent(activity, MainActivity.class)
                .putExtra(MainActivity.EXTRA_OPEN_URL, url)
                .addFlags(Intent.FLAG_ACTIVITY_SINGLE_TOP | Intent.FLAG_ACTIVITY_CLEAR_TOP);
        PendingIntent open = PendingIntent.getActivity(activity, 0, intent,
                PendingIntent.FLAG_UPDATE_CURRENT | PendingIntent.FLAG_IMMUTABLE);

        Notification.Builder builder = Build.VERSION.SDK_INT >= Build.VERSION_CODES.O
                ? new Notification.Builder(activity, CHANNEL_ID)
                : new Notification.Builder(activity)
                        .setPriority(Notification.PRIORITY_HIGH)
                        .setDefaults(Notification.DEFAULT_ALL);
        manager.notify(NOTIF_ID, builder
                .setSmallIcon(R.drawable.ic_notify)
                .setNumber(count)
                .setContentTitle(title)
                .setContentText(body)
                .setStyle(new Notification.BigTextStyle().bigText(body))
                .setOnlyAlertOnce(!alert)
                .setOngoing(true)
                .setContentIntent(open)
                .build());
    }
}
