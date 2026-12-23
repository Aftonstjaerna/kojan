package se.kojan.app;
import android.app.*; import android.content.*; import android.graphics.Color; import android.media.*; import android.net.Uri; import android.os.Build; import android.util.Log; import android.webkit.CookieManager;
import java.io.*; import java.net.*; import java.nio.charset.Charset; import java.util.*; import org.json.*;
/** Gemensamma hjälpfunktioner: inställningar, nätverk, notiser och larm. */
final class K {
    static final int VERSION = 3; static final Charset U8 = Charset.forName("UTF-8");
    static final int IMMUT = 1 << 26, MUT = 1 << 25;
    static SharedPreferences sp(Context c) { return c.getSharedPreferences("kojan", 0); }
    static String server(Context c) { return sp(c).getString("server", null); }
    static void log(Throwable e) { Log.w("Kojan", String.valueOf(e)); }

    static class Http extends IOException { final int code; Http(int c, String s) { super(s); code = c; } }
    /** Anropar servern med samma inloggning som appens webbvy. */
    static JSONObject call(Context c, String query, JSONObject body, int timeout) throws Exception { return call(server(c), query, body, timeout); }
    static JSONObject call(String base, String query, JSONObject body, int timeout) throws Exception {
        HttpURLConnection h = (HttpURLConnection) new URL(base + "api.php?" + query).openConnection();
        try {
            h.setConnectTimeout(15000); h.setReadTimeout(timeout); h.setRequestProperty("X-Kojan", "1"); h.setUseCaches(false);
            String ck = CookieManager.getInstance().getCookie(base); if (ck != null) h.setRequestProperty("Cookie", ck);
            if (body != null) { byte[] b = body.toString().getBytes(U8); h.setDoOutput(true); h.setRequestMethod("POST"); h.setRequestProperty("Content-Type", "application/json"); h.setFixedLengthStreamingMode(b.length); OutputStream o = h.getOutputStream(); o.write(b); o.close(); }
            int code = h.getResponseCode(); InputStream i = code >= 400 ? h.getErrorStream() : h.getInputStream(); ByteArrayOutputStream o = new ByteArrayOutputStream(); byte[] b = new byte[8192]; int n;
            if (i != null) while ((n = i.read(b)) > 0) { o.write(b, 0, n); if (o.size() > 20000000) throw new IOException("för stort svar"); }
            if (code >= 400) throw new Http(code, "HTTP " + code);
            List<String> sc = h.getHeaderFields().get("Set-Cookie"); if (sc != null) { for (String s : sc) CookieManager.getInstance().setCookie(base, s); CookieManager.getInstance().flush(); }
            return new JSONObject(new String(o.toByteArray(), U8));
        } finally { h.disconnect(); }
    }

