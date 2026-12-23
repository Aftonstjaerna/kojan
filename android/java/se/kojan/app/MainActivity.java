package se.kojan.app;
import android.Manifest; import android.app.*; import android.content.*; import android.content.pm.PackageManager; import android.database.Cursor; import android.graphics.*; import android.graphics.drawable.*; import android.net.Uri; import android.os.*; import android.provider.*; import android.text.InputType; import android.util.Base64; import android.view.*; import android.view.inputmethod.EditorInfo; import android.webkit.*; import android.widget.*;
import java.io.*; import java.net.URLDecoder; import java.util.*; import org.json.*;
public class MainActivity extends Activity {
    private FrameLayout root; private WebView web; private View full; private WebChromeClient.CustomViewCallback fullCb; private ValueCallback<Uri[]> pick; private Uri photo; private PermissionRequest mic; private GeolocationPermissions.Callback geo; private String geoOrigin, sharedText = "", goTo; private final List<Uri> shared = new ArrayList<Uri>(); private boolean ready = false, failed = false;
    private static final int PICK = 1, MIC = 2, GEO = 3, NOTIF = 4;

    @Override protected void onCreate(Bundle b) {
        super.onCreate(b); K.channels(this); root = new FrameLayout(this); root.setBackgroundColor(0xFF0E1D1A); setContentView(root); bars(0xFF0E1D1A, true); handle(getIntent(), b != null); if (K.server(this) == null) askServer(null); else load();
    }
    @Override protected void onNewIntent(Intent i) { super.onNewIntent(i); setIntent(i); handle(i, false); if (web != null && ready) flush(); }
    @Override protected void onResume() { super.onResume(); SyncService.visible = true; if (web != null) web.onResume(); K.forget(); try { K.nm(this).cancelAll(); } catch (Throwable e) { K.log(e); } K.startSync(this, false); }
    @Override protected void onPause() { if (web != null) web.onPause(); CookieManager.getInstance().flush(); SyncService.hiddenAt = System.currentTimeMillis(); SyncService.visible = false; SyncService.poke(); super.onPause(); }
    @Override protected void onDestroy() { if (web != null) { root.removeView(web); web.destroy(); web = null; } super.onDestroy(); }
    @Override public void onBackPressed() { if (full != null) { fullCb.onCustomViewHidden(); return; } if (web == null || !ready) { super.onBackPressed(); return; }
        web.evaluateJavascript("window.kojanBack?kojanBack():false", new ValueCallback<String>() { @Override public void onReceiveValue(String v) { if (!"true".equals(v)) moveTaskToBack(true); } }); }

    @Override public void onConfigurationChanged(android.content.res.Configuration c) { super.onConfigurationChanged(c); if (web != null && ready) web.evaluateJavascript("window.kojanDark&&kojanDark()", null); }

