package com.cmms.maintenance;

import android.Manifest;
import android.app.Activity;
import android.content.ContentValues;
import android.content.Intent;
import android.content.pm.PackageManager;
import android.net.Uri;
import android.os.Build;
import android.provider.MediaStore;
import android.webkit.ValueCallback;
import android.webkit.WebChromeClient.FileChooserParams;

import java.util.Arrays;

final class FileChooser {

    private final Activity activity;
    private ValueCallback<Uri[]> callback;
    private FileChooserParams waitingForPermission;
    private Uri cameraUri;

    FileChooser(Activity activity) {
        this.activity = activity;
    }

    void show(ValueCallback<Uri[]> newCallback, FileChooserParams params) {
        answer(null);
        callback = newCallback;
        if (needsStoragePermission()) {
            waitingForPermission = params;
            activity.requestPermissions(new String[]{Manifest.permission.WRITE_EXTERNAL_STORAGE}, MainActivity.REQ_STORAGE);
        } else {
            launch(params);
        }
    }

    void onStoragePermission(int[] grantResults) {
        boolean granted = grantResults.length > 0 && grantResults[0] == PackageManager.PERMISSION_GRANTED;
        if (granted && waitingForPermission != null) {
            launch(waitingForPermission);
        } else {
            answer(null);
        }
        waitingForPermission = null;
    }

    void onResult(int resultCode, Intent data) {
        if (callback == null) {
            return;
        }
        Uri[] picked = null;
        if (resultCode == Activity.RESULT_OK) {
            boolean fromCamera = data == null || (data.getData() == null && data.getClipData() == null);
            if (!fromCamera) {
                picked = FileChooserParams.parseResult(resultCode, data);
            } else if (cameraUri != null) {
                picked = new Uri[]{cameraUri};
            }
        }
        if (cameraUri != null && (picked == null || !Arrays.asList(picked).contains(cameraUri))) {
            deletePhoto(cameraUri);
        }
        cameraUri = null;
        answer(picked);
    }

    private void answer(Uri[] picked) {
        if (callback != null) {
            callback.onReceiveValue(picked);
            callback = null;
        }
    }

    private boolean needsStoragePermission() {
        return Build.VERSION.SDK_INT < Build.VERSION_CODES.Q
                && activity.checkSelfPermission(Manifest.permission.WRITE_EXTERNAL_STORAGE) != PackageManager.PERMISSION_GRANTED;
    }

    private void launch(FileChooserParams params) {
        String type = firstType(params.getAcceptTypes());
        Intent files = new Intent(Intent.ACTION_GET_CONTENT)
                .addCategory(Intent.CATEGORY_OPENABLE)
                .setType(type)
                .putExtra(Intent.EXTRA_ALLOW_MULTIPLE, params.getMode() == FileChooserParams.MODE_OPEN_MULTIPLE);
        Intent chooser = Intent.createChooser(files, "اختر ملف / Choose file");
        if (params.isCaptureEnabled() || type.startsWith("image")) {
            addCamera(chooser);
        }
        activity.startActivityForResult(chooser, MainActivity.REQ_FILE);
    }

    private static String firstType(String[] types) {
        if (types != null) {
            for (String type : types) {
                if (type != null && !type.isEmpty()) {
                    return type;
                }
            }
        }
        return "*/*";
    }

    private void addCamera(Intent chooser) {
        Intent camera = new Intent(MediaStore.ACTION_IMAGE_CAPTURE);
        if (camera.resolveActivity(activity.getPackageManager()) == null) {
            return;
        }
        cameraUri = createPhoto();
        if (cameraUri != null) {
            camera.putExtra(MediaStore.EXTRA_OUTPUT, cameraUri);
            chooser.putExtra(Intent.EXTRA_INITIAL_INTENTS, new Intent[]{camera});
        }
    }

    private Uri createPhoto() {
        ContentValues values = new ContentValues();
        values.put(MediaStore.Images.Media.DISPLAY_NAME, "cmms_" + System.currentTimeMillis() + ".jpg");
        values.put(MediaStore.Images.Media.MIME_TYPE, "image/jpeg");
        try {
            return activity.getContentResolver().insert(MediaStore.Images.Media.EXTERNAL_CONTENT_URI, values);
        } catch (RuntimeException e) {
            return null;
        }
    }

    private void deletePhoto(Uri photo) {
        try {
            activity.getContentResolver().delete(photo, null, null);
        } catch (RuntimeException ignored) {
        }
    }
}