    static NotificationManager nm(Context c) { return (NotificationManager) c.getSystemService(Context.NOTIFICATION_SERVICE); }
    static void channels(Context c) {
        try {
            AudioAttributes aa = new AudioAttributes.Builder().setUsage(AudioAttributes.USAGE_NOTIFICATION).setContentType(AudioAttributes.CONTENT_TYPE_SONIFICATION).build();
            Object[][] l = {{"chat", "Meddelanden", 4}, {"info", "Kalender, sysslor och annat", 3}, {"rop", "När någon ropar", 4}, {"paminn", "Påminnelser", 4}, {"tyst", "Tysta notiser", 2}, {"bg", "Ansluten i bakgrunden", 1}};
            for (Object[] x : l) {
                NotificationChannel ch = new NotificationChannel((String) x[0], (String) x[1], (Integer) x[2]);
                if ("rop".equals(x[0])) { ch.setSound(RingtoneManager.getDefaultUri(RingtoneManager.TYPE_RINGTONE), aa); ch.enableVibration(true); ch.setVibrationPattern(new long[]{0, 400, 200, 400, 200, 400}); }
                if ("chat".equals(x[0]) || "paminn".equals(x[0])) ch.enableVibration(true);
                if ("bg".equals(x[0])) { ch.setShowBadge(false); ch.setDescription("Behövs för att meddelanden ska komma direkt. Du kan dölja den här notisen."); }
                NotificationManager.class.getMethod("createNotificationChannel", NotificationChannel.class).invoke(nm(c), ch);
            }
        } catch (Throwable e) { log(e); }
    }
    static Notification.Builder builder(Context c, String chan) {
        Notification.Builder b; try { b = Notification.Builder.class.getConstructor(Context.class, String.class).newInstance(c, chan); } catch (Throwable e) { b = new Notification.Builder(c); }
        return b.setSmallIcon(R.drawable.ic_stat).setColor(0xFF1B7A5B);
    }
    static PendingIntent open(Context c, String url) {
        Intent i = new Intent(c, MainActivity.class).setAction(Intent.ACTION_VIEW).setData(Uri.parse("kojan://ga/" + Uri.encode(url))).addFlags(Intent.FLAG_ACTIVITY_NEW_TASK);
        return PendingIntent.getActivity(c, 0, i, PendingIntent.FLAG_UPDATE_CURRENT | IMMUT);
    }
    private static final Map<String, List<String>> lines = new HashMap<String, List<String>>();
    static synchronized void forget() { lines.clear(); }
    static synchronized void show(Context c, JSONObject n) {
        String chan = n.optString("chan", "info"), title = n.optString("title"), body = n.optString("body"), tag = n.optString("tag", "x"), chat = n.optString("chat", "");
        Notification.Builder b = builder(c, chan).setContentTitle(title).setContentText(body).setAutoCancel(true).setShowWhen(true).setWhen(System.currentTimeMillis()).setContentIntent(open(c, n.optString("url", "#/hem")));
        String big = body;
        if (chat.length() > 0) {
            List<String> l = lines.get(tag); if (l == null) lines.put(tag, l = new ArrayList<String>()); int dot = title.indexOf(" · "); l.add((dot > 0 ? title.substring(0, dot) + ": " : "") + body); while (l.size() > 7) l.remove(0);
            StringBuilder s = new StringBuilder(); for (String x : l) s.append(s.length() > 0 ? "\n" : "").append(x); big = s.toString(); if (dot > 0) b.setContentTitle(title.substring(dot + 3)).setContentText(l.get(l.size() - 1));
            Intent ri = new Intent(c, Receiver.class).setAction("svar").setData(Uri.parse("kojan://svar/" + Uri.encode(chat))).putExtra("chat", chat).putExtra("tag", tag), mi = new Intent(c, Receiver.class).setAction("last").setData(Uri.parse("kojan://last/" + Uri.encode(chat))).putExtra("chat", chat).putExtra("tag", tag);
            b.addAction(new Notification.Action.Builder(R.drawable.ic_stat, "Svara", PendingIntent.getBroadcast(c, 0, ri, PendingIntent.FLAG_UPDATE_CURRENT | (Build.VERSION.SDK_INT >= 31 ? MUT : 0))).addRemoteInput(new RemoteInput.Builder("text").setLabel("Skriv ett svar").build()).build());
            b.addAction(new Notification.Action.Builder(R.drawable.ic_stat, "Markera som läst", PendingIntent.getBroadcast(c, 0, mi, PendingIntent.FLAG_UPDATE_CURRENT | IMMUT)).build());
            b.setCategory(Notification.CATEGORY_MESSAGE);
        } else if ("paminn".equals(chan)) b.setCategory(Notification.CATEGORY_REMINDER);
        b.setStyle(new Notification.BigTextStyle().bigText(big));
        try { nm(c).notify(tag, 1, b.build()); } catch (Throwable e) { log(e); }
    }

