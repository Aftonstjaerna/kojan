package se.kojan.app;
import android.app.*; import android.content.*; import android.net.*; import android.os.*; import org.json.*;
/** Håller kontakten med servern när appen är stängd och visar notiser direkt. */
public class SyncService extends Service {
    static volatile boolean visible = false; static volatile long hiddenAt = 0; private long ticked = 0; static final Object lock = new Object(); private volatile boolean stop = false; private Thread t; private ConnectivityManager.NetworkCallback cb;
    static void poke() { synchronized (lock) { lock.notifyAll(); } }
    @Override public IBinder onBind(Intent i) { return null; }
    @Override public void onCreate() {
        super.onCreate(); K.channels(this); front();
        try { cb = new ConnectivityManager.NetworkCallback() { @Override public void onAvailable(Network n) { poke(); } };
            ((ConnectivityManager) getSystemService(CONNECTIVITY_SERVICE)).registerNetworkCallback(new NetworkRequest.Builder().addCapability(NetworkCapabilities.NET_CAPABILITY_INTERNET).build(), cb); } catch (Throwable e) { K.log(e); cb = null; }
    }
    private void front() { try { startForeground(1, K.builder(this, "bg").setContentTitle("Kojan är ansluten").setContentText("Så kommer meddelanden fram direkt").setOngoing(true).setShowWhen(false).setContentIntent(K.open(this, "#/hem")).build()); } catch (Throwable e) { K.log(e); } }
    @Override public int onStartCommand(Intent i, int f, int id) {
        front(); if (t == null || !t.isAlive()) { stop = false; t = new Thread("kojan-synk") { @Override public void run() { loop(); } }; t.start(); } else poke(); return START_STICKY;
    }
    private void pause(long ms) { synchronized (lock) { try { lock.wait(ms); } catch (InterruptedException e) { } } }
    private void loop() {
        long wait = 2000; PowerManager.WakeLock w = ((PowerManager) getSystemService(POWER_SERVICE)).newWakeLock(PowerManager.PARTIAL_WAKE_LOCK, "kojan:synk"); w.setReferenceCounted(false);
        while (!stop) {
            if (visible) { pause(60000); continue; } // då sköter appen synken själv
            if (K.server(this) == null || !K.sp(this).getBoolean("inne", false)) { quit(); return; }
            try {
                long since = K.sp(this).getLong("seq", 0); JSONObject r = K.call(this, "a=poll&nf=1&i=bg&hold=50&since=" + since, null, 75000);
                w.acquire(10000); wait = 2000; if (r.optInt("gone") == 1) { pause(3000); continue; }
                boolean moved = K.sp(this).getLong("seq", 0) != since; SharedPreferences.Editor e = K.sp(this).edit().putString("jag", r.optString("me")); if (!moved) e.putLong("seq", r.optLong("seq")); e.commit();
                if (!visible && !moved && since > 0) { JSONArray n = r.optJSONArray("n"); for (int i = 0; n != null && i < n.length(); i++) K.show(this, n.getJSONObject(i)); }
                K.reminders(this, r.optJSONArray("rem"));
                long now = System.currentTimeMillis(); if (now - ticked > 1800000L) { ticked = now; try { K.call(this, "a=tick", new JSONObject(), 90000); } catch (K.Http e2) { K.log(e2); } }
                if (!visible && now - hiddenAt > 600000L && r.optInt("apkv") > K.VERSION) K.update(this, r.optInt("apkv"), false); // först när appen vilat i tio minuter
            } catch (K.Http e) { if (e.code == 401) { K.sp(this).edit().putBoolean("inne", false).commit(); quit(); return; } pause(wait); wait = Math.min(wait * 2, 300000); }
            catch (Throwable e) { K.log(e); pause(wait); wait = Math.min(wait * 2, 300000); }
        }
    }
    private void quit() { K.heartbeat(this, false); stopForeground(true); stopSelf(); }
    @Override public void onDestroy() { stop = true; poke(); try { if (cb != null) ((ConnectivityManager) getSystemService(CONNECTIVITY_SERVICE)).unregisterNetworkCallback(cb); } catch (Throwable e) { K.log(e); } super.onDestroy(); }
}
