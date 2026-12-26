package com.cmms.maintenance;

import android.Manifest;
import android.app.Activity;
import android.app.DownloadManager;
import android.content.ActivityNotFoundException;
import android.content.Intent;
import android.content.SharedPreferences;
import android.content.pm.PackageManager;
import android.net.Uri;
import android.os.Build;
import android.os.Bundle;
import android.os.Environment;
import android.os.SystemClock;
import android.view.MotionEvent;
import android.view.ViewConfiguration;
import android.webkit.CookieManager;
import android.webkit.PermissionRequest;
import android.webkit.URLUtil;
import android.webkit.ValueCallback;
import android.webkit.WebChromeClient;
import android.webkit.WebResourceError;
import android.webkit.WebResourceRequest;
import android.webkit.WebSettings;
import android.webkit.WebView;
import android.webkit.WebViewClient;
import android.widget.Toast;

import java.util.Arrays;

public class MainActivity extends Activity {

    static final String PREFS = "cmms";
    static final String KEY_URL = "server_url";
    static final String EXTRA_OPEN_URL = "open_url";
    static final int REQ_FILE = 1;
    static final int REQ_FILE_PERMISSIONS = 2;
    static final int REQ_NOTIFY = 3;
    private static final int REQ_SCAN = 4;
    private static final int TAPS_TO_CHANGE_SERVER = 5;
    private static final long TAP_GAP_MS = 1200;
    private static final int SAME_SPOT_SLOPS = 6;

    private SharedPreferences prefs;
    private WebView webView;
    private FileChooser fileChooser;
    private ServerDialogs serverDialogs;
    private NotificationPoller poller;
    private PermissionRequest scanRequest;
    private long lastTap;
    private int tapCount;
    private float downX;
    private float downY;

    @Override
    protected void onCreate(Bundle savedInstanceState) {
        super.onCreate(savedInstanceState);
        prefs = getSharedPreferences(PREFS, MODE_PRIVATE);

        webView = new WebView(this);
        setContentView(webView);
        fileChooser = new FileChooser(this);
        serverDialogs = new ServerDialogs(this, webView, prefs);
        poller = new NotificationPoller(this, prefs);
        setupWebView();

        String url = prefs.getString(KEY_URL, null);
        if (url == null) {
            serverDialogs.askUrl(true);
        } else if (!openLink(getIntent())) {
            webView.loadUrl(url);
        }
        poller.start();
    }

    @Override
    protected void onNewIntent(Intent intent) {
        super.onNewIntent(intent);
        setIntent(intent);
        openLink(intent);
    }

    private boolean openLink(Intent intent) {
        String url = intent.getStringExtra(EXTRA_OPEN_URL);
        if (url == null || url.isEmpty()) {
            return false;
        }
        webView.loadUrl(url);
        return true;
    }

    private void setupWebView() {
        WebSettings settings = webView.getSettings();
        settings.setJavaScriptEnabled(true);
        settings.setDomStorageEnabled(true);
        settings.setMediaPlaybackRequiresUserGesture(false);
        settings.setLoadWithOverviewMode(true);
        settings.setUseWideViewPort(true);

        CookieManager cookies = CookieManager.getInstance();
        cookies.setAcceptCookie(true);
        cookies.setAcceptThirdPartyCookies(webView, true);

        webView.setWebViewClient(new WebViewClient() {
            @Override
            public boolean shouldOverrideUrlLoading(WebView view, WebResourceRequest request) {
                Uri uri = request.getUrl();
                if ("http".equals(uri.getScheme()) || "https".equals(uri.getScheme())) {
                    return false;
                }
                openExternally(uri);
                return true;
            }

            @Override
            public void onReceivedError(WebView view, WebResourceRequest request, WebResourceError error) {
                if (request.isForMainFrame()) {
                    serverDialogs.showUnreachable();
                }
            }
        });
        webView.setWebChromeClient(new WebChromeClient() {
            @Override
            public boolean onShowFileChooser(WebView view, ValueCallback<Uri[]> callback, FileChooserParams params) {
                fileChooser.show(callback, params);
                return true;
            }

            @Override
            public void onPermissionRequest(PermissionRequest request) {
                allowScanner(request);
            }
        });
        webView.setDownloadListener((url, userAgent, contentDisposition, mimeType, contentLength) ->
                download(url, userAgent, contentDisposition, mimeType));
        int touchSlop = ViewConfiguration.get(this).getScaledTouchSlop();
        webView.setOnTouchListener((view, event) -> {
            countTaps(event, touchSlop);
            return false;
        });
    }

