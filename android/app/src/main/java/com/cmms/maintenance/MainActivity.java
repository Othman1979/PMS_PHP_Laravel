package com.cmms.maintenance;

import android.app.Activity;
import android.content.ActivityNotFoundException;
import android.content.Intent;
import android.content.SharedPreferences;
import android.net.Uri;
import android.os.Bundle;
import android.os.SystemClock;
import android.view.MotionEvent;
import android.view.ViewConfiguration;
import android.webkit.CookieManager;
import android.webkit.ValueCallback;
import android.webkit.WebChromeClient;
import android.webkit.WebResourceError;
import android.webkit.WebResourceRequest;
import android.webkit.WebSettings;
import android.webkit.WebView;
import android.webkit.WebViewClient;
import android.widget.Toast;

public class MainActivity extends Activity {

    static final String PREFS = "cmms";
    static final String KEY_URL = "server_url";
    static final String EXTRA_OPEN_URL = "open_url";
    static final int REQ_FILE = 1;
    static final int REQ_STORAGE = 2;
    static final int REQ_NOTIFY = 3;
    private static final int TAPS_TO_CHANGE_SERVER = 5;
    private static final long TAP_GAP_MS = 1200;

    private WebView webView;
    private FileChooser fileChooser;
    private ServerDialogs serverDialogs;
    private NotificationPoller poller;
    private long lastTap;
    private int tapCount;
    private float downX;
    private float downY;

    @Override
    protected void onCreate(Bundle savedInstanceState) {
        super.onCreate(savedInstanceState);
        SharedPreferences prefs = getSharedPreferences(PREFS, MODE_PRIVATE);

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
        settings.setDatabaseEnabled(true);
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
        });
        webView.setDownloadListener((url, userAgent, contentDisposition, mimeType, contentLength) -> {
            if (!openExternally(Uri.parse(url))) {
                Toast.makeText(this, "No app can open this file", Toast.LENGTH_SHORT).show();
            }
        });
        int touchSlop = ViewConfiguration.get(this).getScaledTouchSlop();
        webView.setOnTouchListener((view, event) -> {
            countTaps(event, touchSlop);
            return false;
        });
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
        if (requestCode == REQ_STORAGE) {
            fileChooser.onStoragePermission(grantResults);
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
