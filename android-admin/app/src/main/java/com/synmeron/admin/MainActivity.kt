package com.synmeron.admin

import android.os.Bundle
import android.os.SystemClock
import android.os.Handler
import android.os.Looper
import android.net.ConnectivityManager
import android.net.Network
import android.content.Context
import android.view.WindowManager
import androidx.activity.ComponentActivity
import androidx.activity.compose.setContent
import androidx.activity.enableEdgeToEdge
import androidx.compose.runtime.mutableStateOf
import com.synmeron.admin.data.*
import com.synmeron.admin.network.CoreClient
import com.synmeron.admin.security.*
import com.synmeron.admin.ui.*
import java.util.concurrent.Executors

class MainActivity : ComponentActivity() {
    private val executor=Executors.newSingleThreadExecutor()
    private val handler=Handler(Looper.getMainLooper())
    private val state=mutableStateOf(SessionView())
    private val foreground=mutableStateOf(false)
    private var repo: SessionRepository?=null
    private var configured=false
    @Volatile private var lifecycleGeneration=0L
    @Volatile private var active=false
    private var monitoring=false
    private val network by lazy { getSystemService(Context.CONNECTIVITY_SERVICE) as ConnectivityManager }
    private val callback=object: ConnectivityManager.NetworkCallback(){
        override fun onLost(n: Network){handler.post { if(active && configured){lifecycleGeneration++;repo?.let{r->r.networkLost();state.value=r.view}} }}
    }
    private val timer=object:Runnable {
        override fun run(){ if(foreground.value){val r=repo;if(r!=null){val refresh=r.tick();state.value=r.view;if(refresh) runWork{r.refresh()}};handler.postDelayed(this,1000)} }
    }
    override fun onCreate(savedInstanceState: Bundle?) {
        super.onCreate(savedInstanceState)
        window.addFlags(WindowManager.LayoutParams.FLAG_SECURE)
        enableEdgeToEdge()
        val origin=getString(R.string.core_origin);val uuid=getString(R.string.core_uuid)
        configured=origin.isNotEmpty()||uuid.isNotEmpty()
        if(configured) try {
            val b=TenantBinding(origin,uuid);val key=LocalUnlock();key.removeStale()
            repo=SessionRepository(b,CoreClient(b),key,SystemClock::elapsedRealtime)
        } catch(_:Exception){state.value=SessionView(Phase.UNAVAILABLE)}
        setContent {
            if(!configured) AppShell()
            else SynmeronTheme(androidx.compose.foundation.isSystemInDarkTheme()) {
                if(!foreground.value) androidx.compose.material3.Text(getString(R.string.auth_locked))
                else if(state.value.phase==Phase.AUTHENTICATED) DashboardScreen(state.value,{repo?.let{r->state.value=SessionView(Phase.VERIFYING);runWork{r.refresh()}}},{repo?.let{r->val token=r.detach();state.value=r.view;executor.execute{r.revoke(token);handler.post{if(active && !isDestroyed)state.value=r.view}}}})
                else LoginScreen(state.value){e,p->repo?.let{r->state.value=SessionView(Phase.VERIFYING);runWork{r.login(e,p)}}}
            }
        }
    }
    private fun runWork(work:()->Unit) {
        val ticket=lifecycleGeneration
        executor.execute { if(active && ticket==lifecycleGeneration){work();handler.post { if(!isDestroyed && active && ticket==lifecycleGeneration) repo?.let{state.value=it.view} }} }
    }
    override fun onStart(){
        super.onStart();active=true;foreground.value=true
        if(configured){try{network.registerDefaultNetworkCallback(callback);monitoring=true}catch(_:Exception){repo?.networkLost()}}
        repo?.let{r->r.enterForeground();state.value=r.view;runWork{r.resume()}};handler.post(timer)
    }
    override fun onStop(){
        active=false;lifecycleGeneration++;foreground.value=false;handler.removeCallbacks(timer)
        if(monitoring){network.unregisterNetworkCallback(callback);monitoring=false}
        repo?.hideForBackground();repo?.let{state.value=it.view};super.onStop()
    }
    override fun onDestroy(){handler.removeCallbacks(timer);repo?.let{r->val t=r.detach();executor.execute{r.revoke(t)}};executor.shutdown();super.onDestroy()}
}
