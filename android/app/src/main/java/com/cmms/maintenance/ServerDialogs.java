package com.cmms.maintenance;

import android.app.Activity;
import android.app.AlertDialog;
import android.content.SharedPreferences;
import android.text.InputType;
import android.webkit.WebView;
import android.widget.EditText;

final class ServerDialogs {

    private static final String DEFAULT_URL = "https://darkgreen-cattle-882066.hostingersite.com";

    private final Activity activity;
    private final WebView webView;
    private final SharedPreferences prefs;

    ServerDialogs(Activity activity, WebView webView, SharedPreferences prefs) {
        this.activity = activity;
        this.webView = webView;
        this.prefs = prefs;
    }

    void askUrl(boolean firstRun) {
        EditText input = new EditText(activity);
        input.setInputType(InputType.TYPE_CLASS_TEXT | InputType.TYPE_TEXT_VARIATION_URI);
        input.setText(prefs.getString(MainActivity.KEY_URL, DEFAULT_URL));
        input.setSelection(input.getText().length());
        int pad = (int) (20 * activity.getResources().getDisplayMetrics().density);
        input.setPadding(pad, pad / 2, pad, 0);

        AlertDialog.Builder builder = new AlertDialog.Builder(activity)
                .setTitle("CMMS Server / خادم النظام")
                .setMessage("Server address / عنوان الخادم")
                .setView(input)
                .setCancelable(false)
                .setPositiveButton("Connect / اتصال", null);
        if (!firstRun) {
            builder.setNegativeButton("Cancel", null);
        }
        AlertDialog dialog = builder.show();
        // Set after show(): a builder listener would close the dialog even when the address is empty.
        dialog.getButton(AlertDialog.BUTTON_POSITIVE).setOnClickListener(button -> {
            String url = input.getText().toString().trim();
            if (url.isEmpty()) {
                input.setError("Required");
                return;
            }
            if (!url.startsWith("http://") && !url.startsWith("https://")) {
                url = "http://" + url;
            }
            prefs.edit().putString(MainActivity.KEY_URL, url).apply();
            dialog.dismiss();
            webView.loadUrl(url);
        });
    }

    void showUnreachable() {
        new AlertDialog.Builder(activity)
                .setTitle("Cannot reach server / تعذر الاتصال بالخادم")
                .setMessage(prefs.getString(MainActivity.KEY_URL, DEFAULT_URL)
                        + "\n\nCheck Wi-Fi and that the server is running.\nتأكد من الواي فاي وأن الخادم يعمل.")
                .setPositiveButton("Retry / إعادة المحاولة", (dialog, which) -> webView.reload())
                .setNeutralButton("Change server / تغيير الخادم", (dialog, which) -> askUrl(false))
                .setCancelable(false)
                .show();
    }
}
