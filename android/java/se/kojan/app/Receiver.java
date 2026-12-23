package se.kojan.app;
import android.app.*; import android.content.*; import android.os.Bundle; import org.json.*; import java.util.UUID;
/** Tar emot omstart, larm och knapparna i notiserna. */
public class Receiver extends BroadcastReceiver {
    private static void Log(Intent i) { K.log(new Exception("installation: " + i.getStringExtra(android.content.pm.PackageInstaller.EXTRA_STATUS_MESSAGE))); }
    @Override public void onReceive(final Context c, final Intent i) {
        String a = String.valueOf(i.getAction());
        if (a.equals("larm")) { if (SyncService.visible) return; try { K.channels(c); JSONObject n = new JSONObject(i.getStringExtra("n")); K.show(c, n.put("chan", "paminn").put("tag", "larm" + n.optString("id"))); } catch (Throwable e) { K.log(e); } return; }
        if (a.equals("installerad")) {
            if (i.getIntExtra(android.content.pm.PackageInstaller.EXTRA_STATUS, 1) != android.content.pm.PackageInstaller.STATUS_PENDING_USER_ACTION) { Log(i); return; }
            Intent q = i.getParcelableExtra(Intent.EXTRA_INTENT); if (q == null) return; q.addFlags(Intent.FLAG_ACTIVITY_NEW_TASK);
            try { if (SyncService.visible) c.startActivity(q); else { K.channels(c); K.nm(c).notify("uppdatering", 1, K.builder(c, "tyst").setContentTitle("Ny version av Kojan").setContentText("Tryck för att installera").setAutoCancel(true).setContentIntent(PendingIntent.getActivity(c, 8, q, PendingIntent.FLAG_UPDATE_CURRENT | K.IMMUT)).build()); } } catch (Throwable e) { K.log(e); } return;
        }
        if (a.equals("puls")) { SyncService.poke(); K.startSync(c, true); return; }
        if (a.equals("svar") || a.equals("last")) {
            final String chat = i.getStringExtra("chat"), tag = i.getStringExtra("tag"); Bundle b = RemoteInput.getResultsFromIntent(i); final CharSequence t = b == null ? null : b.getCharSequence("text"); if (a.equals("svar") && (t == null || t.toString().trim().isEmpty())) return;
            final PendingResult p = goAsync(); final Context x = c.getApplicationContext();
            new Thread() { @Override public void run() {
                try {
                    JSONArray ops = new JSONArray(); String me = K.sp(x).getString("jag", "");
                    if (t != null) ops.put(new JSONObject().put("id", "m" + UUID.randomUUID().toString().replace("-", "")).put("k", "msg").put("new", 1).put("d", new JSONObject().put("chat", chat).put("text", t.toString().trim())));
                    if (me.length() > 0) ops.put(new JSONObject().put("id", "read-" + chat + "-" + me).put("k", "read").put("d", new JSONObject().put("chat", chat).put("ts", System.currentTimeMillis())));
                    K.call(x, "a=ops", new JSONObject().put("ops", ops), 8000); K.forget(); K.nm(x).cancel(tag, 1);
                } catch (Throwable e) { K.log(e); try { K.show(x, new JSONObject().put("chan", "chat").put("title", "Svaret skickades inte").put("body", t == null ? "Ingen kontakt med servern" : t.toString()).put("url", "#/chatt/" + chat).put("tag", tag)); } catch (Throwable f) { K.log(f); } }
                finally { p.finish(); }
            } }.start(); return;
        }
        K.startSync(c, true); // telefonen har startat om eller appen uppdaterats
    }
}