    /** Ställer telefonens egna larm, så att påminnelser kommer även utan täckning. */
    static synchronized void reminders(Context c, JSONArray l) {
        if (l == null) return; AlarmManager am = (AlarmManager) c.getSystemService(Context.ALARM_SERVICE); Set<String> old = new HashSet<String>(sp(c).getStringSet("larm", new HashSet<String>())), now = new HashSet<String>();
        for (int i = 0; i < l.length(); i++) {
            JSONObject r = l.optJSONObject(i); if (r == null || r.optLong("at") < System.currentTimeMillis() - 1000) continue; String id = r.optString("id"); now.add(id);
            PendingIntent p = PendingIntent.getBroadcast(c, 0, new Intent(c, Receiver.class).setAction("larm").setData(Uri.parse("kojan://larm/" + Uri.encode(id))).putExtra("n", r.toString()), PendingIntent.FLAG_UPDATE_CURRENT | IMMUT);
            try { am.setExactAndAllowWhileIdle(AlarmManager.RTC_WAKEUP, r.optLong("at"), p); } catch (SecurityException e) { am.setAndAllowWhileIdle(AlarmManager.RTC_WAKEUP, r.optLong("at"), p); }
        }
        for (String id : old) if (!now.contains(id)) { PendingIntent p = PendingIntent.getBroadcast(c, 0, new Intent(c, Receiver.class).setAction("larm").setData(Uri.parse("kojan://larm/" + Uri.encode(id))), PendingIntent.FLAG_NO_CREATE | IMMUT); if (p != null) { am.cancel(p); p.cancel(); } }
        sp(c).edit().putStringSet("larm", now).apply();
    }
    /** Väcker synken ungefär var femtonde minut även när telefonen sover djupt. */
    static void heartbeat(Context c, boolean on) {
        AlarmManager am = (AlarmManager) c.getSystemService(Context.ALARM_SERVICE); PendingIntent p = PendingIntent.getBroadcast(c, 0, new Intent(c, Receiver.class).setAction("puls"), PendingIntent.FLAG_UPDATE_CURRENT | IMMUT);
        if (on) am.setAndAllowWhileIdle(AlarmManager.RTC_WAKEUP, System.currentTimeMillis() + 15 * 60000L, p); else am.cancel(p);
    }
    /** Hämtar och installerar en ny version av appen. Android godtar bara paket med samma signatur. */
    static synchronized void update(Context c, int want, boolean asked) {
        if (want <= VERSION) return; SharedPreferences s = sp(c); if (!asked && s.getInt("updv", 0) == want && System.currentTimeMillis() - s.getLong("updt", 0) < 86400000L) return;
        s.edit().putInt("updv", want).putLong("updt", System.currentTimeMillis()).commit(); File f = new File(c.getCacheDir(), "ny.apk"); android.content.pm.PackageInstaller.Session ses = null;
        try {
            HttpURLConnection h = (HttpURLConnection) new URL(server(c) + "app/Kojan.apk?v=" + want).openConnection(); h.setConnectTimeout(15000); h.setReadTimeout(30000); if (h.getResponseCode() != 200) throw new IOException("HTTP " + h.getResponseCode());
            InputStream i = h.getInputStream(); OutputStream o = new FileOutputStream(f); byte[] b = new byte[16384]; int n; long t = 0; while ((n = i.read(b)) > 0) { o.write(b, 0, n); if ((t += n) > 100000000L) throw new IOException("för stor"); } o.close(); h.disconnect();
            android.content.pm.PackageInfo p = c.getPackageManager().getPackageArchiveInfo(f.getPath(), 0); if (p == null || !c.getPackageName().equals(p.packageName) || p.versionCode <= VERSION) throw new IOException("fel paket");
            android.content.pm.PackageInstaller pi = c.getPackageManager().getPackageInstaller(); android.content.pm.PackageInstaller.SessionParams sp = new android.content.pm.PackageInstaller.SessionParams(android.content.pm.PackageInstaller.SessionParams.MODE_FULL_INSTALL); sp.setAppPackageName(c.getPackageName()); sp.setSize(f.length());
            if (Build.VERSION.SDK_INT >= 31) try { sp.getClass().getMethod("setRequireUserAction", int.class).invoke(sp, 2); } catch (Throwable e) { log(e); }
            ses = pi.openSession(pi.createSession(sp)); o = ses.openWrite("kojan", 0, f.length()); i = new FileInputStream(f); while ((n = i.read(b)) > 0) o.write(b, 0, n); ses.fsync(o); o.close(); i.close();
            ses.commit(PendingIntent.getBroadcast(c, 7, new Intent(c, Receiver.class).setAction("installerad"), PendingIntent.FLAG_UPDATE_CURRENT | (Build.VERSION.SDK_INT >= 31 ? MUT : 0)).getIntentSender());
        } catch (Throwable e) { log(e); if (ses != null) try { ses.abandon(); } catch (Throwable x) { log(x); } } finally { if (ses != null) ses.close(); f.delete(); }
    }
    static void startSync(Context c, boolean fromBackground) {
        if (server(c) == null || !sp(c).getBoolean("inne", false)) return; Intent i = new Intent(c, SyncService.class);
        try { if (fromBackground) Context.class.getMethod("startForegroundService", Intent.class).invoke(c, i); else c.startService(i); } catch (Throwable e) { log(e); }
        heartbeat(c, true);
    }
}
