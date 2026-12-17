package fr.webcraftdg.trainfactory;

import android.os.Bundle;
import androidx.activity.EdgeToEdge;
import android.webkit.CookieManager;
import com.getcapacitor.BridgeActivity;

public class MainActivity extends BridgeActivity {

    @Override
    protected void onCreate(Bundle savedInstanceState) {
        super.onCreate(savedInstanceState);
        EdgeToEdge.enable(this);
        CookieManager.getInstance().setAcceptThirdPartyCookies(
            getBridge().getWebView(),
            true
        );
    }

    @Override
    public void onPause() {
      CookieManager.getInstance().flush();
      super.onPause();
    }
}