    // ---------- länkar, inbjudningar och delning ----------
    private void handle(Intent i, boolean again) {
        if (i == null || again) return; String a = String.valueOf(i.getAction()); Uri u = i.getData();
        if (Intent.ACTION_VIEW.equals(a) && u != null && "kojan".equals(u.getScheme())) {
            if ("ga".equals(u.getHost())) { String p = u.getLastPathSegment(); if (p != null && p.startsWith("#/")) goTo = p; }
            else if ("join".equals(u.getHost())) { final String s = u.getQueryParameter("u"), t = u.getQueryParameter("t"); if (s != null && s.startsWith("https://") && t != null && t.matches("[0-9a-f]{32}")) join(s.endsWith("/") ? s : s + "/", t); }
        } else if (Intent.ACTION_SEND.equals(a) || Intent.ACTION_SEND_MULTIPLE.equals(a)) {
            shared.clear(); sharedText = i.getStringExtra(Intent.EXTRA_TEXT); if (sharedText == null) sharedText = "";
            if (Intent.ACTION_SEND.equals(a)) { Uri f = i.getParcelableExtra(Intent.EXTRA_STREAM); if (f != null) shared.add(f); } else { ArrayList<Uri> l = i.getParcelableArrayListExtra(Intent.EXTRA_STREAM); if (l != null) shared.addAll(l); }
            for (Iterator<Uri> it = shared.iterator(); it.hasNext(); ) if (!"content".equals(it.next().getScheme())) it.remove(); // aldrig appens egna filer
        }
    }
    private void join(final String s, final String t) {
        final Runnable r = new Runnable() { @Override public void run() { K.sp(MainActivity.this).edit().putString("server", s).putLong("seq", 0).putBoolean("inne", false).commit(); goTo = "#/join/" + t; load(); } };
        if (s.equals(K.server(this))) { goTo = "#/join/" + t; return; }
        new AlertDialog.Builder(this).setTitle("Anslut till Kojan?").setMessage(Uri.parse(s).getHost() + "\n\nFortsätt bara om någon i familjen har bjudit in dig.").setNegativeButton("Avbryt", null).setPositiveButton("Anslut", new DialogInterface.OnClickListener() { @Override public void onClick(DialogInterface d, int w) { r.run(); } }).show();
    }
    private void flush() {
        if (goTo != null) { web.evaluateJavascript("location.hash=" + JSONObject.quote(goTo), null); goTo = null; }
        if (shared.isEmpty() && sharedText.isEmpty()) return; JSONArray l = new JSONArray();
        for (int n = 0; n < shared.size(); n++) try { Uri u = shared.get(n); String name = "fil", mime = getContentResolver().getType(u); Cursor c = getContentResolver().query(u, new String[]{OpenableColumns.DISPLAY_NAME}, null, null, null); if (c != null) { if (c.moveToFirst() && c.getString(0) != null) name = c.getString(0); c.close(); } l.put(new JSONObject().put("n", n).put("name", name).put("mime", mime == null ? "application/octet-stream" : mime)); } catch (Throwable e) { K.log(e); }
        web.evaluateJavascript("window.kojanShared&&kojanShared(" + l + "," + JSONObject.quote(sharedText) + ")", null); sharedText = "";
    }

