package xyz.mfinnovation.rms;

import android.app.NotificationChannel;
import android.app.NotificationManager;
import android.graphics.Color;
import android.os.Build;
import android.os.Bundle;
import com.capacitorjs.plugins.pushnotifications.PushNotificationsPlugin;
import com.getcapacitor.BridgeActivity;

/**
 * RMS Android shell.
 *
 * The web app is loaded from the live PHP site (see capacitor.config.json),
 * so the only native responsibility is push: create the "rent_reminders"
 * channel before any message arrives and register the Capacitor push plugin.
 */
public class MainActivity extends BridgeActivity {

    public static final String CHANNEL_ID = "rent_reminders";

    @Override
    public void onCreate(Bundle savedInstanceState) {
        registerPlugin(PushNotificationsPlugin.class);
        super.onCreate(savedInstanceState);
        createNotificationChannel();
    }

    private void createNotificationChannel() {
        if (Build.VERSION.SDK_INT < Build.VERSION_CODES.O) return;
        NotificationManager manager = getSystemService(NotificationManager.class);
        if (manager == null) return;
        if (manager.getNotificationChannel(CHANNEL_ID) != null) return;

        NotificationChannel channel = new NotificationChannel(
                CHANNEL_ID,
                "Rent reminders",
                NotificationManager.IMPORTANCE_HIGH
        );
        channel.setDescription("Due-date reminders and payment confirmations");
        channel.enableVibration(true);
        channel.setLightColor(Color.parseColor("#007C47"));
        manager.createNotificationChannel(channel);
    }
}