    // The server gives files under /uploads/ a link that opens without signing in. Any other download needs the session cookie, which another app does not have.
    private void download(String url, String userAgent, String contentDisposition, String mimeType) {
        Uri uri = Uri.parse(url);
        if (!URLUtil.isNetworkUrl(url) || String.valueOf(uri.getPath()).startsWith("/uploads/")) {
            if (!openExternally(uri)) {
                Toast.makeText(this, "No app can open this file", Toast.LENGTH_SHORT).show();
            }
            return;
        }
        // guessFileName() reads the name only from "attachment"; the PDF export is sent as "inline".
        String disposition = contentDisposition == null ? null : contentDisposition.replaceFirst("(?i)^inline", "attachment");
        String name = URLUtil.guessFileName(url, disposition, mimeType);
        DownloadManager.Request request = new DownloadManager.Request(uri)
                .setTitle(name)
                .setMimeType(mimeType)
                .addRequestHeader("Cookie", CookieManager.getInstance().getCookie(url))
                .addRequestHeader("User-Agent", userAgent)
                .setNotificationVisibility(DownloadManager.Request.VISIBILITY_VISIBLE_NOTIFY_COMPLETED);
        try {
            if (Build.VERSION.SDK_INT >= Build.VERSION_CODES.Q) {
                request.setDestinationInExternalPublicDir(Environment.DIRECTORY_DOWNLOADS, name);
            } else {
                request.setDestinationInExternalFilesDir(this, Environment.DIRECTORY_DOWNLOADS, name);
            }
            getSystemService(DownloadManager.class).enqueue(request);
            Toast.makeText(this, "Downloading / جارٍ التنزيل", Toast.LENGTH_SHORT).show();
        } catch (RuntimeException e) {
            Toast.makeText(this, "Download failed / تعذر التنزيل", Toast.LENGTH_SHORT).show();
        }
    }

    // The QR scanner of our own pages may use the camera; every other request is refused.
    private void allowScanner(PermissionRequest request) {
        String server = Uri.parse(prefs.getString(KEY_URL, "")).getHost();
        boolean ours = server != null && server.equalsIgnoreCase(request.getOrigin().getHost());
        if (!ours || !Arrays.asList(request.getResources()).contains(PermissionRequest.RESOURCE_VIDEO_CAPTURE)) {
            request.deny();
        } else if (checkSelfPermission(Manifest.permission.CAMERA) == PackageManager.PERMISSION_GRANTED) {
            request.grant(new String[]{PermissionRequest.RESOURCE_VIDEO_CAPTURE});
        } else {
            scanRequest = request;
            requestPermissions(new String[]{Manifest.permission.CAMERA}, REQ_SCAN);
        }
    }

    private boolean openExternally(Uri uri) {
        try {
            startActivity(new Intent(Intent.ACTION_VIEW, uri));
            return true;
        } catch (ActivityNotFoundException e) {
            return false;
        }
    }

    private void countTaps(MotionEvent event, int touchSlop) {
        if (event.getAction() == MotionEvent.ACTION_DOWN) {
            if (Math.hypot(event.getX() - downX, event.getY() - downY) > SAME_SPOT_SLOPS * touchSlop) {
                tapCount = 0;
            }
            downX = event.getX();
            downY = event.getY();
        }
        if (event.getAction() != MotionEvent.ACTION_UP) {
            return;
        }
        long now = SystemClock.uptimeMillis();
        boolean swiped = Math.hypot(event.getX() - downX, event.getY() - downY) > touchSlop;
        if (swiped || now - lastTap > TAP_GAP_MS) {
            tapCount = 0;
        }
        lastTap = now;
        if (!swiped && ++tapCount >= TAPS_TO_CHANGE_SERVER) {
            tapCount = 0;
            serverDialogs.askUrl(false);
        }
    }

    @Override
    public void onRequestPermissionsResult(int requestCode, String[] permissions, int[] grantResults) {
        if (requestCode == REQ_FILE_PERMISSIONS) {
            fileChooser.onPermissionResult();
        } else if (requestCode == REQ_SCAN && scanRequest != null) {
            if (grantResults.length > 0 && grantResults[0] == PackageManager.PERMISSION_GRANTED) {
                scanRequest.grant(new String[]{PermissionRequest.RESOURCE_VIDEO_CAPTURE});
            } else {
                scanRequest.deny();
            }
            scanRequest = null;
        }
    }

    @Override
    protected void onActivityResult(int requestCode, int resultCode, Intent data) {
        if (requestCode == REQ_FILE) {
            fileChooser.onResult(resultCode, data);
        }
    }

    @Override
    public void onBackPressed() {
        if (webView.canGoBack()) {
            webView.goBack();
        } else {
            super.onBackPressed();
        }
    }

    @Override
    protected void onDestroy() {
        poller.stop();
        webView.destroy();
        super.onDestroy();
    }
}
