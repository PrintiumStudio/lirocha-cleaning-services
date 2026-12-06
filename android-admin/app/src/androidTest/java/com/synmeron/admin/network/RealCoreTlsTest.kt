package com.synmeron.admin.network
import androidx.test.ext.junit.runners.AndroidJUnit4
import androidx.test.platform.app.InstrumentationRegistry
import com.synmeron.admin.data.*
import com.synmeron.admin.security.*
import android.os.SystemClock
import org.junit.Assert.*
import org.junit.Test
import org.junit.Rule
import androidx.compose.ui.test.*
import androidx.compose.ui.test.junit4.createAndroidComposeRule
import com.synmeron.admin.MainActivity
import org.junit.runner.RunWith

@RunWith(AndroidJUnit4::class)
class RealCoreTlsTest {
    @get:Rule val rule=createAndroidComposeRule<MainActivity>()
    private val args get()=InstrumentationRegistry.getArguments()
    private fun arg(k:String)=requireNotNull(args.getString(k))
    private fun mark(label:String){
        val nonce=arg("runNonce");require(nonce.matches(Regex("[a-f0-9]{32}")))
        android.util.Log.i("SYNMERON13B","13B:$nonce:$label")
    }
    private fun binding(s:String)=TenantBinding(arg("origin"+s),arg("uuid"+s))
    private fun client(s:String)=CoreClient(binding(s))
    private fun token(c:CoreClient,role:String="owner")=CoreContracts.login(c.login(role+"@example.invalid",arg("pw"))).token
    private fun rejected(status:Int,call:()->Any?){try{call()}catch(e:CoreFailure){assertEquals(status,e.status);return};fail("Request was accepted")}
    @Test fun twoTenantsAndRoles(){
        val a=client("A");val b=client("B")
        assertEquals(binding("A").organizationId,CoreContracts.context(a.context()).id)
        assertEquals(binding("B").organizationId,CoreContracts.context(b.context()).id)
        val at=token(a);val bt=token(b)
        try {
            assertNotEquals(CoreContracts.overview(a.overview(at)).clients,CoreContracts.overview(b.overview(bt)).clients)
            rejected(401){a.me(bt)};rejected(401){b.me(at)}
            for(role in listOf("staff","viewer")){val t=token(a,role);try{assertEquals(role,CoreContracts.actor(a.me(t)).role.name);CoreContracts.overview(a.overview(t))}finally{a.logout(t)}}
            val marker=LocalUnlock();val repo=SessionRepository(binding("A"),a,marker,SystemClock::elapsedRealtime)
            repo.login("owner@example.invalid",arg("pw"));assertEquals(Phase.AUTHENTICATED,repo.view.phase);repo.logout();assertEquals(Phase.SIGNED_OUT,repo.view.phase)
            rule.onNodeWithTag("login_email").performTextInput("owner@example.invalid")
            rule.onNodeWithTag("login_password").performTextInput(arg("pw"))
            rule.onNodeWithTag("login_submit").performScrollTo().performClick()
            rule.waitUntil(30000){rule.onAllNodesWithTag("verified_dashboard").fetchSemanticsNodes().isNotEmpty()}
            // Host scans all issued synthetic secrets while the real UI session is active.
            val ack=java.io.File(rule.activity.filesDir,"scan-"+arg("runNonce"))
            check(!ack.exists());mark("ACTIVE_SECRET_SCAN")
            val end=SystemClock.elapsedRealtime()+45000
            while(!ack.exists()&&SystemClock.elapsedRealtime()<end)Thread.sleep(250)
            assertTrue("Host active-session scan missing",ack.isFile);check(ack.delete())
            rule.activityRule.scenario.recreate()
            rule.waitUntil(30000){rule.onAllNodesWithTag("login_email").fetchSemanticsNodes().isNotEmpty()}
            rule.onNodeWithTag("verified_dashboard").assertDoesNotExist()
            val samples=List(30){val start=SystemClock.elapsedRealtime();CoreContracts.overview(a.overview(at));SystemClock.elapsedRealtime()-start}.sorted()
            val p95=samples[28];mark("READ_P95_MS="+p95)
            assertTrue("Lab read p95 exceeded 2000ms",p95<=2000)
            for(lang in listOf("en-US","pt-BR","es")){
                val ctx=rule.activity.createConfigurationContext(android.content.res.Configuration(rule.activity.resources.configuration).apply{setLocale(java.util.Locale.forLanguageTag(lang));fontScale=2f})
                assertTrue(ctx.getString(com.synmeron.admin.R.string.sign_in).isNotBlank())
            }
            val wrong=SessionRepository(TenantBinding(binding("A").origin,binding("B").organizationId),a,LocalUnlock(),SystemClock::elapsedRealtime)
            wrong.login("owner@example.invalid",arg("pw"));assertNotEquals(Phase.AUTHENTICATED,wrong.view.phase)
        }finally{a.logout(at);b.logout(bt)}
    }
    private fun awaitChange(label:String, done:()->Boolean){
        mark(label)
        val until=SystemClock.elapsedRealtime()+45000
        while(SystemClock.elapsedRealtime()<until){if(try{done()}catch(_:Exception){false})return;Thread.sleep(500)}
        fail("Lab transition not observed: "+label)
    }
    @Test fun deniedInactiveTenant(){
        val a=client("A");val b=client("B")
        val staff=token(a,"staff")
        val repo=SessionRepository(binding("A"),a,LocalUnlock(),SystemClock::elapsedRealtime)
        repo.login("staff@example.invalid",arg("pw"));assertEquals(Phase.AUTHENTICATED,repo.view.phase)
        awaitChange("MUTATE_ROLE"){CoreContracts.actor(a.me(staff)).role==Role.viewer}
        repo.refresh();assertNotEquals(Phase.AUTHENTICATED,repo.view.phase);assertNull(repo.view.overview)
        repo.login("staff@example.invalid",arg("pw"));assertEquals(Role.viewer,repo.view.actor?.role)
        awaitChange("DEACTIVATE_USER"){try{a.me(staff);false}catch(e:CoreFailure){e.status==401}}
        repo.refresh();assertNotEquals(Phase.AUTHENTICATED,repo.view.phase);assertNull(repo.view.overview)
        val bt=token(b);val rb=SessionRepository(binding("B"),b,LocalUnlock(),SystemClock::elapsedRealtime)
        rb.login("owner@example.invalid",arg("pw"));assertEquals(Phase.AUTHENTICATED,rb.view.phase)
        awaitChange("SUSPEND_LICENSE"){!CoreContracts.context(b.context()).active}
        rejected(403){b.me(bt)}
        rb.refresh();assertNotEquals(Phase.AUTHENTICATED,rb.view.phase);assertNull(rb.view.overview)
        rejected(403){b.login("owner@example.invalid",arg("pw"))}
        assertTrue(CoreContracts.logout(b.logout(bt)))
        val ra=SessionRepository(binding("A"),a,LocalUnlock(),SystemClock::elapsedRealtime)
        ra.login("owner@example.invalid",arg("pw"));assertEquals(Phase.AUTHENTICATED,ra.view.phase)
        awaitChange("STOP_CONTROL"){try{a.context();false}catch(e:CoreFailure){e.status==503}}
        ra.refresh();assertNotEquals(Phase.AUTHENTICATED,ra.view.phase);assertNull(ra.view.overview)
    }
    @Test fun logoutAndRateLimit(){
        val c=client("A");val t=token(c);assertTrue(CoreContracts.logout(c.logout(t)));rejected(401){c.me(t)}
        repeat(5){rejected(401){c.login("rate@example.invalid","invalid-password")}}
        rejected(429){c.login("rate@example.invalid","invalid-password")}
    }
    @Test fun tlsAndRedirect(){
        assertTrue(CoreContracts.context(client("A").context()).active)
        for(k in listOf("wrongSan","untrusted")) {
            try { CoreClient(TenantBinding(arg(k),binding("A").organizationId)).context();fail("Invalid TLS accepted") }
            catch(_:javax.net.ssl.SSLException){}
        }
        rejected(302){CoreClient(TenantBinding(arg("redirect"),binding("A").organizationId)).context()}
    }

    @Test fun authenticatedRedirectCannotReachOtherOrigin(){
        val a=client("A");val at=token(a)
        try{
            val sink=CoreClient(TenantBinding(arg("sink"),binding("A").organizationId))
            assertEquals(binding("A").organizationId,CoreContracts.context(sink.context()).id)
            val redirect=CoreClient(TenantBinding(arg("redirect"),binding("A").organizationId))
            rejected(302){redirect.me(at)}
            mark("AUTH_REDIRECT_REJECTED")
        }finally{a.logout(at)}
    }
    @Test fun totalDeadlineStopsSlowStreaming(){
        val c=CoreClient(TenantBinding(arg("slow"),binding("A").organizationId))
        val start=SystemClock.elapsedRealtime()
        try{c.context();fail("Slow response was accepted")}catch(_:CoreTimeout){}
        val elapsed=SystemClock.elapsedRealtime()-start
        assertTrue("Total deadline outside tolerance",elapsed in 14000..17500)
        mark("TOTAL_DEADLINE_MS="+elapsed)
    }
}
