package com.cmms.maintenance;

import android.Manifest;
import android.app.Activity;
import android.content.ClipData;
import android.content.ContentValues;
import android.content.Intent;
import android.content.pm.PackageManager;
import android.net.Uri;
import android.os.Build;
import android.provider.MediaStore;
import android.webkit.MimeTypeMap;
import android.webkit.ValueCallback;
import android.webkit.WebChromeClient.FileChooserParams;

import java.util.Arrays;
import java.util.Locale;
import java.util.Objects;
import java.util.stream.IntStream;
import java.util.stream.Stream;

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
        String[] missing = missingCameraPermissions();
        if (offersCamera(params) && missing.length > 0) {
            waitingForPermission = params;
            activity.requestPermissions(missing, MainActivity.REQ_FILE_PERMISSIONS);
        } else {
            launch(params);
        }
    }

    // Refusing only hides the camera: files can still be picked.
    void onPermissionResult() {
        if (waitingForPermission != null) {
            launch(waitingForPermission);
            waitingForPermission = null;
        }
    }

    void onResult(int resultCode, Intent data) {
        if (callback == null) {
            return;
        }
        Uri[] picked = null;
        if (resultCode == Activity.RESULT_OK) {
            boolean fromCamera = data == null || (data.getData() == null && data.getClipData() == null);
            if (!fromCamera) {
                picked = pickedFiles(resultCode, data);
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

    // parseResult() ignores the ClipData that carries several files.
    private static Uri[] pickedFiles(int resultCode, Intent data) {
        ClipData several = data.getClipData();
        if (several == null) {
            return FileChooserParams.parseResult(resultCode, data);
        }
        return IntStream.range(0, several.getItemCount())
                .mapToObj(i -> several.getItemAt(i).getUri())
                .filter(Objects::nonNull)
                .toArray(Uri[]::new);
    }

    private void answer(Uri[] picked) {
        if (callback != null) {
            callback.onReceiveValue(picked);
            callback = null;
        }
    }

    private String[] missingCameraPermissions() {
        Stream<String> needed = Build.VERSION.SDK_INT < Build.VERSION_CODES.Q
                ? Stream.of(Manifest.permission.CAMERA, Manifest.permission.WRITE_EXTERNAL_STORAGE)
                : Stream.of(Manifest.permission.CAMERA);
        return needed
                .filter(permission -> activity.checkSelfPermission(permission) != PackageManager.PERMISSION_GRANTED)
                .toArray(String[]::new);
    }

    private static boolean offersCamera(FileChooserParams params) {
        return params.isCaptureEnabled() || Arrays.stream(mimeTypes(params)).anyMatch(type -> type.startsWith("image"));
    }

    // A page may list extensions such as ".xlsx"; Android understands only MIME types.
    private static String[] mimeTypes(FileChooserParams params) {
        MimeTypeMap known = MimeTypeMap.getSingleton();
        return Arrays.stream(params.getAcceptTypes())
                .map(String::trim)
                .map(entry -> entry.startsWith(".") ? known.getMimeTypeFromExtension(entry.substring(1).toLowerCase(Locale.ROOT)) : entry)
                .filter(type -> type != null && !type.isEmpty())
                .distinct()
                .toArray(String[]::new);
    }

    private void launch(FileChooserParams params) {
        String[] types = mimeTypes(params);
        Intent files = new Intent(Intent.ACTION_GET_CONTENT)
                .addCategory(Intent.CATEGORY_OPENABLE)
                .setType(types.length == 1 ? types[0] : "*/*")
                .putExtra(Intent.EXTRA_ALLOW_MULTIPLE, params.getMode() == FileChooserParams.MODE_OPEN_MULTIPLE);
        if (types.length > 1) {
            files.putExtra(Intent.EXTRA_MIME_TYPES, types);
        }
        Intent chooser = Intent.createChooser(files, "اختر ملف / Choose file");
        if (offersCamera(params) && missingCameraPermissions().length == 0) {
            addCamera(chooser);
        }
        activity.startActivityForResult(chooser, MainActivity.REQ_FILE);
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