    // ---------- första start ----------
    private int dp(int x) { return Math.round(x * getResources().getDisplayMetrics().density); }
    private TextView label(String s, int size, int color, boolean bold) { TextView t = new TextView(this); t.setText(s); t.setTextSize(size); t.setTextColor(color); if (bold) t.setTypeface(Typeface.create("sans-serif-medium", Typeface.BOLD)); t.setPadding(0, dp(6), 0, dp(6)); return t; }
    private Button button(String s, int bg, int fg) { Button b = new Button(this); b.setText(s); b.setAllCaps(false); b.setTextSize(17); b.setTextColor(fg); b.setStateListAnimator(null); GradientDrawable g = new GradientDrawable(); g.setColor(bg); g.setCornerRadius(dp(18)); b.setBackground(g); LinearLayout.LayoutParams p = new LinearLayout.LayoutParams(-1, dp(54)); p.topMargin = dp(14); b.setLayoutParams(p); return b; }
    private LinearLayout page() { if (web != null) { root.removeView(web); web.destroy(); web = null; } ready = false; root.removeAllViews(); bars(0xFF0E1D1A, true); ScrollView s = new ScrollView(this); s.setFillViewport(true); LinearLayout l = new LinearLayout(this); l.setOrientation(LinearLayout.VERTICAL); l.setGravity(Gravity.CENTER_VERTICAL); l.setPadding(dp(28), dp(28), dp(28), dp(28)); ImageView i = new ImageView(this); i.setImageResource(R.drawable.logo); l.addView(i, new LinearLayout.LayoutParams(dp(92), dp(92))); s.addView(l); root.addView(s); return l; }
    private void askServer(String err) {
        LinearLayout l = page(); l.addView(label("Välkommen till Kojan", 28, 0xFFE6F1EC, true)); l.addView(label("Har du fått en inbjudan? Öppna länken eller rikta kameran mot koden, så ansluter appen själv. Annars skriver du adressen till er koja.", 16, 0xFFB4C9C1, false));
        final EditText e = new EditText(this); e.setHint("exempel.se/kojan"); e.setText(K.sp(this).getString("server", "")); e.setInputType(InputType.TYPE_CLASS_TEXT | InputType.TYPE_TEXT_VARIATION_URI); e.setImeOptions(EditorInfo.IME_ACTION_GO); e.setSingleLine(true); e.setTextColor(0xFFFFFFFF); e.setHintTextColor(0xFF8BA39A); e.setPadding(dp(16), dp(14), dp(16), dp(14)); GradientDrawable g = new GradientDrawable(); g.setColor(0xFF182C27); g.setStroke(dp(2), 0xFF5F8174); g.setCornerRadius(dp(16)); e.setBackground(g); LinearLayout.LayoutParams p = new LinearLayout.LayoutParams(-1, -2); p.topMargin = dp(16); l.addView(e, p);
        final TextView m = label(err == null ? "" : err, 15, 0xFFFF9C9C, false); l.addView(m); final Button b = button("Anslut", 0xFFFFC457, 0xFF14241F); l.addView(b);
        final View.OnClickListener f = new View.OnClickListener() { @Override public void onClick(View v) { String s = e.getText().toString().trim().replaceFirst("^http://", "https://"); if (s.isEmpty()) return; if (!s.startsWith("https://")) s = "https://" + s; s = s.replaceFirst("[#?].*$", "").replaceFirst("index\\.html$", ""); if (!s.endsWith("/")) s += "/"; final String base = s; b.setEnabled(false); m.setTextColor(0xFFB4C9C1); m.setText("Letar efter kojan …");
            new Thread() { @Override public void run() { String ok = null, why = "Det finns ingen koja på den adressen."; for (String t : new String[]{base, base + "kojan/"}) try { if (K.call(t, "a=state", null, 15000).has("setup")) { ok = t; break; } } catch (java.net.UnknownHostException x) { why = "Adressen hittades inte. Kontrollera stavningen och att telefonen har internet."; } catch (javax.net.ssl.SSLException x) { why = "Sidan saknar giltigt certifikat (https)."; } catch (Throwable x) { K.log(x); }
                final String r = ok, w = why; runOnUiThread(new Runnable() { @Override public void run() { if (isFinishing()) return; b.setEnabled(true); if (r == null) { m.setTextColor(0xFFFF9C9C); m.setText(w); } else { if (!r.equals(K.server(MainActivity.this))) K.sp(MainActivity.this).edit().putString("server", r).putLong("seq", 0).commit(); load(); } } }); } }.start(); } };
        b.setOnClickListener(f); e.setOnEditorActionListener(new TextView.OnEditorActionListener() { @Override public boolean onEditorAction(TextView v, int a, KeyEvent k) { f.onClick(v); return true; } });
    }
    private void offline() { LinearLayout l = page(); l.addView(label("Kojan svarar inte", 28, 0xFFE6F1EC, true)); l.addView(label("Kontrollera att telefonen har internet och försök igen.", 16, 0xFFB4C9C1, false)); Button b = button("Försök igen", 0xFFFFC457, 0xFF14241F), c = button("Byt adress", 0xFF27403A, 0xFFE6F1EC); l.addView(b); l.addView(c); b.setOnClickListener(new View.OnClickListener() { @Override public void onClick(View v) { load(); } }); c.setOnClickListener(new View.OnClickListener() { @Override public void onClick(View v) { askServer(null); } }); }

