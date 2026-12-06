package com.synmeron.admin.network
import androidx.test.ext.junit.runners.AndroidJUnit4
import androidx.test.platform.app.InstrumentationRegistry
import com.synmeron.admin.data.*
import com.synmeron.admin.security.*
import android.os.SystemClock
import org.junit.Assert.*
import org.junit.Test
import org.junit.runner.RunWith

@RunWith(AndroidJUnit4::class)
class RealCoreTlsTest {
    private val args get()=InstrumentationRegistry.getArguments()
    private fun arg(k:String)=requireNotNull(args.getString(k))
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
            val wrong=SessionRepository(TenantBinding(binding("A").origin,binding("B").organizationId),a,LocalUnlock(),SystemClock::elapsedRealtime)
            wrong.login("owner@example.invalid",arg("pw"));assertNotEquals(Phase.AUTHENTICATED,wrong.view.phase)
        }finally{a.logout(at);b.logout(bt)}
    }
    @Test fun deniedInactiveTenant(){
        val c=client("B");assertFalse(CoreContracts.context(c.context()).active)
        rejected(403){c.login("owner@example.invalid",arg("pw"))}
        val repo=SessionRepository(binding("B"),c,LocalUnlock(),SystemClock::elapsedRealtime)
        repo.login("owner@example.invalid",arg("pw"));assertNotEquals(Phase.AUTHENTICATED,repo.view.phase)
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
}