    // ---------- webbvyn ----------
    private void load() {
        final String base = K.server(this); final Uri bu = Uri.parse(base); root.removeAllViews(); if (web != null) web.destroy(); failed = false; ready = false; web = new WebView(this); web.setBackgroundColor(0xFF0E1D1A); root.addView(web, new FrameLayout.LayoutParams(-1, -1));
        WebSettings s = web.getSettings(); s.setJavaScriptEnabled(true); s.setDomStorageEnabled(true); s.setDatabaseEnabled(true); s.setMediaPlaybackRequiresUserGesture(false); s.setAllowFileAccess(false); s.setAllowContentAccess(false); s.setSupportMultipleWindows(false); s.setTextZoom(100); s.setGeolocationEnabled(true); CookieManager.getInstance().setAcceptCookie(true);
        web.addJavascriptInterface(new Bridge(), "KojanApp");
        web.setWebViewClient(new WebViewClient() {
            @Override public boolean shouldOverrideUrlLoading(WebView v, String url) {
                Uri u = Uri.parse(url); boolean own = "https".equals(u.getScheme()) && String.valueOf(bu.getAuthority()).equals(u.getAuthority()) && String.valueOf(u.getPath()).startsWith(bu.getPath());
                if (!own || u.getPath().contains("/app/")) { external(u); return true; } if (u.getPath().endsWith("/file.php") && !url.contains("dl=1")) { v.loadUrl(url + "&dl=1"); return true; } return false; }
            @SuppressWarnings("deprecation") @Override public void onReceivedError(WebView v, WebResourceRequest r, WebResourceError e) { if (r.isForMainFrame() && !ready) { failed = true; v.post(new Runnable() { @Override public void run() { if (failed) offline(); } }); } }
            public boolean onRenderProcessGone(WebView v, RenderProcessGoneDetail d) { if (v == web) { root.removeView(web); web.destroy(); web = null; load(); } return true; }
        });
        web.setWebChromeClient(new WebChromeClient() {
            @Override public boolean onShowFileChooser(WebView v, ValueCallback<Uri[]> cb, FileChooserParams p) {
                if (pick != null) pick.onReceiveValue(null); pick = cb; photo = null; Intent i;
                if (p.isCaptureEnabled()) { ContentValues cv = new ContentValues(); cv.put(MediaStore.Images.Media.DISPLAY_NAME, "Kojan " + System.currentTimeMillis() + ".jpg"); cv.put(MediaStore.Images.Media.MIME_TYPE, "image/jpeg"); try { photo = getContentResolver().insert(MediaStore.Images.Media.EXTERNAL_CONTENT_URI, cv); } catch (Throwable e) { K.log(e); } i = new Intent(MediaStore.ACTION_IMAGE_CAPTURE).putExtra(MediaStore.EXTRA_OUTPUT, photo).addFlags(Intent.FLAG_GRANT_WRITE_URI_PERMISSION); }
                else { List<String> t = new ArrayList<String>(); for (String x : p.getAcceptTypes()) for (String y : x.split(",")) if (y.contains("/")) t.add(y.trim()); i = new Intent(Intent.ACTION_GET_CONTENT).addCategory(Intent.CATEGORY_OPENABLE).setType(t.size() == 1 ? t.get(0) : "*/*").putExtra(Intent.EXTRA_ALLOW_MULTIPLE, p.getMode() == FileChooserParams.MODE_OPEN_MULTIPLE); if (t.size() > 1) i.putExtra(Intent.EXTRA_MIME_TYPES, t.toArray(new String[0])); }
                try { startActivityForResult(i, PICK); } catch (Throwable e) { K.log(e); pick = null; cb.onReceiveValue(null); toast("Hittade ingen app för det här"); } return true; }
            @Override public void onPermissionRequest(final PermissionRequest r) { runOnUiThread(new Runnable() { @Override public void run() { boolean a = false; for (String x : r.getResources()) a |= PermissionRequest.RESOURCE_AUDIO_CAPTURE.equals(x); if (!a || !String.valueOf(bu.getHost()).equals(r.getOrigin().getHost())) { r.deny(); return; } if (has(Manifest.permission.RECORD_AUDIO)) r.grant(new String[]{PermissionRequest.RESOURCE_AUDIO_CAPTURE}); else { mic = r; requestPermissions(new String[]{Manifest.permission.RECORD_AUDIO}, MIC); } } }); }
            @Override public void onGeolocationPermissionsShowPrompt(String o, GeolocationPermissions.Callback c) { if (!String.valueOf(bu.getHost()).equals(Uri.parse(o).getHost())) { c.invoke(o, false, false); return; } if (has(Manifest.permission.ACCESS_FINE_LOCATION) || has(Manifest.permission.ACCESS_COARSE_LOCATION)) c.invoke(o, true, false); else { geo = c; geoOrigin = o; requestPermissions(new String[]{Manifest.permission.ACCESS_FINE_LOCATION, Manifest.permission.ACCESS_COARSE_LOCATION}, GEO); } }
            @Override public void onShowCustomView(View v, CustomViewCallback c) { if (full != null) { c.onCustomViewHidden(); return; } full = v; fullCb = c; root.addView(v, new FrameLayout.LayoutParams(-1, -1)); v.setBackgroundColor(Color.BLACK); getWindow().addFlags(WindowManager.LayoutParams.FLAG_FULLSCREEN); }
            @Override public void onHideCustomView() { if (full != null) { root.removeView(full); full = null; fullCb = null; getWindow().clearFlags(WindowManager.LayoutParams.FLAG_FULLSCREEN); } }
        });
        web.setDownloadListener(new DownloadListener() { @Override public void onDownloadStart(String url, String ua, String cd, String mime, long len) {
            if (!url.startsWith(base)) return; String n = "Kojan-fil"; int k = cd == null ? -1 : cd.indexOf("UTF-8''"); try { if (k >= 0) n = URLDecoder.decode(cd.substring(k + 7).split(";")[0].replace("+", "%2B"), "UTF-8"); else n = url.contains("a=backup") ? "kojan-sakerhetskopia.sqlite" : URLUtil.guessFileName(url, cd, mime); } catch (Throwable e) { K.log(e); } n = n.replaceAll("[\\\\/:*?\"<>|\\x00-\\x1f]", "_");
            try { DownloadManager.Request r = new DownloadManager.Request(Uri.parse(url)); String ck = CookieManager.getInstance().getCookie(base); if (ck != null) r.addRequestHeader("Cookie", ck); r.setTitle(n); if (mime != null) r.setMimeType(mime); r.setNotificationVisibility(DownloadManager.Request.VISIBILITY_VISIBLE_NOTIFY_COMPLETED); r.setDestinationInExternalPublicDir(Environment.DIRECTORY_DOWNLOADS, n); ((DownloadManager) getSystemService(DOWNLOAD_SERVICE)).enqueue(r); toast("Hämtar " + n + ". Tryck på notisen för att öppna."); } catch (Throwable e) { K.log(e); toast("Filen kunde inte hämtas"); } } });
        String h = goTo == null ? "" : goTo; goTo = null; web.loadUrl(base + h);
    }
    private void external(Uri u) { String s = String.valueOf(u.getScheme()); if (!(s.equals("http") || s.equals("https") || s.equals("mailto") || s.equals("tel") || s.equals("geo"))) return; try { startActivity(new Intent(Intent.ACTION_VIEW, u).addCategory(Intent.CATEGORY_BROWSABLE).addFlags(Intent.FLAG_ACTIVITY_NEW_TASK)); } catch (Throwable e) { toast("Hittade ingen app som kan öppna länken"); } }
    private void toast(String s) { Toast.makeText(this, s, Toast.LENGTH_LONG).show(); }
    private boolean has(String p) { return checkSelfPermission(p) == PackageManager.PERMISSION_GRANTED; }
    @Override public void onRequestPermissionsResult(int c, String[] p, int[] r) { boolean ok = false; for (int x : r) ok |= x == PackageManager.PERMISSION_GRANTED; if (c == MIC && mic != null) { if (ok) mic.grant(new String[]{PermissionRequest.RESOURCE_AUDIO_CAPTURE}); else mic.deny(); mic = null; } if (c == GEO && geo != null) { geo.invoke(geoOrigin, ok, false); geo = null; } }
    @Override protected void onActivityResult(int c, int r, Intent d) {
        if (c != PICK || pick == null) return; Uri[] u = null;
        if (r == RESULT_OK) { if (photo != null) u = new Uri[]{photo}; else if (d != null && d.getClipData() != null) { ClipData cd = d.getClipData(); u = new Uri[cd.getItemCount()]; for (int i = 0; i < u.length; i++) u[i] = cd.getItemAt(i).getUri(); } else if (d != null && d.getData() != null) u = new Uri[]{d.getData()}; }
        else if (photo != null) try { getContentResolver().delete(photo, null, null); } catch (Throwable e) { K.log(e); }
        pick.onReceiveValue(u); pick = null; photo = null; }
    private void bars(int color, boolean dark) { Window w = getWindow(); w.setStatusBarColor(color); w.setNavigationBarColor(color); w.getDecorView().setSystemUiVisibility(dark ? 0 : View.SYSTEM_UI_FLAG_LIGHT_STATUS_BAR | 0x10); root.setBackgroundColor(color); }

    /** Det som webbdelen får be telefonen om. */
    private class Bridge {
        private void ui(Runnable r) { runOnUiThread(r); }
        @JavascriptInterface public void ready() { ui(new Runnable() { @Override public void run() { if (web == null) return; ready = true; failed = false; flush(); } }); }
        @JavascriptInterface public void seq(double n) { K.sp(MainActivity.this).edit().putLong("seq", (long) n).apply(); }
        @JavascriptInterface public void login() { K.sp(MainActivity.this).edit().putBoolean("inne", true).commit(); CookieManager.getInstance().flush(); ui(new Runnable() { @Override public void run() { K.startSync(MainActivity.this, false); if (!K.sp(MainActivity.this).getBoolean("fragat", false)) { K.sp(MainActivity.this).edit().putBoolean("fragat", true).apply(); askNotif(); } } }); }
        @JavascriptInterface public void logout() { K.sp(MainActivity.this).edit().putBoolean("inne", false).putLong("seq", 0).commit(); K.reminders(MainActivity.this, new JSONArray()); K.nm(MainActivity.this).cancelAll(); SyncService.poke(); stopService(new Intent(MainActivity.this, SyncService.class)); }
        @JavascriptInterface public void theme(final String c, final boolean dark) { ui(new Runnable() { @Override public void run() { try { bars(Color.parseColor(c), dark); } catch (Throwable e) { K.log(e); } } }); }
        @JavascriptInterface public boolean notifOk() { try { return (Boolean) NotificationManager.class.getMethod("areNotificationsEnabled").invoke(K.nm(MainActivity.this)); } catch (Throwable e) { return true; } }
        @JavascriptInterface public void askNotif() { ui(new Runnable() { @Override public void run() { if (Build.VERSION.SDK_INT >= 33 && !has("android.permission.POST_NOTIFICATIONS") && (!K.sp(MainActivity.this).getBoolean("nekat", false) || shouldShowRequestPermissionRationale("android.permission.POST_NOTIFICATIONS"))) { K.sp(MainActivity.this).edit().putBoolean("nekat", true).apply(); requestPermissions(new String[]{"android.permission.POST_NOTIFICATIONS"}, NOTIF); } else if (!notifOk()) notifSettings(); } }); }
        @JavascriptInterface public void notifSettings() { ui(new Runnable() { @Override public void run() { try { startActivity(new Intent("android.settings.APP_NOTIFICATION_SETTINGS").putExtra("android.provider.extra.APP_PACKAGE", getPackageName())); } catch (Throwable e) { K.log(e); } } }); }
        @JavascriptInterface public boolean batteryOk() { return ((PowerManager) getSystemService(POWER_SERVICE)).isIgnoringBatteryOptimizations(getPackageName()); }
        @JavascriptInterface public void battery() { ui(new Runnable() { @Override public void run() { try { startActivity(batteryOk() ? new Intent(Settings.ACTION_IGNORE_BATTERY_OPTIMIZATION_SETTINGS) : new Intent(Settings.ACTION_REQUEST_IGNORE_BATTERY_OPTIMIZATIONS, Uri.parse("package:" + getPackageName()))); } catch (Throwable e) { K.log(e); } } }); }
        @JavascriptInterface public void changeServer() { ui(new Runnable() { @Override public void run() { askServer(null); } }); }
        @JavascriptInterface public String device() { String m = Build.MANUFACTURER, n = Build.MODEL; return (n.toLowerCase().startsWith(m.toLowerCase()) ? n : m.substring(0, 1).toUpperCase() + m.substring(1) + " " + n) + ", appen"; }
        @JavascriptInterface public boolean dark() { return (getResources().getConfiguration().uiMode & 0x30) == 0x20; }
        @JavascriptInterface public int version() { return K.VERSION; }
        @JavascriptInterface public void update() { ui(new Runnable() { @Override public void run() { toast("Hämtar den nya versionen …"); } }); new Thread() { @Override public void run() { try { K.update(MainActivity.this, K.call(MainActivity.this, "a=state", null, 15000).optInt("apkv"), true); } catch (Throwable e) { K.log(e); } } }.start(); }
        @JavascriptInterface public void rem(String s) { try { K.reminders(MainActivity.this, new JSONArray(s)); } catch (Throwable e) { K.log(e); } }
        @JavascriptInterface public void open(final String u) { ui(new Runnable() { @Override public void run() { external(Uri.parse(u)); } }); }
        private InputStream in; private int inN = -1; private long inPos = 0;
        /** Läser en delad fil i bitar om 384 kB, som base64. */
        @JavascriptInterface public synchronized String read(int n, double off) { try { if (n < 0 || n >= shared.size()) return ""; if (n != inN || inPos != (long) off) { if (in != null) in.close(); in = getContentResolver().openInputStream(shared.get(n)); inN = n; inPos = 0; while (inPos < (long) off) { long k = in.skip((long) off - inPos); if (k <= 0) return ""; inPos += k; } } byte[] b = new byte[393216]; int t = 0, k; while (t < b.length && (k = in.read(b, t, b.length - t)) > 0) t += k; inPos += t; if (t == 0) { in.close(); in = null; inN = -1; return ""; } return Base64.encodeToString(b, 0, t, Base64.NO_WRAP); } catch (Throwable e) { K.log(e); return ""; } }
    }
}
